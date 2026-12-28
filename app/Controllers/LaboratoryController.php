<?php

namespace App\Controllers;

use App\Models\EventModel;
use App\Models\LaboratoryAllocationModel;
use App\Models\LaboratoryModel;
use App\Models\LaboratorySeatModel;
use App\Services\FileUploadService;
use App\Services\LabAiAnalyzerService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * LaboratoryController
 * Manages single & multi-lab 3D workstation allocation, AI photo structure
 * detection (center divider islands, wall benches, aisles, rows, pods),
 * visibility rejection with resubmission, and real-time 3D/2D viewing.
 */
class LaboratoryController extends BaseController
{
    protected EventModel $eventModel;
    protected LaboratoryModel $labModel;
    protected LaboratorySeatModel $seatModel;
    protected LaboratoryAllocationModel $allocationModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->eventModel      = new EventModel($this->db);
        $this->labModel        = new LaboratoryModel($this->db);
        $this->seatModel       = new LaboratorySeatModel($this->db);
        $this->allocationModel = new LaboratoryAllocationModel($this->db);
    }

    // =========================================================================
    // SECTION 1: LOAD LAB WORKSPACE, MULTI-LAB SUMMARIES & ALLOCATIONS
    // =========================================================================
    public function index(): string
    {
        $events  = $this->eventModel->getAllActiveEvents();
        $eventId = (int) ($this->request->getGet('event_id') ?: ($events[0]['id'] ?? 0));
        $labs    = $this->labModel->getActiveLabsOrdered();
        $labId   = (int) ($this->request->getGet('lab_id') ?: 0);

        // If viewer is a participant with an assigned lab, focus their allocated lab automatically
        if ($labId === 0 && $eventId > 0 && has_role('student')) {
            $myLabId = $this->allocationModel->findStudentLabId($eventId, $this->currentUserId());
            if ($myLabId > 0) {
                $labId = $myLabId;
            }
        }
        if ($labId === 0 && ! empty($labs)) {
            $labId = (int) $labs[0]['id'];
        }

        $seats       = [];
        $allocations = [];
        $unassigned  = [];
        $teamGroups  = [];

        if ($labId > 0) {
            $seats = $this->seatModel->getByLabOrdered($labId);

            if ($eventId > 0) {
                $allocRows = $this->allocationModel->getLabAllocationsForEvent($eventId, $labId);

                foreach ($allocRows as $a) {
                    $allocations[(int) $a['seat_id']] = $a;
                    if (! empty($a['team_id'])) {
                        $tid                           = (int) $a['team_id'];
                        $teamGroups[$tid]['team_name'] = $a['team_name'];
                        $teamGroups[$tid]['team_code'] = $a['team_code'];
                        $teamGroups[$tid]['members'][] = $a['assignee_name'];
                    }
                }
            }
        }

        // Compute multi-lab occupancy breakdown & event participant/staff demand
        $labSummaries = [];
        foreach ($labs as $l) {
            $lid = (int) $l['id'];
            $cap = $this->seatModel->countTotalInLab($lid);
            $use = $this->seatModel->countAvailableInLab($lid);

            $counts = ['team' => 0, 'participant' => 0, 'judge' => 0, 'core_committee' => 0];
            if ($eventId > 0) {
                foreach ($this->allocationModel->getCountsByAssigneeType($eventId, $lid) as $r) {
                    if (isset($counts[$r['assignee_type']])) {
                        $counts[$r['assignee_type']] = (int) $r['cnt'];
                    }
                }
            }
            $lCfg           = ! empty($l['layout_config']) ? json_decode((string) $l['layout_config'], true) : [];
            $occ            = array_sum($counts);
            $labSummaries[] = [
                'id'           => $lid,
                'name'         => $l['name'],
                'room_code'    => $l['room_code'],
                'layout_type'  => $l['layout_type'] ?? 'photo_extracted',
                'layout_label' => is_array($lCfg) && ! empty($lCfg['layout_label']) ? $lCfg['layout_label'] : 'Manual Grid',
                'ai_status'    => $l['ai_status'] ?? 'none',
                'capacity'     => $cap,
                'usable'       => $use,
                'occupied'     => $occ,
                'free'         => max(0, $use - $occ),
                'counts'       => $counts,
            ];
        }

        $demandStats = [
            'approved_participants' => 0,
            'pending_participants'  => 0,
            'teams_count'           => 0,
            'judges_count'          => 0,
            'core_count'            => 0,
        ];

        $allEventAllocations = [];
        if ($eventId > 0) {
            $allEventAllocations = $this->allocationModel->getAllForEventWithDetails($eventId);
            $allocatedUserIds    = $this->allocationModel->getAllocatedUserIds($eventId);
            $unassigned          = $this->labModel->getUnassignedParticipants($eventId, $allocatedUserIds);

            $partDemand                           = $this->labModel->getEventParticipantDemandCounts($eventId);
            $demandStats['approved_participants'] = $partDemand['approved_participants'];
            $demandStats['pending_participants']  = $partDemand['pending_participants'];
            $demandStats['teams_count']           = $partDemand['teams_count'];
            $demandStats['judges_count']          = count($this->getEventJudgeIds($eventId));
            $demandStats['core_count']            = count($this->getEventCoreIds($eventId, false));
        }

        $assignablePeople = [];
        if ($eventId > 0) {
            $allocByUser = [];
            foreach ($allEventAllocations as $al) {
                if (! empty($al['user_id'])) {
                    $allocByUser[(int) $al['user_id']] = $al['lab_name'] . ' ' . $al['seat_label'];
                }
            }

            // 1. Registered event participants & team members
            $seenIds = [];
            foreach ($this->labModel->getRegisteredUsersForAssignment($eventId) as $ru) {
                $uid                = (int) $ru['user_id'];
                $seenIds[$uid]      = true;
                $ru['current_seat'] = $allocByUser[$uid] ?? null;
                $ru['group']        = 'Participants & Teams';
                $assignablePeople[] = $ru;
            }

            // 2. Judges & Organizing / Core Committee staff
            foreach ($this->labModel->getStaffAndJudgesForAssignment() as $su) {
                $uid = (int) $su['user_id'];
                if (isset($seenIds[$uid])) {
                    continue;
                }
                $su['team_id']         = null;
                $su['team_name']       = null;
                $su['approval_status'] = 'approved';
                $su['current_seat']    = $allocByUser[$uid] ?? null;
                $su['group']           = $su['role_name'] === 'judge' ? 'Judges' : 'Core Committee & Organizers';
                $assignablePeople[]    = $su;
            }
        }

        return $this->appTemplate('laboratories/index', [
            'pageTitle'           => '3D AI Multi-Lab Allocation',
            'pageSubtitle'        => 'AI extracts exact 3D PC & chair structure from uploaded photos; Core & Organizing Team can alter any seat in 3D',
            'events'              => $events,
            'labs'                => $labs,
            'labSummaries'        => $labSummaries,
            'allEventAllocations' => $allEventAllocations,
            'demandStats'         => $demandStats,
            'activeEventId'       => $eventId,
            'activeLabId'         => $labId,
            'seats'               => $seats,
            'allocations'         => $allocations,
            'unassigned'          => $unassigned,
            'assignablePeople'    => $assignablePeople,
            'teamGroups'          => $teamGroups,
            'isManager'           => has_any_permission([
                'labs.create', 'labs.image_analyze', 'labs.structure_edit',
                'labs.seat_toggle', 'labs.seat_type', 'labs.seat_rotate', 'labs.seat_move', 'labs.seat_add',
                'labs.auto_allocate', 'labs.multi_allocate', 'labs.manual_assign', 'labs.unassign',
            ]),
        ]);
    }

    public function viewer(): string
    {
        return $this->index();
    }

    // =========================================================================
    // SECTION 2: CREATE NEW LABORATORY (PURE PHOTO-EXTRACTED STRUCTURE)
    // =========================================================================
    public function storeLab()
    {
        $name      = trim((string) $this->request->getPost('name'));
        $roomCode  = strtoupper(trim((string) $this->request->getPost('room_code')));
        $rowsInput = $this->request->getPost('rows_count');
        $colsInput = $this->request->getPost('cols_count');
        $rows      = max(2, min(12, (int) ($rowsInput ?: 4)));
        $cols      = max(2, min(12, (int) ($colsInput ?: 5)));
        $eventId   = (int) ($this->request->getPost('event_id') ?: 0);

        if ($name === '' || $roomCode === '') {
            return redirect()->back()->with('error', 'Lab name and room code are required.');
        }

        if ($this->labModel->roomCodeExists($roomCode)) {
            return redirect()->back()->with('error', 'Room code already exists.');
        }

        $analyzer     = new LabAiAnalyzerService();
        $labImagePath = null;
        $aiStatus     = 'none';
        $aiFeedback   = null;
        $aiJson       = null;
        $blockedCells = [];

        $imgFile = $this->request->getFile('lab_image');
        if ($imgFile && $imgFile->isValid() && ! $imgFile->hasMoved()) {
            $uploadSvc = new FileUploadService($this->db);
            $up        = $uploadSvc->storePublic($imgFile, 'labs', ['png', 'jpg', 'jpeg', 'webp'], 8192);
            if (! $up['ok']) {
                return redirect()->back()->with('error', $up['error']);
            }
            $absPath  = FCPATH . $up['relative_path'];
            $analysis = $analyzer->analyzeLabImage($absPath);

            if (! $analysis['ok']) {
                $uploadSvc->deletePublic($up['relative_path']);
                return redirect()->back()->withInput()->with('error', 'AI Lab Image Check Failed: ' . $analysis['reason'] . ' Please resubmit a clearer lab image.');
            }

            $labImagePath = $up['relative_path'];
            $aiStatus     = 'verified';
            $aiFeedback   = $analysis['summary'];
            $aiJson       = json_encode($analysis);
            $rows         = (int) ($analysis['rows'] ?? $rows);
            $cols         = (int) ($analysis['cols'] ?? $cols);
            $blockedCells = $analysis['blocked_cells'] ?? [];
            $geo          = $analysis;
        } else {
            $geo  = $analyzer->buildManualFallbackGrid($rows, $cols);
            $rows = $geo['rows'];
            $cols = $geo['cols'];
        }

        $seatsGeo     = $geo['seats_geometry'] ?? [];
        $cap          = count($seatsGeo);
        $now          = date('Y-m-d H:i:s');
        $layoutConfig = json_encode([
            'room_width'       => $geo['room_width'],
            'room_depth'       => $geo['room_depth'],
            'dividers'         => $geo['dividers'],
            'aisles'           => $geo['aisles'] ?? [],
            'front_screen'     => $geo['front_screen'] ?? ['enabled' => true, 'x' => 0],
            'has_front_screen' => $geo['has_front_screen'] ?? true,
            'layout_label'     => $geo['layout_label'] ?? 'Computer Lab',
        ]);

        if (! empty($lab['lab_image_path']) && $imagePath !== $lab['lab_image_path']) {
            (new FileUploadService($this->db))->deletePublic((string) $lab['lab_image_path']);
        }

        $this->db->transStart();
        $labId = (int) $this->labModel->insert([
            'college_id'        => $this->currentCollegeId(),
            'name'              => $name,
            'room_code'         => $roomCode,
            'building'          => trim((string) $this->request->getPost('building')),
            'floor'             => trim((string) $this->request->getPost('floor')),
            'lab_image_path'    => $labImagePath,
            'ai_status'         => $aiStatus,
            'ai_feedback'       => $aiFeedback,
            'ai_analysis_json'  => $aiJson,
            'layout_type'       => $geo['layout_type'],
            'layout_config'     => $layoutConfig,
            'rows_count'        => $rows,
            'cols_count'        => $cols,
            'total_capacity'    => $cap,
            'available_systems' => $cap - count($blockedCells),
            'is_active'         => 1,
            'created_at'        => $now,
            'updated_at'        => $now,
        ], true);

        $this->buildSeatGrid($labId, $roomCode, $seatsGeo);
        $this->db->transComplete();

        $allocatedMsg = '';
        if ($this->request->getPost('auto_generate_on_upload') && $eventId > 0) {
            $res = $this->runSmartAllocation($eventId, false, ['lab_ids' => [$labId]]);
            if ($res['assigned'] > 0) {
                $allocatedMsg = " Placed {$res['assigned']} stations in this lab.";
            }
        }

        $this->audit->log('lab.create', 'laboratories', "Created lab {$name} ({$roomCode}) [{$geo['layout_type']}] with {$cap} seats", 'laboratories', $labId);
        $redirectQuery = $eventId > 0 ? "laboratories?event_id={$eventId}&lab_id={$labId}" : "laboratories?lab_id={$labId}";
        $msg           = "Laboratory {$name} created" . ($aiFeedback ? " — {$aiFeedback}" : '.') . $allocatedMsg;

        return redirect()->to(base_url($redirectQuery))->with('success', $msg);
    }

    // =========================================================================
    // SECTION 3: UPLOAD / RESUBMIT PHOTO -> EXTRACT EXACT 3D STRUCTURE
    // =========================================================================
    public function uploadLabImage(int $labId)
    {
        $lab = $this->labModel->find($labId);
        if (! $lab) {
            return redirect()->back()->with('error', 'Laboratory not found.');
        }

        $eventId = (int) ($this->request->getPost('event_id') ?: 0);
        $imgFile = $this->request->getFile('lab_image');
        if (! $imgFile || ! $imgFile->isValid()) {
            return redirect()->back()->with('error', 'Please choose a valid lab photo or floor plan (PNG/JPG/WEBP).');
        }

        $uploadSvc = new FileUploadService($this->db);
        $up        = $uploadSvc->storePublic($imgFile, 'labs', ['png', 'jpg', 'jpeg', 'webp'], 8192);
        if (! $up['ok']) {
            return redirect()->back()->with('error', $up['error']);
        }

        $absPath  = FCPATH . $up['relative_path'];
        $analysis = (new LabAiAnalyzerService())->analyzeLabImage($absPath);

        if (! $analysis['ok']) {
            $uploadSvc->deletePublic($up['relative_path']);
            $this->labModel->update($labId, [
                'ai_status'   => 'rejected',
                'ai_feedback' => $analysis['reason'],
                'updated_at'  => date('Y-m-d H:i:s'),
            ]);
            $this->audit->log('lab.ai_rejected', 'laboratories', "AI rejected lab image for lab #{$labId}: " . $analysis['reason'], 'laboratories', $labId);

            return redirect()->to(base_url("laboratories?event_id={$eventId}&lab_id={$labId}"))
                ->with('error', 'AI Visibility Error: ' . $analysis['reason']);
        }

        $this->persistLabStructure($lab, $up['relative_path'], $analysis);

        $allocated = 0;
        if ($this->request->getPost('auto_generate_on_upload') && $eventId > 0) {
            $res       = $this->runSmartAllocation($eventId, true, ['lab_ids' => [$labId]]);
            $allocated = $res['assigned'];
        }

        $this->audit->log('lab.ai_verified', 'laboratories', "Extracted exact structure for lab #{$labId} (" . count($analysis['seats_geometry']) . " stations) and allocated {$allocated} seats", 'laboratories', $labId);

        return redirect()->to(base_url("laboratories?event_id={$eventId}&lab_id={$labId}"))
            ->with('success', $analysis['summary'] . ($allocated > 0 ? " Placed {$allocated} stations according to photo layout." : ''));
    }

    // Re-run photo analysis on already-uploaded lab image
    public function applyStructure(int $labId)
    {
        $lab = $this->labModel->find($labId);
        if (! $lab) {
            return redirect()->back()->with('error', 'Laboratory not found.');
        }

        $eventId = (int) ($this->request->getPost('event_id') ?: 0);
        if (empty($lab['lab_image_path']) || ! is_file(FCPATH . $lab['lab_image_path'])) {
            return redirect()->back()->with('error', 'Upload a lab photo first to extract its structure.');
        }

        $analysis = (new LabAiAnalyzerService())->analyzeLabImage(FCPATH . $lab['lab_image_path']);
        if (! $analysis['ok']) {
            return redirect()->back()->with('error', $analysis['reason']);
        }

        $this->persistLabStructure($lab, $lab['lab_image_path'], $analysis);

        $allocatedMsg = '';
        if ($eventId > 0) {
            $res = $this->runSmartAllocation($eventId, true, ['lab_ids' => [$labId]]);
            if ($res['assigned'] > 0) {
                $allocatedMsg = " Re-allocated {$res['assigned']} stations in this structure.";
            }
        }

        return redirect()->to(base_url("laboratories?event_id={$eventId}&lab_id={$labId}"))
            ->with('success', $analysis['summary'] . $allocatedMsg);
    }

    protected function persistLabStructure(array $lab, ?string $imagePath, array $analysis): void
    {
        $labId        = (int) $lab['id'];
        $seatsGeo     = $analysis['seats_geometry'] ?? [];
        $rows         = (int) ($analysis['rows'] ?? $lab['rows_count']);
        $cols         = (int) ($analysis['cols'] ?? $lab['cols_count']);
        $cap          = count($seatsGeo);
        $blockedCount = count(array_filter($seatsGeo, static fn ($g) => ! empty($g['blocked'])));
        $now          = date('Y-m-d H:i:s');

        $layoutConfig = json_encode([
            'room_width'       => $analysis['room_width'],
            'room_depth'       => $analysis['room_depth'],
            'dividers'         => $analysis['dividers'] ?? [],
            'aisles'           => $analysis['aisles'] ?? [],
            'front_screen'     => $analysis['front_screen'] ?? ['enabled' => true, 'x' => 0],
            'has_front_screen' => $analysis['has_front_screen'] ?? true,
            'layout_label'     => $analysis['layout_label'] ?? 'Photo-Extracted Lab Structure',
        ]);

        if (! empty($lab['lab_image_path']) && $imagePath !== $lab['lab_image_path']) {
            (new FileUploadService($this->db))->deletePublic((string) $lab['lab_image_path']);
        }

        $this->db->transStart();
        $this->labModel->update($labId, [
            'lab_image_path'    => $imagePath,
            'ai_status'         => $imagePath ? 'verified' : ($lab['ai_status'] ?? 'none'),
            'ai_feedback'       => $analysis['summary'] ?? $lab['ai_feedback'],
            'ai_analysis_json'  => json_encode($analysis),
            'layout_type'       => $analysis['layout_type'] ?? 'photo_extracted',
            'layout_config'     => $layoutConfig,
            'rows_count'        => $rows,
            'cols_count'        => $cols,
            'total_capacity'    => $cap,
            'available_systems' => max(0, $cap - $blockedCount),
            'updated_at'        => $now,
        ]);

        $this->allocationModel->deleteByLab($labId);
        $this->seatModel->deleteByLab($labId);
        $this->buildSeatGrid($labId, $lab['room_code'], $seatsGeo);
        $this->db->transComplete();
    }

    // =========================================================================
    // SECTION 4: HELPER TO BUILD SEAT GRID FROM EXTRACTED PHOTO WORKSTATIONS
    // =========================================================================
    protected function buildSeatGrid(int $labId, string $roomCode, array $seatsGeometry): void
    {
        $total = count($seatsGeometry);
        $num   = 0;

        foreach ($seatsGeometry as $label => $geo) {
            $num++;
            $isBlocked = ! empty($geo['blocked']);
            $seatType  = 'participant';
            if ($isBlocked) {
                $seatType = 'disabled';
            } elseif ($num === 1) {
                $seatType = 'core_committee';
            } elseif ($total >= 4 && $num === 2) {
                $seatType = 'judge';
            }

            $this->seatModel->insert([
                'laboratory_id' => $labId,
                'seat_label'    => $label,
                'row_num'       => (int) ($geo['row'] ?? 1),
                'col_num'       => (int) ($geo['col'] ?? 1),
                'facing'        => $geo['facing'] ?? 'north',
                'pos_x'         => $geo['pos_x'] ?? null,
                'pos_z'         => $geo['pos_z'] ?? null,
                'system_code'   => $roomCode . '-PC' . str_pad((string) $num, 2, '0', STR_PAD_LEFT),
                'seat_type'     => $seatType,
                'is_available'  => $isBlocked ? 0 : 1,
            ]);
        }
    }

    // =========================================================================
    // SECTION 5: SEAT STATUS & ZONE UPDATES
    // =========================================================================
    public function toggleSeat(int $seatId)
    {
        $seat = $this->seatModel->find($seatId);
        if (! $seat) {
            return redirect()->back()->with('error', 'Seat not found.');
        }

        $next = (int) $seat['is_available'] === 1 ? 0 : 1;
        $this->seatModel->update($seatId, [
            'is_available' => $next,
            'seat_type'    => $next ? 'participant' : 'disabled',
        ]);

        $availCount = $this->seatModel->countAvailableInLab((int) $seat['laboratory_id']);
        $this->labModel->update((int) $seat['laboratory_id'], ['available_systems' => $availCount]);

        return redirect()->back()->with('success', "Seat {$seat['seat_label']} updated.");
    }

    public function setSeatType(int $seatId)
    {
        $seat = $this->seatModel->find($seatId);
        if (! $seat) {
            return redirect()->back()->with('error', 'Seat not found.');
        }

        $type = (string) $this->request->getPost('seat_type');
        if (! in_array($type, ['participant', 'judge', 'core_committee', 'disabled'], true)) {
            return redirect()->back()->with('error', 'Invalid zone type.');
        }

        $this->seatModel->update($seatId, [
            'seat_type'    => $type,
            'is_available' => $type === 'disabled' ? 0 : 1,
        ]);

        $availCount = $this->seatModel->countAvailableInLab((int) $seat['laboratory_id']);
        $this->labModel->update((int) $seat['laboratory_id'], ['available_systems' => $availCount]);

        return redirect()->back()->with('success', "Seat {$seat['seat_label']} zone updated to " . ucwords(str_replace('_', ' ', $type)) . '.');
    }

    public function rotateSeat(int $seatId)
    {
        $seat = $this->seatModel->find($seatId);
        if (! $seat) {
            return redirect()->back()->with('error', 'Seat not found.');
        }
        $order   = ['north', 'east', 'south', 'west'];
        $idx     = array_search($seat['facing'] ?? 'north', $order, true);
        $nextDir = $order[(($idx === false ? 0 : $idx) + 1) % 4];
        $this->seatModel->update($seatId, ['facing' => $nextDir]);

        return redirect()->back()->with('success', "Rotated {$seat['seat_label']} facing to {$nextDir}.");
    }

    // =========================================================================
    // SECTION 6: SINGLE-LAB & MULTI-LAB SMART ALLOCATION ENGINE
    // =========================================================================
    public function autoAllocate()
    {
        $eventId = (int) $this->request->getPost('event_id');
        if ($eventId <= 0) {
            return redirect()->back()->with('error', 'Select an event first.');
        }

        $regenerate = (bool) $this->request->getPost('regenerate');
        $res        = $this->runSmartAllocation($eventId, $regenerate);

        return redirect()->to(base_url('laboratories?event_id=' . $eventId . ($res['first_lab_id'] ? '&lab_id=' . $res['first_lab_id'] : '')))
            ->with($res['assigned'] > 0 ? 'success' : 'warning', $res['message']);
    }

    public function multiAllocate()
    {
        $eventId = (int) $this->request->getPost('event_id');
        if ($eventId <= 0) {
            return redirect()->back()->with('error', 'Select an event first.');
        }

        $rawLabIds      = (array) $this->request->getPost('lab_ids');
        $selectedLabIds = array_values(array_filter(array_map('intval', $rawLabIds), static fn ($id) => $id > 0));
        if ($selectedLabIds === []) {
            return redirect()->back()->with('error', 'Select at least one laboratory for multi-lab allocation.');
        }

        $mode            = in_array($this->request->getPost('distribution_mode'), ['balanced', 'sequential'], true)
            ? (string) $this->request->getPost('distribution_mode')
            : 'balanced';
        $regenerate      = (bool) $this->request->getPost('regenerate');
        $includePending  = (bool) $this->request->getPost('include_pending');
        $includeAllStaff = (bool) $this->request->getPost('include_all_staff');

        $res = $this->runSmartAllocation($eventId, $regenerate, [
            'lab_ids'           => $selectedLabIds,
            'distribution_mode' => $mode,
            'include_pending'   => $includePending,
            'include_all_staff' => $includeAllStaff,
        ]);

        return redirect()->to(base_url('laboratories?event_id=' . $eventId . '&lab_id=' . $selectedLabIds[0]))
            ->with($res['assigned'] > 0 ? 'success' : 'warning', $res['message']);
    }

    protected function getEventCoreIds(int $eventId, bool $includeAllStaff = false): array
    {
        return $this->labModel->getEventCoreUserIds($eventId, $includeAllStaff);
    }

    protected function getEventJudgeIds(int $eventId): array
    {
        return $this->labModel->getEventJudgeUserIds($eventId);
    }

    protected function runSmartAllocation(int $eventId, bool $regenerate, array $options = []): array
    {
        $now              = date('Y-m-d H:i:s');
        $actorId          = $this->currentUserId();
        $selectedLabIds   = $options['lab_ids'] ?? [];
        $distributionMode = $options['distribution_mode'] ?? 'balanced';
        $includePending   = (bool) ($options['include_pending'] ?? false);
        $includeAllStaff  = (bool) ($options['include_all_staff'] ?? false);

        if (! empty($lab['lab_image_path']) && $imagePath !== $lab['lab_image_path']) {
            (new FileUploadService($this->db))->deletePublic((string) $lab['lab_image_path']);
        }

        $this->db->transStart();

        if ($regenerate) {
            $this->allocationModel->deleteByEvent($eventId);
            $this->allocationModel->logHistory([
                'event_id'     => $eventId,
                'action'       => 'regenerated',
                'performed_by' => $actorId,
                'remarks'      => 'Regenerated AI smart multi-lab seating (' . $distributionMode . ')',
                'created_at'   => $now,
            ]);
        }

        $allocatedUsers = $this->allocationModel->getAllocatedUserIds($eventId);
        $occupiedSeats  = $this->allocationModel->getOccupiedSeatIds($eventId);
        $allSeats       = $this->seatModel->getAvailableSeatsForLabs($selectedLabIds);

        $freeSeats = array_values(array_filter($allSeats, static fn ($s) => ! in_array((int) $s['id'], $occupiedSeats, true)));
        if ($freeSeats === []) {
            $this->db->transComplete();
            return [
                'assigned'     => 0,
                'labs_used'    => 0,
                'first_lab_id' => $selectedLabIds[0] ?? 0,
                'message'      => 'No available workstations left in the selected labs.',
            ];
        }

        $labOrder = $selectedLabIds !== []
            ? $selectedLabIds
            : array_values(array_unique(array_map(static fn ($s) => (int) $s['laboratory_id'], $freeSeats)));

        $labAssignedCounts = array_fill_keys($labOrder, 0);
        foreach ($this->allocationModel->getLabAssignedCountsByEvent($eventId) as $lr) {
            if (isset($labAssignedCounts[(int) $lr['laboratory_id']])) {
                $labAssignedCounts[(int) $lr['laboratory_id']] = (int) $lr['cnt'];
            }
        }

        $labsTouched = [];
        $assigned    = 0;
        $teamPlaced  = 0;
        $soloPlaced  = 0;
        $corePlaced  = 0;
        $judgePlaced = 0;
        $notifs      = [];

        $assignSeat = function (array $seat, string $assigneeType, int $userId, ?int $teamId = null) use ($eventId, $actorId, $now, &$allocatedUsers, &$freeSeats, &$labAssignedCounts, &$labsTouched) {
            $lid = (int) $seat['laboratory_id'];
            $this->allocationModel->insert([
                'event_id'        => $eventId,
                'laboratory_id'   => $lid,
                'seat_id'         => (int) $seat['id'],
                'assignee_type'   => $assigneeType,
                'user_id'         => $userId,
                'team_id'         => $teamId,
                'allocated_by'    => $actorId,
                'allocation_mode' => 'auto',
                'status'          => 'allocated',
                'allocated_at'    => $now,
            ]);
            $allocatedUsers[]        = $userId;
            $labAssignedCounts[$lid] = ($labAssignedCounts[$lid] ?? 0) + 1;
            $labsTouched[$lid]       = true;
            $freeSeats               = array_values(array_filter($freeSeats, static fn ($s) => (int) $s['id'] !== (int) $seat['id']));
        };

        $orderedLabsForAllocation = static function () use (&$labAssignedCounts, $labOrder, $distributionMode): array {
            if ($distributionMode === 'sequential') {
                return $labOrder;
            }
            $ranked = $labOrder;
            usort($ranked, static fn ($a, $b) => ($labAssignedCounts[$a] ?? 0) <=> ($labAssignedCounts[$b] ?? 0));
            return $ranked;
        };

        // 1. Place Core Committee & Event Organizers across selected labs
        $coreIds   = $this->getEventCoreIds($eventId, $includeAllStaff);
        $coreRrIdx = 0;
        foreach ($coreIds as $cid) {
            if (in_array($cid, $allocatedUsers, true)) {
                continue;
            }
            $targetLabs = $distributionMode === 'sequential'
                ? $labOrder
                : [$labOrder[$coreRrIdx % count($labOrder)]];
            $coreRrIdx++;

            $seat = null;
            foreach ($targetLabs as $tlid) {
                foreach ($freeSeats as $fs) {
                    if ((int) $fs['laboratory_id'] === $tlid && $fs['seat_type'] === 'core_committee') {
                        $seat = $fs;
                        break 2;
                    }
                }
            }
            if (! $seat) {
                foreach ($freeSeats as $fs) {
                    if ($fs['seat_type'] === 'core_committee') {
                        $seat = $fs;
                        break;
                    }
                }
            }
            if (! $seat) {
                $preferredLab = $targetLabs[0];
                foreach ($freeSeats as $fs) {
                    if ((int) $fs['laboratory_id'] === $preferredLab) {
                        $seat = $fs;
                        break;
                    }
                }
                $seat ??= $freeSeats[0] ?? null;
                if ($seat) {
                    $this->seatModel->update((int) $seat['id'], ['seat_type' => 'core_committee']);
                }
            }
            if ($seat) {
                $assignSeat($seat, 'core_committee', $cid, null);
                $assigned++;
                $corePlaced++;
            }
        }

        // 2. Place Judges across selected labs
        $judgeIds   = $this->getEventJudgeIds($eventId);
        $judgeRrIdx = 0;
        foreach ($judgeIds as $jid) {
            if (in_array($jid, $allocatedUsers, true)) {
                continue;
            }
            $preferredLab = $labOrder[$judgeRrIdx % count($labOrder)];
            $judgeRrIdx++;

            $seat = null;
            foreach ($freeSeats as $fs) {
                if ((int) $fs['laboratory_id'] === $preferredLab && $fs['seat_type'] === 'judge') {
                    $seat = $fs;
                    break;
                }
            }
            if (! $seat) {
                foreach ($freeSeats as $fs) {
                    if ((int) $fs['laboratory_id'] === $preferredLab && (int) $fs['row_num'] === 1) {
                        $seat = $fs;
                        $this->seatModel->update((int) $seat['id'], ['seat_type' => 'judge']);
                        break;
                    }
                }
            }
            if (! $seat) {
                foreach ($freeSeats as $fs) {
                    if ($fs['seat_type'] === 'judge' || (int) $fs['row_num'] === 1) {
                        $seat = $fs;
                        $this->seatModel->update((int) $seat['id'], ['seat_type' => 'judge']);
                        break;
                    }
                }
            }
            if ($seat) {
                $assignSeat($seat, 'judge', $jid, null);
                $assigned++;
                $judgePlaced++;
            }
        }

        // 3. Collect Participants & Teams
        $participants = $this->labModel->getParticipantsForAllocation($eventId, $includePending);
        $teamsMap     = [];
        $solos        = [];
        foreach ($participants as $p) {
            $uid = (int) $p['user_id'];
            if (in_array($uid, $allocatedUsers, true)) {
                continue;
            }
            if (! empty($p['team_id'])) {
                $teamsMap[(int) $p['team_id']][] = $p;
            } else {
                $solos[] = $p;
            }
        }

        $participantFreeInLab = static function (int $lid) use (&$freeSeats): array {
            return array_values(array_filter(
                $freeSeats,
                static fn ($s) => (int) $s['laboratory_id'] === $lid && $s['seat_type'] === 'participant'
            ));
        };

        // Allocate each team contiguously along adjacent bench/row seats in the chosen lab
        foreach ($teamsMap as $tid => $members) {
            $need   = count($members);
            $chosen = [];

            foreach ($orderedLabsForAllocation() as $lid) {
                $labFree = $participantFreeInLab($lid);
                if (count($labFree) < $need) {
                    continue;
                }
                $byCol = [];
                $byRow = [];
                foreach ($labFree as $ps) {
                    $byCol[$ps['col_num']][] = $ps;
                    $byRow[$ps['row_num']][] = $ps;
                }
                foreach ($byCol as $colSeats) {
                    if (count($colSeats) >= $need) {
                        $chosen = array_slice($colSeats, 0, $need);
                        break 2;
                    }
                }
                foreach ($byRow as $rowSeats) {
                    if (count($rowSeats) >= $need) {
                        $chosen = array_slice($rowSeats, 0, $need);
                        break 2;
                    }
                }
                $chosen = array_slice($labFree, 0, $need);
                break;
            }

            if ($chosen === []) {
                $allP   = array_values(array_filter($freeSeats, static fn ($s) => $s['seat_type'] === 'participant'));
                $chosen = array_slice($allP, 0, $need);
            }

            foreach ($members as $idx => $m) {
                if (! isset($chosen[$idx])) {
                    break;
                }
                $s = $chosen[$idx];
                $assignSeat($s, 'team', (int) $m['user_id'], $tid);
                $assigned++;
                $teamPlaced++;
                $notifs[] = ['user_id' => (int) $m['user_id'], 'msg' => "Team cluster seat: {$s['lab_name']} {$s['seat_label']}."];
            }
        }

        // 4. Allocate Solo Participants across selected labs
        foreach ($solos as $p) {
            $chosenSeat = null;
            foreach ($orderedLabsForAllocation() as $lid) {
                $labFree = $participantFreeInLab($lid);
                if ($labFree !== []) {
                    $chosenSeat = $labFree[0];
                    break;
                }
            }
            if (! $chosenSeat) {
                break;
            }
            $assignSeat($chosenSeat, 'participant', (int) $p['user_id'], null);
            $assigned++;
            $soloPlaced++;
            $notifs[] = ['user_id' => (int) $p['user_id'], 'msg' => "Seat assigned: {$chosenSeat['lab_name']} {$chosenSeat['seat_label']}."];
        }

        $this->db->transComplete();

        foreach ($notifs as $nf) {
            $this->notifier->send($nf['user_id'], 'Laboratory Seat Allocated', $nf['msg'], 'lab', $eventId, '/laboratories/viewer');
        }

        $labsUsedCount = count($labsTouched);
        $this->audit->log('lab.auto_allocate', 'laboratories', "Allocated {$assigned} stations across {$labsUsedCount} lab(s) for event #{$eventId}");

        if ($assigned === 0) {
            $msg = 'No new unassigned participants, teams, judges, or core members found for this event (try approving registrations or enabling "Include Pending").';
        } else {
            $msg = "Allocated {$assigned} workstation(s) across {$labsUsedCount} lab(s): "
                . "{$teamPlaced} Team seats, {$soloPlaced} Solo, {$judgePlaced} Judges, {$corePlaced} Core.";
        }

        return [
            'assigned'     => $assigned,
            'labs_used'    => $labsUsedCount,
            'first_lab_id' => $labOrder[0] ?? 0,
            'message'      => $msg,
        ];
    }

    // =========================================================================
    // SECTION 7: MANUAL SEAT ASSIGNMENT & UNASSIGN
    // =========================================================================
    public function unassignSeat(int $seatId)
    {
        $eventId = (int) $this->request->getPost('event_id');
        $labId   = (int) $this->request->getPost('laboratory_id');
        if ($eventId <= 0 || $seatId <= 0) {
            return redirect()->back()->with('error', 'Missing event or seat context.');
        }

        $this->allocationModel->deleteByEventAndSeat($eventId, $seatId);
        $this->allocationModel->logHistory([
            'event_id'      => $eventId,
            'laboratory_id' => $labId ?: null,
            'seat_id'       => $seatId,
            'action'        => 'released',
            'performed_by'  => $this->currentUserId(),
            'remarks'       => 'Seat unassigned manually',
            'created_at'    => date('Y-m-d H:i:s'),
        ]);

        return redirect()->to(base_url('laboratories?event_id=' . $eventId . ($labId ? '&lab_id=' . $labId : '')))->with('success', 'Workstation freed cleanly.');
    }

    public function manualAssign()
    {
        $eventId         = (int) $this->request->getPost('event_id');
        $seatId          = (int) $this->request->getPost('seat_id');
        $userId          = (int) $this->request->getPost('user_id');
        $typeOverride    = trim((string) ($this->request->getPost('assignee_type') ?: 'auto'));
        $replaceOccupied = (bool) $this->request->getPost('replace_occupied');

        if ($eventId <= 0 || $seatId <= 0 || $userId <= 0) {
            return redirect()->back()->with('error', 'Select an event, workstation seat, and person to assign.');
        }

        $seat = $this->seatModel->find($seatId);
        if (! $seat) {
            return redirect()->back()->with('error', 'Selected workstation was not found.');
        }
        if ((int) ($seat['is_available'] ?? 1) !== 1) {
            return redirect()->back()->with('error', 'Selected workstation is disabled/unavailable for assignment.');
        }
        $labId = (int) $seat['laboratory_id'];

        $userRow = $this->labModel->findUserWithRoleName($userId);
        if (! $userRow) {
            return redirect()->back()->with('error', 'Selected user account not found.');
        }

        $existingOnSeat = $this->allocationModel->findByEventAndSeat($eventId, $seatId);
        if ($existingOnSeat && ! $replaceOccupied && (int) $existingOnSeat['user_id'] !== $userId) {
            return redirect()->back()->with('error', 'That workstation is already occupied. Check "Replace / Reassign" or use Move/Swap in 3D.');
        }

        $reg = $this->labModel->findUserRegistrationForEvent($eventId, $userId);

        if (in_array($typeOverride, ['participant', 'team', 'judge', 'core_committee'], true)) {
            $assigneeType = $typeOverride;
        } elseif (($userRow['role_name'] ?? '') === 'judge') {
            $assigneeType = 'judge';
        } elseif (in_array($userRow['role_name'] ?? '', ['super_admin', 'college_president', 'teacher', 'verifier'], true)) {
            $assigneeType = 'core_committee';
        } else {
            $assigneeType = ! empty($reg['team_id']) ? 'team' : 'participant';
        }

        $mappedSeatType = match ($assigneeType) {
            'core_committee' => 'core_committee',
            'judge'          => 'judge',
            default          => 'participant',
        };

        $now = date('Y-m-d H:i:s');

        $this->db->transStart();
        $this->seatModel->update($seatId, [
            'seat_type'    => $mappedSeatType,
            'is_available' => 1,
        ]);

        $this->allocationModel->deleteByEventAndUser($eventId, $userId);
        if ($existingOnSeat) {
            $this->allocationModel->deleteByEventAndSeat($eventId, $seatId);
        }

        $this->allocationModel->insert([
            'event_id'        => $eventId,
            'laboratory_id'   => $labId,
            'seat_id'         => $seatId,
            'assignee_type'   => $assigneeType,
            'user_id'         => $userId,
            'team_id'         => $reg['team_id'] ?? null,
            'allocated_by'    => $this->currentUserId(),
            'allocation_mode' => 'manual',
            'status'          => 'allocated',
            'allocated_at'    => $now,
        ]);

        $this->allocationModel->logHistory([
            'event_id'      => $eventId,
            'laboratory_id' => $labId,
            'seat_id'       => $seatId,
            'action'        => 'reassigned',
            'new_assignee'  => $userRow['name'] . ' (' . $assigneeType . ')',
            'performed_by'  => $this->currentUserId(),
            'remarks'       => 'Manual seat assignment',
            'created_at'    => $now,
        ]);
        $this->db->transComplete();

        return redirect()->to(base_url('laboratories?event_id=' . $eventId . '&lab_id=' . $labId))
            ->with('success', "{$userRow['name']} assigned to {$seat['seat_label']} as " . ucwords(str_replace('_', ' ', $assigneeType)) . '.');
    }

    // Move occupant from source seat to target seat (or swap both if target occupied)
    public function moveOrSwapSeat()
    {
        $eventId      = (int) $this->request->getPost('event_id');
        $labId        = (int) $this->request->getPost('laboratory_id');
        $sourceSeatId = (int) $this->request->getPost('source_seat_id');
        $targetSeatId = (int) $this->request->getPost('target_seat_id');

        if ($eventId <= 0 || $sourceSeatId <= 0 || $targetSeatId <= 0 || $sourceSeatId === $targetSeatId) {
            return redirect()->back()->with('error', 'Choose two distinct workstations to move or swap.');
        }

        $srcAlloc = $this->allocationModel->findByEventAndSeat($eventId, $sourceSeatId);
        if (! $srcAlloc) {
            return redirect()->back()->with('error', 'Source workstation has no occupant to move.');
        }

        $targetSeat = $this->seatModel->findAvailableById($targetSeatId);
        if (! $targetSeat) {
            return redirect()->back()->with('error', 'Target workstation is unavailable.');
        }

        $tgtAlloc = $this->allocationModel->findByEventAndSeat($eventId, $targetSeatId);
        $now      = date('Y-m-d H:i:s');

        $this->db->transStart();
        $this->allocationModel->update((int) $srcAlloc['id'], [
            'seat_id'         => $targetSeatId,
            'laboratory_id'   => (int) $targetSeat['laboratory_id'],
            'allocation_mode' => 'manual',
            'allocated_by'    => $this->currentUserId(),
            'allocated_at'    => $now,
        ]);

        if ($tgtAlloc) {
            $srcSeat = $this->seatModel->find($sourceSeatId);
            $this->allocationModel->update((int) $tgtAlloc['id'], [
                'seat_id'         => $sourceSeatId,
                'laboratory_id'   => (int) ($srcSeat['laboratory_id'] ?? $labId),
                'allocation_mode' => 'manual',
                'allocated_by'    => $this->currentUserId(),
                'allocated_at'    => $now,
            ]);
        }

        $this->allocationModel->logHistory([
            'event_id'      => $eventId,
            'laboratory_id' => (int) $targetSeat['laboratory_id'],
            'seat_id'       => $targetSeatId,
            'action'        => 'reassigned',
            'performed_by'  => $this->currentUserId(),
            'remarks'       => $tgtAlloc ? "Swapped seats #{$sourceSeatId} <-> #{$targetSeatId}" : "Moved seat #{$sourceSeatId} -> #{$targetSeatId}",
            'created_at'    => $now,
        ]);
        $this->db->transComplete();

        return redirect()->to(base_url('laboratories?event_id=' . $eventId . '&lab_id=' . (int) $targetSeat['laboratory_id']))
            ->with('success', $tgtAlloc ? 'Workstations swapped cleanly in 3D.' : 'Occupant moved cleanly to ' . $targetSeat['seat_label'] . '.');
    }

    // Add a custom PC workstation inside the 3D lab
    public function addStation(int $labId)
    {
        $lab = $this->labModel->find($labId);
        if (! $lab) {
            return redirect()->back()->with('error', 'Laboratory not found.');
        }

        $eventId = (int) ($this->request->getPost('event_id') ?: 0);
        $posX    = (float) $this->request->getPost('pos_x');
        $posZ    = (float) $this->request->getPost('pos_z');
        $facing  = in_array($this->request->getPost('facing'), ['north', 'south', 'east', 'west'], true)
            ? (string) $this->request->getPost('facing')
            : 'north';

        $count  = $this->seatModel->countTotalInLab($labId) + 1;
        $maxRow = $this->seatModel->getMaxRowNum($labId);
        $label  = 'CSTM-' . $count;

        $this->seatModel->insert([
            'laboratory_id' => $labId,
            'seat_label'    => $label,
            'row_num'       => max(1, $maxRow),
            'col_num'       => $count,
            'facing'        => $facing,
            'pos_x'         => round($posX, 2),
            'pos_z'         => round($posZ, 2),
            'system_code'   => $lab['room_code'] . '-PC' . str_pad((string) $count, 2, '0', STR_PAD_LEFT),
            'seat_type'     => 'participant',
            'is_available'  => 1,
        ]);

        $this->labModel->update($labId, [
            'total_capacity'    => $count,
            'available_systems' => $this->seatModel->countAvailableInLab($labId),
        ]);

        return redirect()->to(base_url("laboratories?event_id={$eventId}&lab_id={$labId}"))
            ->with('success', "Added workstation {$label} at ({$posX}, {$posZ}) facing {$facing}.");
    }
}

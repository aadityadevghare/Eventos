<?php

namespace App\Controllers;

use App\Services\FileUploadService;
use App\Services\LabAiAnalyzerService;

/**
 * LaboratoryController
 * Manages single & multi-lab 3D workstation allocation, AI photo structure
 * detection (center divider islands, wall benches, aisles, rows, pods),
 * visibility rejection with resubmission, and real-time 3D/2D viewing.
 */
class LaboratoryController extends BaseController
{
    // =========================================================================
    // SECTION 1: LOAD LAB WORKSPACE, MULTI-LAB SUMMARIES & ALLOCATIONS
    // =========================================================================
    public function index(): string
    {
        $events  = $this->db->table('events')->where('deleted_at IS NULL', null, false)->orderBy('created_at', 'DESC')->get()->getResultArray();
        $eventId = (int) ($this->request->getGet('event_id') ?: ($events[0]['id'] ?? 0));
        $labs    = $this->db->table('laboratories')->where('is_active', 1)->orderBy('id', 'ASC')->get()->getResultArray();
        $labId   = (int) ($this->request->getGet('lab_id') ?: 0);

        // If viewer is a participant with an assigned lab, focus their allocated lab automatically
        if ($labId === 0 && $eventId > 0 && has_role('student')) {
            $myAlloc = $this->db->table('laboratory_allocations')
                ->where(['event_id' => $eventId, 'user_id' => $this->currentUserId()])
                ->get()
                ->getRowArray();
            if ($myAlloc) {
                $labId = (int) $myAlloc['laboratory_id'];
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
            $seats = $this->db->table('laboratory_seats')
                ->where('laboratory_id', $labId)
                ->orderBy('row_num', 'ASC')
                ->orderBy('col_num', 'ASC')
                ->get()
                ->getResultArray();

            if ($eventId > 0) {
                $allocRows = $this->db->table('laboratory_allocations la')
                    ->select('la.*, u.name AS assignee_name, r.display_name AS role_display, t.team_name, t.team_code')
                    ->join('users u', 'u.id = la.user_id', 'left')
                    ->join('roles r', 'r.id = u.role_id', 'left')
                    ->join('teams t', 't.id = la.team_id', 'left')
                    ->where(['la.event_id' => $eventId, 'la.laboratory_id' => $labId])
                    ->get()
                    ->getResultArray();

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
            $cap = $this->db->table('laboratory_seats')->where('laboratory_id', $lid)->countAllResults();
            $use = $this->db->table('laboratory_seats')->where(['laboratory_id' => $lid, 'is_available' => 1])->countAllResults();

            $counts = ['team' => 0, 'participant' => 0, 'judge' => 0, 'core_committee' => 0];
            if ($eventId > 0) {
                $rows = $this->db->table('laboratory_allocations')
                    ->select('assignee_type, COUNT(*) AS cnt')
                    ->where(['event_id' => $eventId, 'laboratory_id' => $lid])
                    ->groupBy('assignee_type')
                    ->get()
                    ->getResultArray();
                foreach ($rows as $r) {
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
            $allEventAllocations = $this->db->table('laboratory_allocations la')
                ->select('la.*, l.name AS lab_name, l.room_code, ls.seat_label, ls.system_code, ls.facing, u.name AS assignee_name, r.display_name AS role_display, t.team_name, t.team_code')
                ->join('laboratories l', 'l.id = la.laboratory_id')
                ->join('laboratory_seats ls', 'ls.id = la.seat_id')
                ->join('users u', 'u.id = la.user_id', 'left')
                ->join('roles r', 'r.id = u.role_id', 'left')
                ->join('teams t', 't.id = la.team_id', 'left')
                ->where('la.event_id', $eventId)
                ->orderBy('l.id', 'ASC')
                ->orderBy('ls.col_num', 'ASC')
                ->orderBy('ls.row_num', 'ASC')
                ->get()
                ->getResultArray();

            $allocatedUserIds = array_column(
                $this->db->table('laboratory_allocations')->select('user_id')->where('event_id', $eventId)->where('user_id IS NOT NULL', null, false)->get()->getResultArray(),
                'user_id'
            );

            $b = $this->db->table('registrations r')
                ->select('r.user_id, r.team_id, r.approval_status, u.name, t.team_name')
                ->join('users u', 'u.id = r.user_id')
                ->join('teams t', 't.id = r.team_id', 'left')
                ->where('r.event_id', $eventId)
                ->whereIn('r.approval_status', ['approved', 'pending']);
            if ($allocatedUserIds !== []) {
                $b->whereNotIn('r.user_id', $allocatedUserIds);
            }
            $unassigned = $b->get()->getResultArray();

            $demandStats['approved_participants'] = $this->db->table('registrations')
                ->where(['event_id' => $eventId, 'approval_status' => 'approved'])->countAllResults();
            $demandStats['pending_participants'] = $this->db->table('registrations')
                ->where(['event_id' => $eventId, 'approval_status' => 'pending'])->countAllResults();
            $demandStats['teams_count'] = $this->db->table('teams')
                ->where('event_id', $eventId)->countAllResults();
            $demandStats['judges_count'] = count($this->getEventJudgeIds($eventId));
            $demandStats['core_count']   = count($this->getEventCoreIds($eventId, false));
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
            $regUsers = $this->db->table('registrations r')
                ->select('u.id AS user_id, u.name, u.email, r.team_id, r.approval_status, t.team_name, "student" AS role_name, "Participant" AS role_label')
                ->join('users u', 'u.id = r.user_id')
                ->join('teams t', 't.id = r.team_id', 'left')
                ->where('r.event_id', $eventId)
                ->whereIn('r.approval_status', ['approved', 'pending'])
                ->where('u.deleted_at IS NULL', null, false)
                ->orderBy('u.name', 'ASC')
                ->get()
                ->getResultArray();

            $seenIds = [];
            foreach ($regUsers as $ru) {
                $uid                = (int) $ru['user_id'];
                $seenIds[$uid]      = true;
                $ru['current_seat'] = $allocByUser[$uid] ?? null;
                $ru['group']        = 'Participants & Teams';
                $assignablePeople[] = $ru;
            }

            // 2. Judges & Organizing / Core Committee staff
            $staffAndJudges = $this->db->table('users u')
                ->select('u.id AS user_id, u.name, u.email, r.name AS role_name, r.display_name AS role_label')
                ->join('roles r', 'r.id = u.role_id')
                ->whereIn('r.name', ['judge', 'verifier', 'teacher', 'college_president', 'super_admin'])
                ->where('u.is_active', 1)
                ->where('u.deleted_at IS NULL', null, false)
                ->orderBy('r.id', 'ASC')
                ->orderBy('u.name', 'ASC')
                ->get()
                ->getResultArray();

            foreach ($staffAndJudges as $su) {
                $uid = (int) $su['user_id'];
                if (isset($seenIds[$uid])) {
                    continue;
                }
                $su['team_id']      = null;
                $su['team_name']    = null;
                $su['approval_status'] = 'approved';
                $su['current_seat'] = $allocByUser[$uid] ?? null;
                $su['group']        = $su['role_name'] === 'judge' ? 'Judges' : 'Core Committee & Organizers';
                $assignablePeople[] = $su;
            }
        }

        return $this->render('laboratories/index', [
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
            'isManager'           => has_role(['super_admin', 'teacher', 'college_president', 'verifier']),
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

        if ($this->db->table('laboratories')->where('room_code', $roomCode)->countAllResults() > 0) {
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
            $up = (new FileUploadService($this->db))->storePublic($imgFile, 'labs', ['png', 'jpg', 'jpeg', 'webp'], 8192);
            if (! $up['ok']) {
                return redirect()->back()->with('error', $up['error']);
            }
            $absPath  = FCPATH . $up['relative_path'];
            $analysis = $analyzer->analyzeLabImage($absPath);

            if (! $analysis['ok']) {
                @unlink($absPath);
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

        $this->db->transStart();
        $this->db->table('laboratories')->insert([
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
        ]);
        $labId = (int) $this->db->insertID();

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
        $lab = $this->db->table('laboratories')->where('id', $labId)->get()->getRowArray();
        if (! $lab) {
            return redirect()->back()->with('error', 'Laboratory not found.');
        }

        $eventId = (int) ($this->request->getPost('event_id') ?: 0);
        $imgFile = $this->request->getFile('lab_image');
        if (! $imgFile || ! $imgFile->isValid()) {
            return redirect()->back()->with('error', 'Please choose a valid lab photo or floor plan (PNG/JPG/WEBP).');
        }

        $up = (new FileUploadService($this->db))->storePublic($imgFile, 'labs', ['png', 'jpg', 'jpeg', 'webp'], 8192);
        if (! $up['ok']) {
            return redirect()->back()->with('error', $up['error']);
        }

        $absPath  = FCPATH . $up['relative_path'];
        $analysis = (new LabAiAnalyzerService())->analyzeLabImage($absPath);

        if (! $analysis['ok']) {
            @unlink($absPath);
            $this->db->table('laboratories')->where('id', $labId)->update([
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
        $lab = $this->db->table('laboratories')->where('id', $labId)->get()->getRowArray();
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

        $this->db->transStart();
        $this->db->table('laboratories')->where('id', $labId)->update([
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

        $this->db->table('laboratory_allocations')->where('laboratory_id', $labId)->delete();
        $this->db->table('laboratory_seats')->where('laboratory_id', $labId)->delete();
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
                // Front-most station near coordinator/entrance defaults to Core zone
                $seatType = 'core_committee';
            } elseif ($total >= 4 && $num === 2) {
                // Second front station defaults to Judge zone
                $seatType = 'judge';
            }

            $this->db->table('laboratory_seats')->insert([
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
        $seat = $this->db->table('laboratory_seats')->where('id', $seatId)->get()->getRowArray();
        if (! $seat) {
            return redirect()->back()->with('error', 'Seat not found.');
        }

        $next = (int) $seat['is_available'] === 1 ? 0 : 1;
        $this->db->table('laboratory_seats')->where('id', $seatId)->update([
            'is_available' => $next,
            'seat_type'    => $next ? 'participant' : 'disabled',
        ]);

        $availCount = $this->db->table('laboratory_seats')->where(['laboratory_id' => $seat['laboratory_id'], 'is_available' => 1])->countAllResults();
        $this->db->table('laboratories')->where('id', $seat['laboratory_id'])->update(['available_systems' => $availCount]);

        return redirect()->back()->with('success', "Seat {$seat['seat_label']} updated.");
    }

    public function setSeatType(int $seatId)
    {
        $seat = $this->db->table('laboratory_seats')->where('id', $seatId)->get()->getRowArray();
        if (! $seat) {
            return redirect()->back()->with('error', 'Seat not found.');
        }

        $type = (string) $this->request->getPost('seat_type');
        if (! in_array($type, ['participant', 'judge', 'core_committee', 'disabled'], true)) {
            return redirect()->back()->with('error', 'Invalid zone type.');
        }

        $this->db->table('laboratory_seats')->where('id', $seatId)->update([
            'seat_type'    => $type,
            'is_available' => $type === 'disabled' ? 0 : 1,
        ]);

        $availCount = $this->db->table('laboratory_seats')->where(['laboratory_id' => $seat['laboratory_id'], 'is_available' => 1])->countAllResults();
        $this->db->table('laboratories')->where('id', $seat['laboratory_id'])->update(['available_systems' => $availCount]);

        return redirect()->back()->with('success', "Seat {$seat['seat_label']} zone updated to " . ucwords(str_replace('_', ' ', $type)) . '.');
    }

    public function rotateSeat(int $seatId)
    {
        $seat = $this->db->table('laboratory_seats')->where('id', $seatId)->get()->getRowArray();
        if (! $seat) {
            return redirect()->back()->with('error', 'Seat not found.');
        }
        $order   = ['north', 'east', 'south', 'west'];
        $idx     = array_search($seat['facing'] ?? 'north', $order, true);
        $nextDir = $order[(($idx === false ? 0 : $idx) + 1) % 4];
        $this->db->table('laboratory_seats')->where('id', $seatId)->update(['facing' => $nextDir]);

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

        $rawLabIds       = (array) $this->request->getPost('lab_ids');
        $selectedLabIds  = array_values(array_filter(array_map('intval', $rawLabIds), static fn ($id) => $id > 0));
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
        $event   = $this->db->table('events')->where('id', $eventId)->get()->getRowArray();
        $coreIds = [];
        if ($event && ! empty($event['created_by'])) {
            $coreIds[] = (int) $event['created_by'];
        }
        foreach ($this->db->table('verification_staff_permissions')->where(['event_id' => $eventId, 'is_active' => 1])->get()->getResultArray() as $vp) {
            $coreIds[] = (int) $vp['user_id'];
        }
        foreach ($this->db->table('event_permissions')->where(['event_id' => $eventId, 'is_active' => 1])->get()->getResultArray() as $ep) {
            $coreIds[] = (int) $ep['user_id'];
        }
        if ($includeAllStaff) {
            $staffRows = $this->db->table('users u')
                ->select('u.id')
                ->join('roles r', 'r.id = u.role_id')
                ->whereIn('r.name', ['college_president', 'teacher', 'verifier'])
                ->where('u.is_active', 1)
                ->where('u.deleted_at IS NULL', null, false)
                ->get()
                ->getResultArray();
            foreach ($staffRows as $sr) {
                $coreIds[] = (int) $sr['id'];
            }
        }
        return array_values(array_unique($coreIds));
    }

    protected function getEventJudgeIds(int $eventId): array
    {
        return array_values(array_unique(array_map('intval', array_column(
            $this->db->table('judge_assignments')->select('judge_user_id')->where('event_id', $eventId)->get()->getResultArray(),
            'judge_user_id'
        ))));
    }

    protected function runSmartAllocation(int $eventId, bool $regenerate, array $options = []): array
    {
        $now              = date('Y-m-d H:i:s');
        $actorId          = $this->currentUserId();
        $selectedLabIds   = $options['lab_ids'] ?? [];
        $distributionMode = $options['distribution_mode'] ?? 'balanced';
        $includePending   = (bool) ($options['include_pending'] ?? false);
        $includeAllStaff  = (bool) ($options['include_all_staff'] ?? false);

        $this->db->transStart();

        if ($regenerate) {
            $this->db->table('laboratory_allocations')->where('event_id', $eventId)->delete();
            $this->db->table('allocation_history')->insert([
                'event_id'     => $eventId,
                'action'       => 'regenerated',
                'performed_by' => $actorId,
                'remarks'      => 'Regenerated AI smart multi-lab seating (' . $distributionMode . ')',
                'created_at'   => $now,
            ]);
        }

        $allocatedUsers = array_map('intval', array_column(
            $this->db->table('laboratory_allocations')->select('user_id')->where('event_id', $eventId)->where('user_id IS NOT NULL', null, false)->get()->getResultArray(),
            'user_id'
        ));
        $occupiedSeats = array_map('intval', array_column(
            $this->db->table('laboratory_allocations')->select('seat_id')->where('event_id', $eventId)->get()->getResultArray(),
            'seat_id'
        ));

        $seatQuery = $this->db->table('laboratory_seats ls')
            ->select('ls.*, l.name AS lab_name')
            ->join('laboratories l', 'l.id = ls.laboratory_id')
            ->where(['l.is_active' => 1, 'ls.is_available' => 1, 'ls.seat_type !=' => 'disabled']);

        if ($selectedLabIds !== []) {
            $seatQuery->whereIn('ls.laboratory_id', $selectedLabIds);
        }

        // Order seats structurally (by column bench / row) so teams sit side-by-side in the room structure
        $allSeats = $seatQuery
            ->orderBy('ls.laboratory_id', 'ASC')
            ->orderBy('ls.col_num', 'ASC')
            ->orderBy('ls.row_num', 'ASC')
            ->get()
            ->getResultArray();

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

        // Preserve user's selected lab ordering when choosing across multiple labs
        $labOrder = $selectedLabIds !== []
            ? $selectedLabIds
            : array_values(array_unique(array_map(static fn ($s) => (int) $s['laboratory_id'], $freeSeats)));

        $labAssignedCounts = array_fill_keys($labOrder, 0);
        foreach ($this->db->table('laboratory_allocations')->select('laboratory_id, COUNT(*) AS cnt')->where('event_id', $eventId)->groupBy('laboratory_id')->get()->getResultArray() as $lr) {
            if (isset($labAssignedCounts[(int) $lr['laboratory_id']])) {
                $labAssignedCounts[(int) $lr['laboratory_id']] = (int) $lr['cnt'];
            }
        }

        $assignSeat = function (array $seat, string $assigneeType, int $userId, ?int $teamId = null) use ($eventId, $actorId, $now, &$allocatedUsers, &$freeSeats, &$labAssignedCounts, &$labsTouched) {
            $lid = (int) $seat['laboratory_id'];
            $this->db->table('laboratory_allocations')->insert([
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

        $labsTouched = [];
        $assigned    = 0;
        $teamPlaced  = 0;
        $soloPlaced  = 0;
        $corePlaced  = 0;
        $judgePlaced = 0;
        $notifs      = [];

        // Helper: rank lab IDs according to distribution mode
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
                    $this->db->table('laboratory_seats')->where('id', $seat['id'])->update(['seat_type' => 'core_committee']);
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
                        $this->db->table('laboratory_seats')->where('id', $seat['id'])->update(['seat_type' => 'judge']);
                        break;
                    }
                }
            }
            if (! $seat) {
                foreach ($freeSeats as $fs) {
                    if ($fs['seat_type'] === 'judge' || (int) $fs['row_num'] === 1) {
                        $seat = $fs;
                        $this->db->table('laboratory_seats')->where('id', $seat['id'])->update(['seat_type' => 'judge']);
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

        // 3. Collect Participants & Teams (approved, plus pending if explicitly enabled)
        $allowedStatuses = $includePending ? ['approved', 'pending'] : ['approved'];
        $participants    = $this->db->table('registrations')
            ->where('event_id', $eventId)
            ->whereIn('approval_status', $allowedStatuses)
            ->orderBy('team_id', 'ASC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $teamsMap = [];
        $solos    = [];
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
                // Try contiguous along same column/bench first (matches Center Island / Wall Bench photos!)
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

            // Last resort across selected labs if no single lab has enough free seats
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

        $this->db->table('laboratory_allocations')->where(['event_id' => $eventId, 'seat_id' => $seatId])->delete();
        $this->db->table('allocation_history')->insert([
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

        $seat = $this->db->table('laboratory_seats')->where('id', $seatId)->get()->getRowArray();
        if (! $seat) {
            return redirect()->back()->with('error', 'Selected workstation was not found.');
        }
        $labId = (int) $seat['laboratory_id'];

        $userRow = $this->db->table('users u')
            ->select('u.id, u.name, r.name AS role_name')
            ->join('roles r', 'r.id = u.role_id')
            ->where('u.id', $userId)
            ->get()
            ->getRowArray();
        if (! $userRow) {
            return redirect()->back()->with('error', 'Selected user account not found.');
        }

        $existingOnSeat = $this->db->table('laboratory_allocations')
            ->where(['event_id' => $eventId, 'seat_id' => $seatId])
            ->get()
            ->getRowArray();
        if ($existingOnSeat && ! $replaceOccupied && (int) $existingOnSeat['user_id'] !== $userId) {
            return redirect()->back()->with('error', 'That workstation is already occupied. Check "Replace / Reassign" or use Move/Swap in 3D.');
        }

        $reg = $this->db->table('registrations')->where(['event_id' => $eventId, 'user_id' => $userId])->get()->getRowArray();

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
        // Ensure target seat is active and reflects assigned zone type cleanly
        $this->db->table('laboratory_seats')->where('id', $seatId)->update([
            'seat_type'    => $mappedSeatType,
            'is_available' => 1,
        ]);

        // Clear any previous seat held by this user in this event, and clear target seat if replacing
        $this->db->table('laboratory_allocations')->where(['event_id' => $eventId, 'user_id' => $userId])->delete();
        if ($existingOnSeat) {
            $this->db->table('laboratory_allocations')->where(['event_id' => $eventId, 'seat_id' => $seatId])->delete();
        }

        $this->db->table('laboratory_allocations')->insert([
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

        $this->db->table('allocation_history')->insert([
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

        $srcAlloc = $this->db->table('laboratory_allocations')->where(['event_id' => $eventId, 'seat_id' => $sourceSeatId])->get()->getRowArray();
        if (! $srcAlloc) {
            return redirect()->back()->with('error', 'Source workstation has no occupant to move.');
        }

        $targetSeat = $this->db->table('laboratory_seats')->where(['id' => $targetSeatId, 'is_available' => 1])->get()->getRowArray();
        if (! $targetSeat) {
            return redirect()->back()->with('error', 'Target workstation is unavailable.');
        }

        $tgtAlloc = $this->db->table('laboratory_allocations')->where(['event_id' => $eventId, 'seat_id' => $targetSeatId])->get()->getRowArray();
        $now      = date('Y-m-d H:i:s');

        $this->db->transStart();
        $this->db->table('laboratory_allocations')->where('id', $srcAlloc['id'])->update([
            'seat_id'         => $targetSeatId,
            'laboratory_id'   => (int) $targetSeat['laboratory_id'],
            'allocation_mode' => 'manual',
            'allocated_by'    => $this->currentUserId(),
            'allocated_at'    => $now,
        ]);

        if ($tgtAlloc) {
            $srcSeat = $this->db->table('laboratory_seats')->where('id', $sourceSeatId)->get()->getRowArray();
            $this->db->table('laboratory_allocations')->where('id', $tgtAlloc['id'])->update([
                'seat_id'         => $sourceSeatId,
                'laboratory_id'   => (int) ($srcSeat['laboratory_id'] ?? $labId),
                'allocation_mode' => 'manual',
                'allocated_by'    => $this->currentUserId(),
                'allocated_at'    => $now,
            ]);
        }

        $this->db->table('allocation_history')->insert([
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
        $lab = $this->db->table('laboratories')->where('id', $labId)->get()->getRowArray();
        if (! $lab) {
            return redirect()->back()->with('error', 'Laboratory not found.');
        }

        $eventId = (int) ($this->request->getPost('event_id') ?: 0);
        $posX    = (float) $this->request->getPost('pos_x');
        $posZ    = (float) $this->request->getPost('pos_z');
        $facing  = in_array($this->request->getPost('facing'), ['north', 'south', 'east', 'west'], true)
            ? (string) $this->request->getPost('facing')
            : 'north';

        $count   = $this->db->table('laboratory_seats')->where('laboratory_id', $labId)->countAllResults() + 1;
        $maxRow  = (int) ($this->db->table('laboratory_seats')->selectMax('row_num')->where('laboratory_id', $labId)->get()->getRowArray()['row_num'] ?? 1);
        $label   = 'CSTM-' . $count;

        $this->db->table('laboratory_seats')->insert([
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

        $this->db->table('laboratories')->where('id', $labId)->update([
            'total_capacity'    => $count,
            'available_systems' => $this->db->table('laboratory_seats')->where(['laboratory_id' => $labId, 'is_available' => 1])->countAllResults(),
        ]);

        return redirect()->to(base_url("laboratories?event_id={$eventId}&lab_id={$labId}"))
            ->with('success', "Added workstation {$label} at ({$posX}, {$posZ}) facing {$facing}.");
    }
}

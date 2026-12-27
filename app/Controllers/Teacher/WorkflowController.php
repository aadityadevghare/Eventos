<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;
use App\Models\CertificateModel;
use App\Models\EvaluationRubricModel;
use App\Models\EventModel;
use App\Models\EventRoundModel;
use App\Models\JudgeAssignmentModel;
use App\Models\LaboratoryModel;
use App\Models\ProjectSubmissionModel;
use App\Models\RegistrationModel;
use App\Models\ResultModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

// =============================================================================
// EVENT LIFECYCLE WORKFLOW CONTROLLER (REGISTRATION TO CERTIFICATES PIPELINE)
// =============================================================================
class WorkflowController extends BaseController
{
    protected EventModel $eventModel;
    protected EventRoundModel $roundModel;
    protected EvaluationRubricModel $rubricModel;
    protected RegistrationModel $registrationModel;
    protected ProjectSubmissionModel $submissionModel;
    protected JudgeAssignmentModel $judgeAssignmentModel;
    protected ResultModel $resultModel;
    protected CertificateModel $certificateModel;
    protected LaboratoryModel $labModel;
    protected UserModel $userModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->eventModel           = new EventModel($this->db);
        $this->roundModel           = new EventRoundModel($this->db);
        $this->rubricModel          = new EvaluationRubricModel($this->db);
        $this->registrationModel    = new RegistrationModel($this->db);
        $this->submissionModel      = new ProjectSubmissionModel($this->db);
        $this->judgeAssignmentModel = new JudgeAssignmentModel($this->db);
        $this->resultModel          = new ResultModel($this->db);
        $this->certificateModel     = new CertificateModel($this->db);
        $this->labModel             = new LaboratoryModel($this->db);
        $this->userModel            = new UserModel($this->db);
    }

    public function index(): string
    {
        // Scope selectable events cleanly by institution unless Super Admin
        $events  = $this->eventModel->getFilteredEvents($this->currentCollegeId(), has_role('super_admin'));
        $eventId = (int) ($this->request->getGet('event_id') ?: ($events[0]['id'] ?? 0));

        $activeEvent = null;
        foreach ($events as $ev) {
            if ((int) $ev['id'] === $eventId) {
                $activeEvent = $ev;
                break;
            }
        }
        if (! $activeEvent && $events !== []) {
            $activeEvent = $events[0];
            $eventId     = (int) $activeEvent['id'];
        }

        $rounds                  = [];
        $rubrics                 = $this->rubricModel->getAllOrderedForSelect();
        $registrations           = [];
        $submissions             = [];
        $filesMap                = [];
        $duplicates              = [];
        $judges                  = $this->userModel->getJudgesWithWorkload();
        $assignmentsBySubmission = [];
        $coiMap                  = [];
        $calibrationRows         = [];
        $calculations            = [];
        $approval                = null;
        $publishedResults        = [];
        $templates               = $this->certificateModel->getTemplatesOrdered();
        $certificates            = [];

        $metrics = [
            'rounds_total'      => 0,
            'rounds_with_rubric'=> 0,
            'reg_total'         => 0,
            'reg_approved'      => 0,
            'reg_pending_kyc'   => 0,
            'passes_issued'     => 0,
            'checkins_done'     => 0,
            'lab_seats'         => 0,
            'submissions_total' => 0,
            'subs_assigned'     => 0,
            'subs_locked'       => 0,
            'dup_pending'       => 0,
            'eval_total'        => 0,
            'eval_done'         => 0,
            'eval_pending'      => 0,
            'calcs_count'       => 0,
            'results_published' => false,
            'certs_total'       => 0,
            'certs_winners'     => 0,
            'certs_valid'       => 0,
        ];

        if ($eventId > 0 && $activeEvent) {
            $rounds        = $this->roundModel->getByEventWithRubricTitle($eventId);
            $registrations = $this->registrationModel->getForParticipantReview($eventId);
            $submissions   = $this->submissionModel->getTeacherMonitorList($eventId);
            $duplicates    = $this->submissionModel->getDuplicateLogs($eventId);
            $calibrationRows  = $this->judgeAssignmentModel->getCalibrationMonitor($eventId);
            $calculations     = $this->resultModel->getCalculationsForEventManage($eventId);
            $approval         = $this->resultModel->getApprovalByEvent($eventId);
            $publishedResults = $this->resultModel->getPublishedForEvent($eventId);
            $certificates     = $this->certificateModel->getByEvent($eventId);

            foreach ($submissions as $s) {
                $sid = (int) $s['id'];
                $filesMap[$sid] = $this->submissionModel->getFilesForSubmission($sid);
            }

            $submissionIds           = array_map(static fn ($s) => (int) $s['id'], $submissions);
            $assignmentsBySubmission = $this->judgeAssignmentModel->getAssignmentsBySubmissionIds($submissionIds);

            foreach ($submissions as $s) {
                $sid = (int) $s['id'];
                foreach ($judges as $j) {
                    $jid = (int) $j['id'];
                    $coi = $this->judgeAssignmentModel->checkConflictOfInterest($jid, $sid);
                    if ($coi !== null) {
                        $coiMap[$sid][$jid] = $coi;
                    }
                }
            }

            $evalStats = $this->judgeAssignmentModel->getStatsByEvents([$eventId]);

            $metrics['rounds_total']       = count($rounds);
            $metrics['rounds_with_rubric'] = count(array_filter($rounds, static fn ($r) => ! empty($r['rubric_id'])));
            $metrics['reg_total']          = count($registrations);
            $metrics['reg_approved']       = count(array_filter($registrations, static fn ($r) => $r['approval_status'] === 'approved'));
            $metrics['reg_pending_kyc']    = count(array_filter($registrations, static fn ($r) => $r['approval_status'] === 'pending' || $r['kyc_status'] === 'pending'));
            $metrics['passes_issued']      = (int) $this->db->table('event_passes')->where('event_id', $eventId)->countAllResults();
            $metrics['checkins_done']      = (int) $this->db->table('event_checkins')->where('event_id', $eventId)->countAllResults();
            $metrics['lab_seats']          = $this->labModel->countAllocatedByEvents([$eventId]);
            $metrics['submissions_total']  = count($submissions);
            $metrics['subs_locked']        = count(array_filter($submissions, static fn ($s) => (int) $s['is_locked'] === 1 || $s['status'] === 'locked'));
            $metrics['dup_pending']        = count(array_filter($duplicates, static fn ($d) => $d['review_status'] === 'pending'));
            $metrics['eval_total']         = $evalStats['total'];
            $metrics['eval_done']          = $evalStats['completed'];
            $metrics['eval_pending']       = max(0, $evalStats['total'] - $evalStats['completed']);
            $metrics['calcs_count']        = count($calculations);
            $metrics['results_published']  = ! empty($publishedResults) || ($activeEvent['status'] === 'results_published');
            $metrics['certs_total']        = count($certificates);
            $metrics['certs_winners']      = count(array_filter($certificates, static fn ($c) => in_array($c['category'], ['first_place', 'second_place', 'third_place', 'special'], true)));
            $metrics['certs_valid']        = count(array_filter($certificates, static fn ($c) => $c['status'] === 'valid'));

            foreach ($submissions as $s) {
                if (! empty($assignmentsBySubmission[(int) $s['id']])) {
                    $metrics['subs_assigned']++;
                }
            }
        }

        return $this->appTemplate('teacher/workflow', [
            'pageTitle'               => 'End-to-End Event Workflow Pipeline',
            'pageSubtitle'            => 'Complete organizer & president flow: registrations, KYC, submissions, judge assignment, scoring, results, and certificates',
            'events'                  => $events,
            'activeEvent'             => $activeEvent,
            'activeEventId'           => $eventId,
            'rounds'                  => $rounds,
            'rubrics'                 => $rubrics,
            'registrations'           => $registrations,
            'submissions'             => $submissions,
            'filesMap'                => $filesMap,
            'duplicates'              => $duplicates,
            'judges'                  => $judges,
            'assignmentsBySubmission' => $assignmentsBySubmission,
            'coiMap'                  => $coiMap,
            'calibrationRows'         => $calibrationRows,
            'calculations'            => $calculations,
            'approval'                => $approval,
            'publishedResults'        => $publishedResults,
            'templates'               => $templates,
            'certificates'            => $certificates,
            'metrics'                 => $metrics,
        ]);
    }
}

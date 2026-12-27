<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;
use App\Models\EventModel;
use App\Models\JudgeAssignmentModel;
use App\Models\RegistrationModel;
use App\Models\ResultModel;
use App\Services\ResultCalculationService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class ResultController extends BaseController
{
    protected EventModel $eventModel;
    protected ResultModel $resultModel;
    protected JudgeAssignmentModel $judgeAssignmentModel;
    protected RegistrationModel $registrationModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->eventModel           = new EventModel($this->db);
        $this->resultModel          = new ResultModel($this->db);
        $this->judgeAssignmentModel = new JudgeAssignmentModel($this->db);
        $this->registrationModel    = new RegistrationModel($this->db);
    }

    public function index(): string
    {
        $events  = $this->eventModel->getAllActiveEvents();
        $eventId = (int) ($this->request->getGet('event_id') ?: ($events[0]['id'] ?? 0));

        $activeEvent     = null;
        $calculations    = [];
        $approval        = null;
        $evalLocks       = [];
        $changeLogs      = [];
        $calibrationRows = [];

        if ($eventId > 0) {
            $activeEvent     = $this->eventModel->find($eventId);
            $calculations    = $this->resultModel->getCalculationsForEventManage($eventId);
            $approval        = $this->resultModel->getApprovalByEvent($eventId);
            $evalLocks       = $this->resultModel->getEvaluationLocksByEvent($eventId);
            $changeLogs      = $this->resultModel->getChangeLogsByEvent($eventId);
            $calibrationRows = $this->judgeAssignmentModel->getCalibrationMonitor($eventId);
        }

        return $this->appTemplate('teacher/results', [
            'pageTitle'       => 'Automated Results & Tamper Audit',
            'pageSubtitle'    => 'Run backend score aggregation, inspect multi-judge variance, approve & publish results',
            'events'          => $events,
            'activeEvent'     => $activeEvent,
            'activeEventId'   => $eventId,
            'calculations'    => $calculations,
            'approval'        => $approval,
            'evalLocks'       => $evalLocks,
            'changeLogs'      => $changeLogs,
            'calibrationRows' => $calibrationRows,
        ]);
    }

    public function calculate(int $eventId)
    {
        $res = (new ResultCalculationService($this->db))->calculateForEvent($eventId, $this->currentUserId());
        return redirect()->to($this->safeRedirectUrl(base_url('teacher/results?event_id=' . $eventId)))
            ->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function reopenEvaluation(int $assignmentId)
    {
        $reason = trim((string) $this->request->getPost('reason'));
        if ($reason === '') {
            return redirect()->back()->with('error', 'A modification/reopen reason is mandatory for audit integrity.');
        }

        $assign = $this->judgeAssignmentModel->find($assignmentId);
        if (! $assign) {
            return redirect()->back()->with('error', 'Evaluation assignment not found.');
        }

        $fb  = $this->judgeAssignmentModel->getFeedbackByAssignment($assignmentId);
        $now = date('Y-m-d H:i:s');

        $this->db->transStart();
        $this->resultModel->reopenEvaluationAssignment($assignmentId, $this->currentUserId(), $reason, $now);
        $this->audit->logResultChange(
            (int) $assign['event_id'],
            (int) $assign['round_id'],
            (int) $assign['submission_id'],
            $assignmentId,
            null,
            'evaluation_reopen',
            $fb ? (float) $fb['total_score'] : null,
            null,
            $reason
        );
        $this->db->transComplete();

        $this->notifier->send((int) $assign['judge_user_id'], 'Evaluation Reopened', 'Your evaluation for assignment #' . $assignmentId . ' was reopened. Reason: ' . $reason, 'warning', (int) $assign['event_id'], '/judge/evaluate/' . $assignmentId);

        return redirect()->to(base_url('teacher/results?event_id=' . $assign['event_id']))->with('success', 'Evaluation unlocked and logged in audit trail.');
    }

    public function approveAndPublish(int $eventId)
    {
        $calcs = $this->resultModel->getRawOverallCalculationsByEvent($eventId);
        if ($calcs === []) {
            return redirect()->back()->with('error', 'Calculate results first before publishing.');
        }

        $now     = date('Y-m-d H:i:s');
        $actorId = $this->currentUserId();
        $remarks = trim((string) $this->request->getPost('remarks')) ?: 'Approved and published officially';

        $this->db->transStart();
        $this->resultModel->publishEventResults($eventId, $calcs, $actorId, $remarks, $now);
        $this->audit->logResultChange($eventId, null, null, null, null, 'result_publish', null, null, 'Official event results approved and published');
        $this->db->transComplete();

        $userIds = $this->registrationModel->getApprovedUserIdsByEvent($eventId);
        $event   = $this->eventModel->find($eventId);
        $this->notifier->sendBulk($userIds, 'Results Published: ' . ($event['title'] ?? 'Event'), 'Official rankings, marks, and judge feedback are now available in your dashboard.', 'result', $eventId, '/student/results');

        return redirect()->to($this->safeRedirectUrl(base_url('teacher/results?event_id=' . $eventId)))
            ->with('success', 'Results approved, published, and marks revealed to participants! Proceed to Certificates to issue Winner & Participation awards.');
    }
}

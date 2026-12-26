<?php

namespace App\Controllers\Judge;

use App\Controllers\BaseController;
use App\Models\JudgeAssignmentModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class DashboardController extends BaseController
{
    protected JudgeAssignmentModel $assignmentModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->assignmentModel = new JudgeAssignmentModel($this->db);
    }

    public function index(): string
    {
        $judgeId     = $this->currentUserId();
        $assignments = $this->assignmentModel->getBlindAssignmentsForJudge($judgeId);

        $eventIds    = array_unique(array_column($assignments, 'event_id'));
        $pending     = count(array_filter($assignments, static fn ($a) => in_array($a['assignment_status'], ['assigned', 'in_progress', 'reopened'], true)));
        $drafts      = count(array_filter($assignments, static fn ($a) => $a['assignment_status'] === 'in_progress'));
        $completed   = count(array_filter($assignments, static fn ($a) => $a['assignment_status'] === 'submitted'));
        $shortlisted = count(array_filter($assignments, static fn ($a) => (int) ($a['is_shortlisted'] ?? 0) === 1));

        return $this->appTemplate('judge/dashboard', [
            'pageTitle'        => 'Judge Evaluation Dashboard',
            'pageSubtitle'     => 'Anonymous project evaluation — participant and team identities are strictly shielded',
            'assignments'      => $assignments,
            'eventCount'       => count($eventIds),
            'pendingCount'     => $pending,
            'draftCount'       => $drafts,
            'completedCount'   => $completed,
            'shortlistedCount' => $shortlisted,
            'notifications'    => $this->notifier->recent($judgeId, 5),
        ]);
    }
}

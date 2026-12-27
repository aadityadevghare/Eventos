<?php

namespace App\Controllers\President;

use App\Controllers\BaseController;
use App\Models\AuditLogModel;
use App\Models\EventModel;
use App\Models\JudgeAssignmentModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class DashboardController extends BaseController
{
    protected EventModel $eventModel;
    protected JudgeAssignmentModel $assignmentModel;
    protected AuditLogModel $auditModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->eventModel      = new EventModel($this->db);
        $this->assignmentModel = new JudgeAssignmentModel($this->db);
        $this->auditModel      = new AuditLogModel($this->db);
    }

    public function index(): string
    {
        $events = $this->eventModel->getPresidentDashboardEvents($this->currentCollegeId());

        $stats = [
            'total_events'    => count($events),
            'upcoming_events' => count(array_filter($events, fn ($e) => in_array($e['status'], ['upcoming', 'registration_open'], true))),
            'ongoing_events'  => count(array_filter($events, fn ($e) => in_array($e['status'], ['ongoing', 'evaluation'], true))),
            'participants'    => array_sum(array_column($events, 'participant_count')),
            'submissions'     => array_sum(array_column($events, 'submission_count')),
            'certificates'    => array_sum(array_column($events, 'certificate_count')),
            'total_expenses'  => array_sum(array_column($events, 'total_expense')),
        ];

        $eventIds  = array_column($events, 'id');
        $evalStats = $this->assignmentModel->getStatsByEvents($eventIds);

        return $this->appTemplate('president/dashboard', [
            'pageTitle'        => 'College President Dashboard',
            'pageSubtitle'     => 'Executive overview of college events, evaluations, participation, and budgets',
            'stats'            => $stats,
            'evalStats'        => $evalStats,
            'events'           => $events,
            'recentActivities' => $this->auditModel->getRecentWithActor(8),
        ]);
    }
}

<?php

namespace App\Controllers\President;

use App\Controllers\BaseController;

class DashboardController extends BaseController
{
    public function index(): string
    {
        $collegeId = $this->currentCollegeId();

        $eventQuery = $this->db->table('events e')
            ->select('e.*, ec.name AS category_name, u.name AS coordinator_name, (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id AND r.approval_status = "approved") AS participant_count, (SELECT COALESCE(SUM(ee.amount), 0) FROM event_expenses ee WHERE ee.event_id = e.id AND ee.deleted_at IS NULL) AS total_expense')
            ->join('event_categories ec', 'ec.id = e.category_id', 'left')
            ->join('users u', 'u.id = e.created_by', 'left')
            ->where('e.deleted_at IS NULL', null, false);

        if ($collegeId) {
            $eventQuery->where('e.college_id', $collegeId);
        }

        $events = $eventQuery->orderBy('e.start_date', 'DESC')->get()->getResultArray();

        $stats = [
            'total_events'    => count($events),
            'upcoming_events' => count(array_filter($events, fn ($e) => in_array($e['status'], ['upcoming', 'registration_open'], true))),
            'ongoing_events'  => count(array_filter($events, fn ($e) => in_array($e['status'], ['ongoing', 'evaluation'], true))),
            'participants'    => array_sum(array_column($events, 'participant_count')),
            'total_expenses'  => array_sum(array_column($events, 'total_expense')),
        ];

        $eventIds = array_column($events, 'id');
        $evalStats = ['total' => 0, 'completed' => 0];
        if ($eventIds !== []) {
            $evalStats['total']     = $this->db->table('judge_assignments')->whereIn('event_id', $eventIds)->countAllResults();
            $evalStats['completed'] = $this->db->table('judge_assignments')->whereIn('event_id', $eventIds)->where('assignment_status', 'submitted')->countAllResults();
        }

        $recentActivities = $this->db->table('audit_logs a')
            ->select('a.*, u.name AS actor_name')
            ->join('users u', 'u.id = a.user_id', 'left')
            ->orderBy('a.created_at', 'DESC')
            ->limit(8)
            ->get()
            ->getResultArray();

        return $this->render('president/dashboard', [
            'pageTitle'        => 'College President Dashboard',
            'pageSubtitle'     => 'Executive overview of college events, evaluations, participation, and budgets',
            'stats'            => $stats,
            'evalStats'        => $evalStats,
            'events'           => $events,
            'recentActivities' => $recentActivities,
        ]);
    }
}

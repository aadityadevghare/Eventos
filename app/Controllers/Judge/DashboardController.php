<?php

namespace App\Controllers\Judge;

use App\Controllers\BaseController;

class DashboardController extends BaseController
{
    public function index(): string
    {
        $judgeId = $this->currentUserId();

        // STRICT ANONYMITY: Never select participant name, team name, or college name!
        $assignments = $this->db->table('judge_assignments ja')
            ->select('ja.id, ja.event_id, ja.round_id, ja.submission_id, ja.assignment_status, ja.assigned_at, ja.completed_at, e.title AS event_title, r.round_number, r.round_name, r.end_date AS round_deadline, r.max_marks, ps.anonymous_eval_code, ps.project_title')
            ->join('events e', 'e.id = ja.event_id')
            ->join('event_rounds r', 'r.id = ja.round_id')
            ->join('project_submissions ps', 'ps.id = ja.submission_id')
            ->where('ja.judge_user_id', $judgeId)
            ->orderBy('ja.assignment_status', 'ASC')
            ->orderBy('r.round_number', 'ASC')
            ->get()
            ->getResultArray();

        $eventIds  = array_unique(array_column($assignments, 'event_id'));
        $pending   = count(array_filter($assignments, fn ($a) => in_array($a['assignment_status'], ['assigned', 'in_progress', 'reopened'], true)));
        $completed = count(array_filter($assignments, fn ($a) => $a['assignment_status'] === 'submitted'));

        $notifications = $this->notifier->recent($judgeId, 5);

        return $this->render('judge/dashboard', [
            'pageTitle'     => 'Judge Evaluation Dashboard',
            'pageSubtitle'  => 'Anonymous project evaluation — participant and team identities are strictly shielded',
            'assignments'   => $assignments,
            'eventCount'    => count($eventIds),
            'pendingCount'  => $pending,
            'completedCount'=> $completed,
            'notifications' => $notifications,
        ]);
    }
}

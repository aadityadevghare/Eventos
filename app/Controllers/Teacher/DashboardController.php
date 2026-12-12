<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;

class DashboardController extends BaseController
{
    public function index(): string
    {
        $collegeId = $this->currentCollegeId();
        $evBuilder = $this->db->table('events e')
            ->select('e.*, (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id AND r.approval_status = "approved") AS participant_count, (SELECT COUNT(*) FROM teams t WHERE t.event_id = e.id) AS team_count, (SELECT COUNT(*) FROM project_submissions ps WHERE ps.event_id = e.id) AS submission_count')
            ->where('e.deleted_at IS NULL', null, false);

        if ($collegeId && ! has_role('super_admin')) {
            $evBuilder->where('e.college_id', $collegeId);
        }

        $events   = $evBuilder->orderBy('e.created_at', 'DESC')->get()->getResultArray();
        $eventIds = array_column($events, 'id');

        $stats = [
            'events'         => count($events),
            'participants'   => array_sum(array_column($events, 'participant_count')),
            'teams'          => array_sum(array_column($events, 'team_count')),
            'submissions'    => array_sum(array_column($events, 'submission_count')),
            'dup_alerts'     => 0,
            'eval_total'     => 0,
            'eval_done'      => 0,
            'lab_allocated'  => 0,
            'certificates'   => 0,
            'pending_kyc'    => 0,
        ];

        $upcomingDeadlines = [];
        $dupWarnings       = [];

        if ($eventIds !== []) {
            $stats['dup_alerts']    = $this->db->table('duplicate_detection_logs')->whereIn('event_id', $eventIds)->where('review_status', 'pending')->countAllResults();
            $stats['eval_total']    = $this->db->table('judge_assignments')->whereIn('event_id', $eventIds)->countAllResults();
            $stats['eval_done']     = $this->db->table('judge_assignments')->whereIn('event_id', $eventIds)->where('assignment_status', 'submitted')->countAllResults();
            $stats['lab_allocated'] = $this->db->table('laboratory_allocations')->whereIn('event_id', $eventIds)->countAllResults();
            $stats['certificates']  = $this->db->table('certificates')->whereIn('event_id', $eventIds)->where('status', 'valid')->countAllResults();
            $stats['pending_kyc']   = $this->db->table('registrations')->whereIn('event_id', $eventIds)->where('kyc_status', 'pending')->countAllResults();

            $upcomingDeadlines = $this->db->table('event_rounds r')
                ->select('r.*, e.title AS event_title')
                ->join('events e', 'e.id = r.event_id')
                ->whereIn('r.event_id', $eventIds)
                ->where('r.submission_deadline >=', date('Y-m-d H:i:s'))
                ->orderBy('r.submission_deadline', 'ASC')
                ->limit(5)
                ->get()
                ->getResultArray();

            $dupWarnings = $this->db->table('duplicate_detection_logs d')
                ->select('d.*, e.title AS event_title, ps1.project_title AS sub_title, ps2.project_title AS matched_title')
                ->join('events e', 'e.id = d.event_id')
                ->join('project_submissions ps1', 'ps1.id = d.submission_id')
                ->join('project_submissions ps2', 'ps2.id = d.matched_submission_id')
                ->whereIn('d.event_id', $eventIds)
                ->where('d.review_status', 'pending')
                ->orderBy('d.detected_at', 'DESC')
                ->limit(5)
                ->get()
                ->getResultArray();
        }

        return $this->render('teacher/dashboard', [
            'pageTitle'         => 'Teacher / Coordinator Dashboard',
            'pageSubtitle'      => 'Manage events, rounds, KYC, submissions, blind evaluations, labs, and results',
            'stats'             => $stats,
            'events'            => $events,
            'upcomingDeadlines' => $upcomingDeadlines,
            'dupWarnings'       => $dupWarnings,
        ]);
    }
}

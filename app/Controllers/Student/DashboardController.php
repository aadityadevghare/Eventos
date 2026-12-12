<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;

class DashboardController extends BaseController
{
    public function index(): string
    {
        $userId = $this->currentUserId();

        $registrations = $this->db->table('registrations r')
            ->select('r.*, e.title AS event_title, e.start_date, e.end_date, e.venue, e.status AS event_status, e.marks_revealed, t.team_name, t.team_code, t.group_login_code')
            ->join('events e', 'e.id = r.event_id')
            ->join('teams t', 't.id = r.team_id', 'left')
            ->where('r.user_id', $userId)
            ->orderBy('e.start_date', 'ASC')
            ->get()
            ->getResultArray();

        $teamIds = array_values(array_filter(array_column($registrations, 'team_id')));

        $subQuery = $this->db->table('project_submissions ps')
            ->select('ps.*, e.title AS event_title, r.round_name, r.submission_deadline')
            ->join('events e', 'e.id = ps.event_id')
            ->join('event_rounds r', 'r.id = ps.round_id');
        if ($teamIds !== []) {
            $subQuery->groupStart()->where('ps.user_id', $userId)->orWhereIn('ps.team_id', $teamIds)->groupEnd();
        } else {
            $subQuery->where('ps.user_id', $userId);
        }
        $submissions = $subQuery->orderBy('ps.updated_at', 'DESC')->get()->getResultArray();

        $passes = $this->db->table('event_passes ep')
            ->select('ep.*, e.title AS event_title')
            ->join('events e', 'e.id = ep.event_id')
            ->where('ep.user_id', $userId)
            ->get()
            ->getResultArray();

        $certificates = $this->db->table('certificates c')
            ->where('c.user_id', $userId)
            ->orderBy('c.issued_at', 'DESC')
            ->get()
            ->getResultArray();

        $labAllocations = $this->db->table('laboratory_allocations la')
            ->select('la.*, l.name AS lab_name, l.room_code, l.building, ls.seat_label, ls.system_code, e.title AS event_title')
            ->join('laboratories l', 'l.id = la.laboratory_id')
            ->join('laboratory_seats ls', 'ls.id = la.seat_id')
            ->join('events e', 'e.id = la.event_id')
            ->groupStart()
                ->where('la.user_id', $userId);
        if ($teamIds !== []) {
            $labAllocations->orWhereIn('la.team_id', $teamIds);
        }
        $labAllocations = $labAllocations->groupEnd()->get()->getResultArray();

        $eventIds  = array_column($registrations, 'event_id');
        $deadlines = [];
        if ($eventIds !== []) {
            $deadlines = $this->db->table('event_rounds r')
                ->select('r.*, e.title AS event_title')
                ->join('events e', 'e.id = r.event_id')
                ->whereIn('r.event_id', $eventIds)
                ->where('r.submission_deadline >=', date('Y-m-d H:i:s'))
                ->orderBy('r.submission_deadline', 'ASC')
                ->limit(5)
                ->get()
                ->getResultArray();
        }

        return $this->render('student/dashboard', [
            'pageTitle'      => 'Student / Participant Dashboard',
            'pageSubtitle'   => 'Track registered events, teams, submissions, lab seating, passes, marks, and certificates',
            'registrations'  => $registrations,
            'submissions'    => $submissions,
            'passes'         => $passes,
            'certificates'   => $certificates,
            'labAllocations' => $labAllocations,
            'deadlines'      => $deadlines,
        ]);
    }
}

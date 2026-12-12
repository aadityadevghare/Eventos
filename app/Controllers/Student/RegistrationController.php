<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;
use App\Services\EventPassService;

class RegistrationController extends BaseController
{
    public function index(): string
    {
        $userId = $this->currentUserId();
        $events = $this->db->table('events e')
            ->select('e.*, c.name AS college_name, ec.name AS category_name, (SELECT COUNT(*) FROM registrations r WHERE r.event_id = e.id AND r.approval_status != "cancelled") AS registered_count')
            ->join('colleges c', 'c.id = e.college_id', 'left')
            ->join('event_categories ec', 'ec.id = e.category_id', 'left')
            ->where('e.deleted_at IS NULL', null, false)
            ->where('e.is_active', 1)
            ->whereIn('e.status', ['upcoming', 'registration_open', 'ongoing', 'evaluation', 'results_published'])
            ->orderBy('e.start_date', 'ASC')
            ->get()
            ->getResultArray();

        $myRegs = [];
        foreach ($this->db->table('registrations')->where('user_id', $userId)->get()->getResultArray() as $r) {
            $myRegs[(int) $r['event_id']] = $r;
        }

        $rulesMap  = [];
        $roundsMap = [];
        foreach ($events as $ev) {
            $rulesMap[(int) $ev['id']]  = $this->db->table('event_rules')->where('event_id', $ev['id'])->orderBy('sort_order', 'ASC')->get()->getResultArray();
            $roundsMap[(int) $ev['id']] = $this->db->table('event_rounds')->where('event_id', $ev['id'])->orderBy('round_number', 'ASC')->get()->getResultArray();
        }

        return $this->render('student/events', [
            'pageTitle'    => 'Browse Events & Register',
            'pageSubtitle' => 'Explore active hackathons, inspect rules & schedules, and register individually or as a team',
            'events'       => $events,
            'myRegs'       => $myRegs,
            'rulesMap'     => $rulesMap,
            'roundsMap'    => $roundsMap,
        ]);
    }

    public function register(int $eventId)
    {
        $userId = $this->currentUserId();
        $event  = $this->db->table('events')->where('id', $eventId)->where('deleted_at IS NULL', null, false)->get()->getRowArray();
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }

        if (! in_array($event['status'], ['registration_open', 'upcoming'], true)) {
            return redirect()->back()->with('error', 'Registration is currently closed for this event.');
        }

        // Prevent duplicate registration for same event
        $dup = $this->db->table('registrations')->where(['event_id' => $eventId, 'user_id' => $userId])->where('approval_status !=', 'cancelled')->get()->getRowArray();
        if ($dup) {
            return redirect()->back()->with('error', 'You are already registered for this event (Code: ' . $dup['registration_code'] . ').');
        }

        $currentCount = $this->db->table('registrations')->where('event_id', $eventId)->where('approval_status !=', 'cancelled')->countAllResults();
        if ($currentCount >= (int) $event['max_participants']) {
            return redirect()->back()->with('error', 'Event capacity is full.');
        }

        $settings = $this->db->table('event_settings')->where('event_id', $eventId)->get()->getRowArray();
        $regType  = ($event['is_team_event'] && $this->request->getPost('registration_type') === 'team') ? 'team' : 'individual';
        $teamMode = (string) $this->request->getPost('team_mode');
        $now      = date('Y-m-d H:i:s');

        $this->db->transStart();
        $teamId = null;

        if ($regType === 'team') {
            if ($teamMode === 'join') {
                $teamCode = strtoupper(trim((string) $this->request->getPost('join_team_code')));
                $team     = $this->db->table('teams')->where(['event_id' => $eventId, 'team_code' => $teamCode])->get()->getRowArray();
                if (! $team) {
                    $this->db->transRollback();
                    return redirect()->back()->with('error', 'Invalid team code for this event.');
                }
                $memberCount = $this->db->table('team_members')->where('team_id', $team['id'])->countAllResults();
                if ($memberCount >= (int) $event['max_team_size']) {
                    $this->db->transRollback();
                    return redirect()->back()->with('error', 'This team has already reached maximum team size (' . $event['max_team_size'] . ').');
                }
                $teamId = (int) $team['id'];
                $this->db->table('team_members')->insert([
                    'team_id'      => $teamId,
                    'user_id'      => $userId,
                    'role_in_team' => 'member',
                    'joined_at'    => $now,
                ]);
            } else {
                $teamName = trim((string) $this->request->getPost('team_name'));
                if ($teamName === '') {
                    $this->db->transRollback();
                    return redirect()->back()->with('error', 'Please enter a team name.');
                }
                $teamCode  = 'TEAM-E' . $eventId . '-' . strtoupper(bin2hex(random_bytes(2)));
                $groupCode = (! empty($settings['generate_group_credentials'])) ? ('GRP-E' . $eventId . '-' . random_int(100, 999)) : null;

                $this->db->table('teams')->insert([
                    'event_id'         => $eventId,
                    'team_code'        => $teamCode,
                    'team_name'        => $teamName,
                    'leader_user_id'   => $userId,
                    'group_login_code' => $groupCode,
                    'status'           => 'forming',
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ]);
                $teamId = (int) $this->db->insertID();
                $this->db->table('team_members')->insert([
                    'team_id'      => $teamId,
                    'user_id'      => $userId,
                    'role_in_team' => 'leader',
                    'joined_at'    => $now,
                ]);
            }
        }

        $autoApprove    = ! empty($settings['auto_approve_registration']) && empty($settings['require_kyc']);
        $regCode        = 'REG-E' . $eventId . '-' . strtoupper(bin2hex(random_bytes(3)));
        $eventLoginUser = ! empty($settings['generate_group_credentials']) ? ('EVT' . $eventId . '-U' . $userId) : null;

        $this->db->table('registrations')->insert([
            'registration_code'    => $regCode,
            'event_id'             => $eventId,
            'user_id'              => $userId,
            'team_id'              => $teamId,
            'college_id'           => $this->currentCollegeId(),
            'registration_type'    => $regType,
            'kyc_status'           => empty($settings['require_kyc']) ? 'verified' : 'pending',
            'approval_status'      => $autoApprove ? 'approved' : 'pending',
            'approved_at'          => $autoApprove ? $now : null,
            'event_login_username' => $eventLoginUser,
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);
        $regId = (int) $this->db->insertID();

        $this->db->transComplete();

        if (! $this->db->transStatus()) {
            return redirect()->back()->with('error', 'Registration failed due to a database error.');
        }

        if ($autoApprove && ! empty($settings['auto_generate_pass'])) {
            (new EventPassService($this->db))->generateForRegistration($regId);
        }

        $this->audit->log('registration.create', 'registrations', "Registered for event {$eventId} ({$regCode})", 'registrations', $regId);
        $this->notifier->send(
            $userId,
            'Registration Recorded: ' . $event['title'],
            'Your registration code is ' . $regCode . '. Please upload your College ID KYC in Teams & KYC to complete verification.',
            'success',
            $eventId,
            '/student/teams'
        );

        return redirect()->to(base_url('student/teams'))->with('success', 'Registered successfully! Registration Code: ' . $regCode . '. Complete KYC below.');
    }
}

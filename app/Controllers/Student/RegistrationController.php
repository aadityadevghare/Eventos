<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;
use App\Models\EventModel;
use App\Models\EventRoundModel;
use App\Models\EventRuleModel;
use App\Models\EventSettingModel;
use App\Models\RegistrationModel;
use App\Models\TeamModel;
use App\Services\EventPassService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class RegistrationController extends BaseController
{
    protected EventModel $eventModel;
    protected EventRuleModel $ruleModel;
    protected EventRoundModel $roundModel;
    protected EventSettingModel $eventSettingModel;
    protected RegistrationModel $registrationModel;
    protected TeamModel $teamModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->eventModel        = new EventModel($this->db);
        $this->ruleModel         = new EventRuleModel($this->db);
        $this->roundModel        = new EventRoundModel($this->db);
        $this->eventSettingModel = new EventSettingModel($this->db);
        $this->registrationModel = new RegistrationModel($this->db);
        $this->teamModel         = new TeamModel($this->db);
    }

    public function index(): string
    {
        $userId    = $this->currentUserId();
        $events    = $this->eventModel->getStudentBrowseEvents();
        $myRegs    = $this->registrationModel->getStudentRegMapByEvent($userId);
        $rulesMap  = [];
        $roundsMap = [];

        foreach ($events as $ev) {
            $eid             = (int) $ev['id'];
            $rulesMap[$eid]  = $this->ruleModel->getByEvent($eid);
            $roundsMap[$eid] = $this->roundModel->getByEvent($eid);
        }

        return $this->appTemplate('student/events', [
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
        $event  = $this->eventModel->findActive($eventId);
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }

        if (($event['approval_status'] ?? 'approved') !== 'approved') {
            return redirect()->back()->with('error', 'This event is pending Super Admin approval and is not yet open for registration.');
        }

        if (! in_array($event['status'], ['registration_open', 'upcoming'], true)) {
            return redirect()->back()->with('error', 'Registration is currently closed for this event.');
        }

        if (! empty($event['registration_deadline']) && time() > strtotime((string) $event['registration_deadline'])) {
            return redirect()->back()->with('error', 'Registration deadline (' . format_ist($event['registration_deadline'], 'd M Y, h:i A') . ') has passed.');
        }

        if (! empty($event['registration_start']) && $event['status'] === 'upcoming' && time() < strtotime((string) $event['registration_start'])) {
            return redirect()->back()->with('error', 'Registration opens on ' . format_ist($event['registration_start'], 'd M Y, h:i A') . '.');
        }

        $dup = $this->registrationModel->findStudentActiveRegistration($eventId, $userId);
        if ($dup) {
            return redirect()->back()->with('error', 'You are already registered for this event (Code: ' . $dup['registration_code'] . ').');
        }

        if ($this->registrationModel->countActiveByEvent($eventId) >= (int) $event['max_participants']) {
            return redirect()->back()->with('error', 'Event capacity is full.');
        }

        $settings = $this->eventSettingModel->getByEvent($eventId);
        $regType  = ($event['is_team_event'] && $this->request->getPost('registration_type') === 'team') ? 'team' : 'individual';
        $teamMode = (string) $this->request->getPost('team_mode');
        $now      = date('Y-m-d H:i:s');

        $this->db->transStart();
        $teamId = null;

        if ($regType === 'team') {
            if ($teamMode === 'join') {
                $teamCode = strtoupper(trim((string) $this->request->getPost('join_team_code')));
                $team     = $this->teamModel->findByEventAndCode($eventId, $teamCode);
                if (! $team) {
                    $this->db->transRollback();
                    return redirect()->back()->with('error', 'Invalid team code for this event.');
                }
                $memberCount = $this->teamModel->countMembers((int) $team['id']);
                if ($memberCount >= (int) $event['max_team_size']) {
                    $this->db->transRollback();
                    return redirect()->back()->with('error', 'This team has already reached maximum team size (' . $event['max_team_size'] . ').');
                }
                $teamId = (int) $team['id'];
                $this->teamModel->addMemberRecord($teamId, $userId, 'member', $now);
            } else {
                $teamName = trim((string) $this->request->getPost('team_name'));
                if ($teamName === '') {
                    $this->db->transRollback();
                    return redirect()->back()->with('error', 'Please enter a team name.');
                }
                $teamCode  = 'TEAM-E' . $eventId . '-' . strtoupper(bin2hex(random_bytes(2)));
                $groupCode = (! empty($settings['generate_group_credentials'])) ? ('GRP-E' . $eventId . '-' . random_int(100, 999)) : null;

                $teamId = (int) $this->teamModel->insert([
                    'event_id'         => $eventId,
                    'team_code'        => $teamCode,
                    'team_name'        => $teamName,
                    'leader_user_id'   => $userId,
                    'group_login_code' => $groupCode,
                    'status'           => 'forming',
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ], true);
                $this->teamModel->addMemberRecord($teamId, $userId, 'leader', $now);
            }
        }

        $autoApprove    = ! empty($settings['auto_approve_registration']) && empty($settings['require_kyc']);
        $regCode        = 'REG-E' . $eventId . '-' . strtoupper(bin2hex(random_bytes(3)));
        $eventLoginUser = ! empty($settings['generate_group_credentials']) ? ('EVT' . $eventId . '-U' . $userId) : null;

        $regId = (int) $this->registrationModel->insert([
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
        ], true);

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

<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;
use App\Models\KycDocumentModel;
use App\Models\RegistrationModel;
use App\Models\TeamModel;
use App\Models\UserModel;
use App\Services\FileUploadService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class TeamController extends BaseController
{
    protected RegistrationModel $registrationModel;
    protected TeamModel $teamModel;
    protected UserModel $userModel;
    protected KycDocumentModel $kycDocumentModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->registrationModel = new RegistrationModel($this->db);
        $this->teamModel         = new TeamModel($this->db);
        $this->userModel         = new UserModel($this->db);
        $this->kycDocumentModel  = new KycDocumentModel($this->db);
    }

    public function index(): string
    {
        $registrations  = $this->registrationModel->getStudentTeamsOverview($this->currentUserId());
        $teamMembersMap = [];

        foreach ($registrations as $r) {
            if (! empty($r['team_id'])) {
                $tid = (int) $r['team_id'];
                if (! isset($teamMembersMap[$tid])) {
                    $teamMembersMap[$tid] = $this->teamModel->getMemberRosterForTeam($tid);
                }
            }
        }

        return $this->appTemplate('student/teams', [
            'pageTitle'      => 'Teams & KYC Verification',
            'pageSubtitle'   => 'Manage team members, view group login codes, and upload College ID KYC',
            'registrations'  => $registrations,
            'teamMembersMap' => $teamMembersMap,
        ]);
    }

    public function addMember(int $teamId)
    {
        $userId = $this->currentUserId();
        $team   = $this->teamModel->getTeamWithMaxSize($teamId);

        if (! $team || (int) $team['leader_user_id'] !== $userId) {
            return redirect()->back()->with('error', 'Only the team leader can add members.');
        }

        if ($this->teamModel->countMembers($teamId) >= (int) $team['max_team_size']) {
            return redirect()->back()->with('error', 'Team has reached maximum allowed size (' . $team['max_team_size'] . ').');
        }

        $email  = strtolower(trim((string) $this->request->getPost('member_email')));
        $member = $this->userModel->findActiveStudentByEmail($email);

        if (! $member || $member['role_name'] !== 'student') {
            return redirect()->back()->with('error', 'No active student account found with email ' . $email);
        }

        if ($this->registrationModel->findStudentActiveRegistration((int) $team['event_id'], (int) $member['id'])) {
            return redirect()->back()->with('error', 'That student is already registered in this event.');
        }

        $this->teamModel->addMemberWithRegistration($teamId, $team, $member, date('Y-m-d H:i:s'));
        $this->notifier->send((int) $member['id'], 'Added to Team ' . $team['team_name'], 'You were added to team ' . $team['team_name'] . '. Please submit your College ID KYC.', 'info', (int) $team['event_id'], '/student/teams');

        return redirect()->to(base_url('student/teams'))->with('success', $member['name'] . ' added to team.');
    }

    public function removeMember(int $teamId, int $memberUserId)
    {
        $userId = $this->currentUserId();
        $team   = $this->teamModel->find($teamId);
        if (! $team || (int) $team['leader_user_id'] !== $userId) {
            return redirect()->back()->with('error', 'Only the team leader can remove members.');
        }
        if ($memberUserId === $userId) {
            return redirect()->back()->with('error', 'Team leader cannot remove themselves.');
        }

        $this->teamModel->removeMemberAndCancelRegistration($teamId, $memberUserId, date('Y-m-d H:i:s'));

        return redirect()->to(base_url('student/teams'))->with('success', 'Team member removed.');
    }

    public function submitKyc(int $registrationId)
    {
        $userId = $this->currentUserId();
        $reg    = $this->registrationModel->findForUser($registrationId, $userId);
        if (! $reg) {
            return redirect()->back()->with('error', 'Registration record not found.');
        }

        $rules = [
            'full_name_on_id'   => 'required|min_length[2]|max_length[150]',
            'college_id_number' => 'required|min_length[2]|max_length[80]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $file = $this->request->getFile('id_card');
        if (! $file || ! $file->isValid()) {
            return redirect()->back()->with('error', 'Please upload a valid College ID Card image or PDF.');
        }

        $uploadSvc = new FileUploadService($this->db);
        $up        = $uploadSvc->storePrivate($file, 'kyc', ['png', 'jpg', 'jpeg', 'webp', 'pdf'], 5120, $userId);
        if (! $up['ok']) {
            return redirect()->back()->with('error', $up['error']);
        }

        $now      = date('Y-m-d H:i:s');
        $existing = $this->kycDocumentModel->findByRegistration($registrationId);
        if ($existing && ! empty($existing['file_path']) && $existing['file_path'] !== $up['relative_path']) {
            $uploadSvc->deletePrivate((string) $existing['file_path']);
        }
        $payload  = [
            'registration_id'     => $registrationId,
            'user_id'             => $userId,
            'full_name_on_id'     => trim((string) $this->request->getPost('full_name_on_id')),
            'college_id_number'   => trim((string) $this->request->getPost('college_id_number')),
            'document_type'       => (string) ($this->request->getPost('document_type') ?: 'college_id'),
            'file_path'           => $up['relative_path'],
            'original_filename'   => $up['original_name'],
            'file_hash'           => $up['sha256_hash'],
            'verification_status' => 'pending',
            'updated_at'          => $now,
        ];

        $this->kycDocumentModel->submitKycDocument($registrationId, $existing, $payload, $now);
        $this->audit->log('kyc.submit', 'registrations', 'Submitted KYC document for registration #' . $registrationId, 'registrations', $registrationId);

        $oversightIds = $this->userModel->getEventOversightRecipients((int) $reg['event_id']);
        $this->notifier->sendBulk(
            $oversightIds,
            'New KYC Submitted for Review',
            'Registration ' . $reg['registration_code'] . ' uploaded a College ID card and is ready for approval.',
            'registration',
            (int) $reg['event_id'],
            '/teacher/workflow?event_id=' . (int) $reg['event_id']
        );

        return redirect()->to(base_url('student/teams'))->with('success', 'KYC document uploaded and queued for verification.');
    }
}

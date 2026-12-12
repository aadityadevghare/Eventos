<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;
use App\Services\FileUploadService;

class TeamController extends BaseController
{
    public function index(): string
    {
        $userId = $this->currentUserId();

        $registrations = $this->db->table('registrations r')
            ->select('r.*, e.title AS event_title, e.max_team_size, e.is_team_event, t.team_name, t.team_code, t.group_login_code, t.leader_user_id, k.verification_status AS doc_status, k.college_id_number, k.original_filename')
            ->join('events e', 'e.id = r.event_id')
            ->join('teams t', 't.id = r.team_id', 'left')
            ->join('kyc_documents k', 'k.registration_id = r.id', 'left')
            ->where('r.user_id', $userId)
            ->orderBy('r.created_at', 'DESC')
            ->get()
            ->getResultArray();

        $teamMembersMap = [];
        foreach ($registrations as $r) {
            if (! empty($r['team_id'])) {
                $tid = (int) $r['team_id'];
                if (! isset($teamMembersMap[$tid])) {
                    $teamMembersMap[$tid] = $this->db->table('team_members tm')
                        ->select('tm.*, u.name, u.email, c.name AS college_name')
                        ->join('users u', 'u.id = tm.user_id')
                        ->join('colleges c', 'c.id = u.college_id', 'left')
                        ->where('tm.team_id', $tid)
                        ->get()
                        ->getResultArray();
                }
            }
        }

        return $this->render('student/teams', [
            'pageTitle'      => 'Teams & KYC Verification',
            'pageSubtitle'   => 'Manage team members, view group login codes, and upload College ID KYC',
            'registrations'  => $registrations,
            'teamMembersMap' => $teamMembersMap,
        ]);
    }

    public function addMember(int $teamId)
    {
        $userId = $this->currentUserId();
        $team   = $this->db->table('teams t')
            ->select('t.*, e.max_team_size')
            ->join('events e', 'e.id = t.event_id')
            ->where('t.id', $teamId)
            ->get()
            ->getRowArray();

        if (! $team || (int) $team['leader_user_id'] !== $userId) {
            return redirect()->back()->with('error', 'Only the team leader can add members.');
        }

        $count = $this->db->table('team_members')->where('team_id', $teamId)->countAllResults();
        if ($count >= (int) $team['max_team_size']) {
            return redirect()->back()->with('error', 'Team has reached maximum allowed size (' . $team['max_team_size'] . ').');
        }

        $email = strtolower(trim((string) $this->request->getPost('member_email')));
        $member = $this->db->table('users u')
            ->select('u.*, r.name AS role_name')
            ->join('roles r', 'r.id = u.role_id')
            ->where('u.email', $email)
            ->where('u.is_active', 1)
            ->where('u.deleted_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        if (! $member || $member['role_name'] !== 'student') {
            return redirect()->back()->with('error', 'No active student account found with email ' . $email);
        }

        $alreadyReg = $this->db->table('registrations')
            ->where(['event_id' => $team['event_id'], 'user_id' => $member['id']])
            ->where('approval_status !=', 'cancelled')
            ->countAllResults();

        if ($alreadyReg > 0) {
            return redirect()->back()->with('error', 'That student is already registered in this event.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transStart();
        $this->db->table('team_members')->insert([
            'team_id'      => $teamId,
            'user_id'      => (int) $member['id'],
            'role_in_team' => 'member',
            'joined_at'    => $now,
        ]);
        $this->db->table('registrations')->insert([
            'registration_code'    => 'REG-E' . $team['event_id'] . '-' . strtoupper(bin2hex(random_bytes(3))),
            'event_id'             => (int) $team['event_id'],
            'user_id'              => (int) $member['id'],
            'team_id'              => $teamId,
            'college_id'           => $member['college_id'],
            'registration_type'    => 'team',
            'kyc_status'           => 'pending',
            'approval_status'      => 'pending',
            'event_login_username' => 'EVT' . $team['event_id'] . '-U' . $member['id'],
            'created_at'           => $now,
            'updated_at'           => $now,
        ]);
        $this->db->transComplete();

        $this->notifier->send((int) $member['id'], 'Added to Team ' . $team['team_name'], 'You were added to team ' . $team['team_name'] . '. Please submit your College ID KYC.', 'info', (int) $team['event_id'], '/student/teams');

        return redirect()->to(base_url('student/teams'))->with('success', $member['name'] . ' added to team.');
    }

    public function removeMember(int $teamId, int $memberUserId)
    {
        $userId = $this->currentUserId();
        $team   = $this->db->table('teams')->where('id', $teamId)->get()->getRowArray();
        if (! $team || (int) $team['leader_user_id'] !== $userId) {
            return redirect()->back()->with('error', 'Only the team leader can remove members.');
        }
        if ($memberUserId === $userId) {
            return redirect()->back()->with('error', 'Team leader cannot remove themselves.');
        }

        $this->db->table('team_members')->where(['team_id' => $teamId, 'user_id' => $memberUserId])->delete();
        $this->db->table('registrations')->where(['team_id' => $teamId, 'user_id' => $memberUserId])->update([
            'team_id'         => null,
            'approval_status' => 'cancelled',
            'updated_at'      => date('Y-m-d H:i:s'),
        ]);

        return redirect()->to(base_url('student/teams'))->with('success', 'Team member removed.');
    }

    public function submitKyc(int $registrationId)
    {
        $userId = $this->currentUserId();
        $reg    = $this->db->table('registrations')->where(['id' => $registrationId, 'user_id' => $userId])->get()->getRowArray();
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

        $up = (new FileUploadService($this->db))->storePrivate($file, 'kyc', ['png', 'jpg', 'jpeg', 'webp', 'pdf'], 5120, $userId);
        if (! $up['ok']) {
            return redirect()->back()->with('error', $up['error']);
        }

        $now = date('Y-m-d H:i:s');
        $existing = $this->db->table('kyc_documents')->where('registration_id', $registrationId)->get()->getRowArray();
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

        if ($existing) {
            $this->db->table('kyc_documents')->where('id', $existing['id'])->update($payload);
        } else {
            $payload['created_at'] = $now;
            $this->db->table('kyc_documents')->insert($payload);
        }

        $this->db->table('registrations')->where('id', $registrationId)->update(['kyc_status' => 'pending', 'updated_at' => $now]);
        $this->audit->log('kyc.submit', 'registrations', 'Submitted KYC document for registration #' . $registrationId, 'registrations', $registrationId);

        return redirect()->to(base_url('student/teams'))->with('success', 'KYC document uploaded and queued for verification.');
    }
}

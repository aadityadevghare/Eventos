<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;

class JudgeController extends BaseController
{
    public function createJudge()
    {
        $rules = [
            'name'     => 'required|min_length[2]|max_length[150]',
            'email'    => 'required|valid_email|is_unique[users.email]',
            'password' => 'required|min_length[8]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $judgeRole = $this->db->table('roles')->where('name', 'judge')->get()->getRowArray();
        $now       = date('Y-m-d H:i:s');
        $email     = strtolower(trim((string) $this->request->getPost('email')));
        $username  = 'judge_' . random_int(100, 999);

        $this->db->transStart();
        $this->db->table('users')->insert([
            'college_id'        => $this->currentCollegeId(),
            'role_id'           => (int) $judgeRole['id'],
            'name'              => trim((string) $this->request->getPost('name')),
            'email'             => $email,
            'username'          => $username,
            'password_hash'     => password_hash((string) $this->request->getPost('password'), PASSWORD_BCRYPT),
            'is_active'         => 1,
            'email_verified_at' => $now,
            'created_by'        => $this->currentUserId(),
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);
        $judgeId = (int) $this->db->insertID();

        $this->db->table('user_roles')->insert([
            'user_id'     => $judgeId,
            'role_id'     => (int) $judgeRole['id'],
            'assigned_by' => $this->currentUserId(),
            'created_at'  => $now,
        ]);

        $this->db->table('judge_profiles')->insert([
            'user_id'        => $judgeId,
            'event_id'       => $this->request->getPost('event_id') ? (int) $this->request->getPost('event_id') : null,
            'organization'   => trim((string) $this->request->getPost('organization')),
            'designation'    => trim((string) $this->request->getPost('designation')),
            'expertise_area' => trim((string) $this->request->getPost('expertise_area')),
            'created_by'     => $this->currentUserId(),
            'created_at'     => $now,
            'updated_at'     => $now,
        ]);
        $this->db->transComplete();

        $this->audit->log('judge.create', 'evaluations', "Generated judge account {$email} ({$username})", 'users', $judgeId);
        return redirect()->to(base_url('teacher/rubrics'))->with('success', "Judge account created! Username: {$username}");
    }

    public function assign()
    {
        $judgeId = (int) $this->request->getPost('judge_user_id');
        $subId   = (int) $this->request->getPost('submission_id');
        $sub     = $this->db->table('project_submissions')->where('id', $subId)->get()->getRowArray();

        if (! $sub || $judgeId <= 0) {
            return redirect()->back()->with('error', 'Select a valid judge and submission.');
        }

        $exists = $this->db->table('judge_assignments')
            ->where(['round_id' => $sub['round_id'], 'judge_user_id' => $judgeId, 'submission_id' => $subId])
            ->countAllResults();

        if ($exists > 0) {
            return redirect()->back()->with('warning', 'Judge is already assigned to this project in this round.');
        }

        $this->db->table('judge_assignments')->insert([
            'event_id'          => $sub['event_id'],
            'round_id'          => $sub['round_id'],
            'judge_user_id'     => $judgeId,
            'submission_id'     => $subId,
            'assigned_by'       => $this->currentUserId(),
            'assignment_status' => 'assigned',
            'assigned_at'       => date('Y-m-d H:i:s'),
        ]);

        $this->notifier->send($judgeId, 'New Anonymous Project Assigned', 'Project ' . $sub['anonymous_eval_code'] . ' has been assigned to you for evaluation.', 'evaluation', (int) $sub['event_id'], '/judge/evaluations');
        $this->audit->log('judge.assign', 'evaluations', "Assigned judge #{$judgeId} to submission #{$subId}");

        return redirect()->to(base_url('teacher/rubrics'))->with('success', 'Judge assigned to anonymous project ' . $sub['anonymous_eval_code'] . '.');
    }

    public function autoAssignRound()
    {
        $roundId = (int) $this->request->getPost('round_id');
        $round   = $this->db->table('event_rounds')->where('id', $roundId)->get()->getRowArray();
        if (! $round) {
            return redirect()->back()->with('error', 'Select a valid round.');
        }

        $judges = $this->db->table('users u')
            ->select('u.id')
            ->join('roles r', 'r.id = u.role_id')
            ->where(['r.name' => 'judge', 'u.is_active' => 1])
            ->where('u.deleted_at IS NULL', null, false)
            ->get()
            ->getResultArray();

        $subs = $this->db->table('project_submissions')->where('round_id', $roundId)->get()->getResultArray();
        if ($judges === [] || $subs === []) {
            return redirect()->back()->with('error', 'Need at least one active judge and one submission in this round.');
        }

        $reqJudges = min(count($judges), max(1, (int) $round['judges_required']));
        $now       = date('Y-m-d H:i:s');
        $added     = 0;
        $jIdx      = 0;

        foreach ($subs as $sub) {
            for ($k = 0; $k < $reqJudges; $k++) {
                $jid = (int) $judges[($jIdx + $k) % count($judges)]['id'];
                $exists = $this->db->table('judge_assignments')->where([
                    'round_id'      => $roundId,
                    'judge_user_id' => $jid,
                    'submission_id' => $sub['id'],
                ])->countAllResults();

                if ($exists === 0) {
                    $this->db->table('judge_assignments')->insert([
                        'event_id'          => $round['event_id'],
                        'round_id'          => $roundId,
                        'judge_user_id'     => $jid,
                        'submission_id'     => $sub['id'],
                        'assigned_by'       => $this->currentUserId(),
                        'assignment_status' => 'assigned',
                        'assigned_at'       => $now,
                    ]);
                    $added++;
                }
            }
            $jIdx++;
        }

        $this->audit->log('judge.auto_assign', 'evaluations', "Auto-assigned {$added} judge-project pairs for round #{$roundId}");
        return redirect()->to(base_url('teacher/rubrics'))->with('success', "Auto-assignment complete: {$added} new evaluation assignments created.");
    }
}

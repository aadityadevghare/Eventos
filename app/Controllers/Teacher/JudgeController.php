<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;
use App\Models\EventRoundModel;
use App\Models\JudgeAssignmentModel;
use App\Models\ProjectSubmissionModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class JudgeController extends BaseController
{
    protected RoleModel $roleModel;
    protected UserModel $userModel;
    protected JudgeAssignmentModel $judgeAssignmentModel;
    protected ProjectSubmissionModel $submissionModel;
    protected EventRoundModel $roundModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->roleModel            = new RoleModel($this->db);
        $this->userModel            = new UserModel($this->db);
        $this->judgeAssignmentModel = new JudgeAssignmentModel($this->db);
        $this->submissionModel      = new ProjectSubmissionModel($this->db);
        $this->roundModel           = new EventRoundModel($this->db);
    }

    public function createJudge()
    {
        $rules = [
            'name'     => 'required|min_length[2]|max_length[150]',
            'email'    => 'required|real_email|is_unique[users.email]',
            'password' => 'required|min_length[8]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $judgeRole = $this->roleModel->findByName('judge');
        $now       = date('Y-m-d H:i:s');
        $email     = strtolower(trim((string) $this->request->getPost('email')));
        do {
            $username = 'judge_' . random_int(1000, 9999);
        } while ($this->userModel->where('username', $username)->countAllResults() > 0);

        $this->db->transStart();
        $judgeId = $this->userModel->createUserWithRole([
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
        ], $this->currentUserId());

        $this->judgeAssignmentModel->createJudgeProfile([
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
        return redirect()->to($this->safeRedirectUrl(base_url('teacher/rubrics')))
            ->with('success', "Judge account created! Username: {$username}");
    }

    public function assign()
    {
        $judgeId = (int) $this->request->getPost('judge_user_id');
        $subId   = (int) $this->request->getPost('submission_id');
        $sub     = $this->submissionModel->find($subId);

        if (! $sub || $judgeId <= 0) {
            return redirect()->back()->with('error', 'Select a valid judge and submission.');
        }

        $fallbackUrl = base_url('teacher/rubrics');
        $redirectTo  = $this->safeRedirectUrl($fallbackUrl);

        $pvStatus      = $sub['president_verification_status'] ?? 'pending';
        $isPresident   = has_role(['college_president', 'super_admin']);
        if (! in_array($pvStatus, ['verified', 'forwarded_to_judge'], true) && ! $isPresident) {
            return redirect()->to($redirectTo)->with('error', "Submission {$sub['anonymous_eval_code']} must be verified and forwarded by the College President before it can be assigned to a judge.");
        }

        if ($this->judgeAssignmentModel->assignmentExists((int) $sub['round_id'], $judgeId, $subId)) {
            return redirect()->to($redirectTo)->with('warning', 'Judge is already assigned to this project in this round.');
        }

        $coiReason = $this->judgeAssignmentModel->checkConflictOfInterest($judgeId, $subId);
        $forceCoi  = (bool) $this->request->getPost('force_coi');
        if ($coiReason !== null && ! $forceCoi) {
            return redirect()->to($redirectTo)->with(
                'error',
                "Conflict of Interest Guard triggered for {$sub['anonymous_eval_code']}: {$coiReason}. Choose another judge or tick 'Override COI Check' if verified impartial."
            );
        }

        $now = date('Y-m-d H:i:s');
        $this->judgeAssignmentModel->insert([
            'event_id'          => $sub['event_id'],
            'round_id'          => $sub['round_id'],
            'judge_user_id'     => $judgeId,
            'submission_id'     => $subId,
            'assigned_by'       => $this->currentUserId(),
            'assignment_status' => 'assigned',
            'assigned_at'       => $now,
        ]);

        if (in_array($pvStatus, ['pending', 'verified'], true)) {
            $updatePv = [
                'president_verification_status' => 'forwarded_to_judge',
                'forwarded_to_judge_by'         => $this->currentUserId(),
                'forwarded_to_judge_at'         => $now,
                'updated_at'                    => $now,
            ];
            if (empty($sub['verified_by'])) {
                $updatePv['verified_by'] = $this->currentUserId();
                $updatePv['verified_at'] = $now;
            }
            $this->submissionModel->update($subId, $updatePv);
        }

        $this->notifier->send(
            $judgeId,
            'New Anonymous Project Assigned',
            'Project ' . $sub['anonymous_eval_code'] . ' has been assigned to you for blind evaluation.',
            'evaluation',
            (int) $sub['event_id'],
            '/judge/evaluations'
        );
        $this->audit->log(
            $coiReason ? 'judge.assign_coi_override' : 'judge.assign',
            'evaluations',
            "Assigned judge #{$judgeId} to submission #{$subId}" . ($coiReason ? " (COI override: {$coiReason})" : '')
        );

        $msg = 'Judge assigned to anonymous project ' . $sub['anonymous_eval_code'] . '.';
        return redirect()->to($redirectTo)->with($coiReason ? 'warning' : 'success', $coiReason ? "{$msg} (Note: {$coiReason} overridden)" : $msg);
    }

    public function unassign(int $assignmentId)
    {
        $redirectTo = $this->safeRedirectUrl(base_url('teacher/rubrics'));
        $assign     = $this->judgeAssignmentModel->findWithLockAndSubmission($assignmentId);

        if (! $assign) {
            return redirect()->to($redirectTo)->with('error', 'Judge assignment record not found.');
        }

        if ($assign['assignment_status'] === 'submitted' || (int) ($assign['is_locked'] ?? 0) === 1) {
            $this->audit->log('judge.unassign_blocked', 'security', "Blocked removal of locked evaluation assignment #{$assignmentId}", 'judge_assignments', $assignmentId);
            return redirect()->to($redirectTo)->with('error', 'Cannot remove a judge assignment after the evaluation has been submitted and locked.');
        }

        $this->db->transStart();
        $this->db->table('evaluation_scores')->where('assignment_id', $assignmentId)->delete();
        $this->db->table('evaluation_feedback')->where('assignment_id', $assignmentId)->delete();
        $this->db->table('evaluation_locks')->where('assignment_id', $assignmentId)->delete();
        $this->judgeAssignmentModel->delete($assignmentId);
        $this->db->transComplete();

        $this->audit->log('judge.unassign', 'evaluations', "Removed judge assignment #{$assignmentId} ({$assign['judge_name']} from {$assign['anonymous_eval_code']})");
        return redirect()->to($redirectTo)->with('success', "Removed pending assignment for {$assign['judge_name']} ({$assign['anonymous_eval_code']}).");
    }

    public function autoAssignRound()
    {
        $roundId    = (int) $this->request->getPost('round_id');
        $redirectTo = $this->safeRedirectUrl(base_url('teacher/rubrics'));
        $round      = $this->roundModel->find($roundId);
        if (! $round) {
            return redirect()->to($redirectTo)->with('error', 'Select a valid round.');
        }

        $judges = $this->userModel->getActiveJudgesIds();
        $subs   = $this->submissionModel->getByRound($roundId, true);
        if ($judges === [] || $subs === []) {
            return redirect()->to($redirectTo)->with('error', 'Need at least one active judge and one College President-verified submission in this round.');
        }

        $reqJudges       = min(count($judges), max(1, (int) $round['judges_required']));
        $now             = date('Y-m-d H:i:s');
        $added           = 0;
        $coiAvoidedCount = 0;
        $jIdx            = 0;
        $judgeNotifCodes = [];

        foreach ($subs as $sub) {
            $nonConflicting = [];
            foreach ($judges as $jRow) {
                $jid = (int) $jRow['id'];
                if ($this->judgeAssignmentModel->checkConflictOfInterest($jid, (int) $sub['id']) === null) {
                    $nonConflicting[] = $jid;
                } else {
                    $coiAvoidedCount++;
                }
            }

            $candidatePool = count($nonConflicting) >= $reqJudges
                ? $nonConflicting
                : array_map(static fn ($j) => (int) $j['id'], $judges);

            for ($k = 0; $k < $reqJudges; $k++) {
                $jid = (int) $candidatePool[($jIdx + $k) % count($candidatePool)];
                if (! $this->judgeAssignmentModel->assignmentExists($roundId, $jid, (int) $sub['id'])) {
                    $this->judgeAssignmentModel->insert([
                        'event_id'          => $round['event_id'],
                        'round_id'          => $roundId,
                        'judge_user_id'     => $jid,
                        'submission_id'     => $sub['id'],
                        'assigned_by'       => $this->currentUserId(),
                        'assignment_status' => 'assigned',
                        'assigned_at'       => $now,
                    ]);
                    $judgeNotifCodes[$jid][] = (string) $sub['anonymous_eval_code'];
                    $added++;
                }
            }
            if (($sub['president_verification_status'] ?? 'pending') === 'verified') {
                $this->submissionModel->update((int) $sub['id'], [
                    'president_verification_status' => 'forwarded_to_judge',
                    'forwarded_to_judge_by'         => $this->currentUserId(),
                    'forwarded_to_judge_at'         => $now,
                    'updated_at'                    => $now,
                ]);
            }
            $jIdx++;
        }

        foreach ($judgeNotifCodes as $jid => $codes) {
            $this->notifier->send(
                (int) $jid,
                'Blind Evaluation Assigned (' . count($codes) . ')',
                'Assigned anonymous project(s): ' . implode(', ', $codes),
                'evaluation',
                (int) $round['event_id'],
                '/judge/evaluations'
            );
        }

        $this->audit->log('judge.auto_assign', 'evaluations', "Auto-assigned {$added} judge-project pairs for round #{$roundId} (COI conflicts avoided: {$coiAvoidedCount})");
        return redirect()->to($redirectTo)->with('success', "Auto-assignment complete: {$added} new evaluation assignments created (Conflict-of-Interest guard avoided {$coiAvoidedCount} same-college pairing(s)).");
    }
}

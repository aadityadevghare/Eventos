<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;
use App\Models\EventModel;
use App\Models\JudgeAssignmentModel;
use App\Models\ProjectSubmissionModel;
use App\Models\UserModel;
use App\Services\SubmissionIntegrityService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class SubmissionController extends BaseController
{
    protected EventModel $eventModel;
    protected ProjectSubmissionModel $submissionModel;
    protected JudgeAssignmentModel $judgeAssignmentModel;
    protected UserModel $userModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->eventModel           = new EventModel($this->db);
        $this->submissionModel      = new ProjectSubmissionModel($this->db);
        $this->judgeAssignmentModel = new JudgeAssignmentModel($this->db);
        $this->userModel            = new UserModel($this->db);
    }

    public function index(): string
    {
        $eventId      = (int) ($this->request->getGet('event_id') ?: 0);
        $isSuperAdmin = has_role('super_admin');
        $collegeId    = $this->currentCollegeId();
        $events       = $this->eventModel->getFilteredEvents($collegeId, $isSuperAdmin);
        $submissions  = $this->submissionModel->getTeacherMonitorList($eventId, $collegeId, $isSuperAdmin);
        $duplicates   = $this->submissionModel->getDuplicateLogs($eventId);
        $flags        = $this->submissionModel->getSubmissionFlags(50);
        $judges       = $this->userModel->getJudgesWithWorkload();

        $filesMap = [];
        foreach ($submissions as $s) {
            $filesMap[(int) $s['id']] = $this->submissionModel->getFilesForSubmission((int) $s['id']);
        }

        $judges                  = $this->userModel->getJudgesWithWorkload();
        $submissionIds           = array_map(static fn ($s) => (int) $s['id'], $submissions);
        $assignmentsBySubmission = $this->judgeAssignmentModel->getAssignmentsBySubmissionIds($submissionIds);
        $coiMap                  = [];
        foreach ($submissions as $s) {
            $sid = (int) $s['id'];
            foreach ($judges as $j) {
                $jid = (int) $j['id'];
                $coi = $this->judgeAssignmentModel->checkConflictOfInterest($jid, $sid);
                if ($coi !== null) {
                    $coiMap[$sid][$jid] = $coi;
                }
            }
        }

        return $this->appTemplate('teacher/submissions', [
            'pageTitle'               => 'Submissions, President Verification & Judge Routing',
            'pageSubtitle'            => 'Watch demo videos, verify submissions as College President, forward to judges, and run integrity checks',
            'events'                  => $events,
            'submissions'             => $submissions,
            'duplicates'              => $duplicates,
            'flags'                   => $flags,
            'filesMap'                => $filesMap,
            'judges'                  => $judges,
            'assignmentsBySubmission' => $assignmentsBySubmission,
            'coiMap'                  => $coiMap,
            'activeEventId'           => $eventId,
        ]);
    }

    public function reopen(int $submissionId)
    {
        $reason = trim((string) $this->request->getPost('reopen_reason'));
        if ($reason === '') {
            return redirect()->back()->with('error', 'A recorded reason is mandatory to reopen a submission.');
        }

        $now = date('Y-m-d H:i:s');
        $this->submissionModel->update($submissionId, [
            'status'        => 'reopened',
            'is_locked'     => 0,
            'reopened_by'   => $this->currentUserId(),
            'reopen_reason' => $reason,
            'reopened_at'   => $now,
            'updated_at'    => $now,
        ]);

        $sub = $this->submissionModel->find($submissionId);
        if ($sub) {
            $this->notifier->send((int) $sub['user_id'], 'Submission Reopened', 'Your submission "' . $sub['project_title'] . '" was reopened. Reason: ' . $reason, 'warning', (int) $sub['event_id'], '/student/submissions');
        }

        $this->audit->log('submission.reopen', 'submissions', "Reopened submission #{$submissionId}: {$reason}", 'project_submissions', $submissionId);
        return redirect()->back()->with('success', 'Submission reopened with audit reason logged.');
    }

    public function lock(int $submissionId)
    {
        $now = date('Y-m-d H:i:s');
        $this->submissionModel->update($submissionId, [
            'status'    => 'locked',
            'is_locked' => 1,
            'locked_at' => $now,
        ]);
        $this->audit->log('submission.lock', 'submissions', "Locked submission #{$submissionId}", 'project_submissions', $submissionId);
        return redirect()->back()->with('success', 'Submission locked.');
    }

    public function reviewDuplicate(int $dupId)
    {
        $status = (string) $this->request->getPost('review_status');
        if (! in_array($status, ['cleared', 'confirmed_duplicate'], true)) {
            return redirect()->back()->with('error', 'Invalid review decision.');
        }
        $notes = trim((string) $this->request->getPost('review_notes'));

        $this->submissionModel->reviewDuplicateLog($dupId, $status, $this->currentUserId(), $notes, date('Y-m-d H:i:s'));

        $this->audit->log('duplicate.review', 'submissions', "Reviewed duplicate log #{$dupId} as {$status}", 'duplicate_detection_logs', $dupId);
        return redirect()->back()->with('success', 'Duplicate review updated.');
    }

    public function rescanDuplicates(int $submissionId)
    {
        $added = (new SubmissionIntegrityService($this->db))->runDuplicateChecks($submissionId);
        return redirect()->back()->with('success', "Duplicate scan finished. New warnings detected: {$added}.");
    }

    public function checkRepo(int $submissionId)
    {
        $manualHash = $this->request->getPost('manual_commit_hash');
        $res = (new SubmissionIntegrityService($this->db))->checkRepositoryPostDeadline(
            $submissionId,
            $manualHash !== null ? (string) $manualHash : null
        );

        $this->audit->log('repo.verify', 'submissions', "Repository verification on submission #{$submissionId}: " . $res['message'], 'project_submissions', $submissionId);
        return redirect()->back()->with($res['ok'] ? ($res['changed'] ? 'warning' : 'success') : 'warning', $res['message']);
    }

    public function verifyByPresident(int $submissionId)
    {
        if (! has_role(['college_president', 'super_admin']) && ! has_permission('submissions.verify_forward')) {
            return redirect()->back()->with('error', 'Only the College President can verify submissions.');
        }

        $sub = $this->submissionModel->find($submissionId);
        if (! $sub) {
            return redirect()->back()->with('error', 'Submission not found.');
        }

        $event = $this->eventModel->findActive((int) $sub['event_id']);
        if (! has_role('super_admin') && $this->currentCollegeId() && $event && (int) $event['college_id'] !== $this->currentCollegeId()) {
            return redirect()->back()->with('error', 'You can only verify submissions for your college events.');
        }

        $now     = date('Y-m-d H:i:s');
        $remarks = trim((string) $this->request->getPost('president_remarks'));

        $this->submissionModel->update($submissionId, [
            'president_verification_status' => 'verified',
            'verified_by'                   => $this->currentUserId(),
            'verified_at'                   => $now,
            'president_remarks'             => $remarks !== '' ? $remarks : ($sub['president_remarks'] ?? null),
            'updated_at'                    => $now,
        ]);

        $this->notifier->send(
            (int) $sub['user_id'],
            'Submission Verified by College President',
            'Your project "' . $sub['project_title'] . '" passed College President verification and is ready to be forwarded to a judge.',
            'success',
            (int) $sub['event_id'],
            '/student/submissions'
        );

        $this->audit->log('submission.president_verify', 'submissions', "College President verified submission #{$submissionId}", 'project_submissions', $submissionId);
        return redirect()->back()->with('success', 'Submission ' . $sub['submission_code'] . ' verified. Now select a judge to forward it for evaluation.');
    }

    public function forwardToJudge(int $submissionId)
    {
        if (! has_role(['college_president', 'super_admin']) && ! has_permission('submissions.verify_forward')) {
            return redirect()->back()->with('error', 'Only the College President can verify and forward submissions to a judge.');
        }

        $sub     = $this->submissionModel->find($submissionId);
        $judgeId = (int) $this->request->getPost('judge_user_id');
        if (! $sub || $judgeId <= 0) {
            return redirect()->back()->with('error', 'Select a valid judge before forwarding.');
        }

        $event = $this->eventModel->findActive((int) $sub['event_id']);
        if (! has_role('super_admin') && $this->currentCollegeId() && $event && (int) $event['college_id'] !== $this->currentCollegeId()) {
            return redirect()->back()->with('error', 'You can only forward submissions for your college events.');
        }

        if ($this->judgeAssignmentModel->assignmentExists((int) $sub['round_id'], $judgeId, $submissionId)) {
            return redirect()->back()->with('warning', 'This judge is already assigned to submission ' . $sub['anonymous_eval_code'] . '.');
        }

        $coiReason = $this->judgeAssignmentModel->checkConflictOfInterest($judgeId, $submissionId);
        $forceCoi  = (bool) $this->request->getPost('force_coi');
        if ($coiReason !== null && ! $forceCoi) {
            return redirect()->back()->with('error', "Conflict of Interest Guard triggered for {$sub['anonymous_eval_code']}: {$coiReason}. Pick another judge or enable COI override.");
        }

        $now     = date('Y-m-d H:i:s');
        $remarks = trim((string) $this->request->getPost('president_remarks'));

        $this->db->transStart();
        $this->submissionModel->update($submissionId, [
            'president_verification_status' => 'forwarded_to_judge',
            'verified_by'                   => $sub['verified_by'] ?: $this->currentUserId(),
            'verified_at'                   => $sub['verified_at'] ?: $now,
            'forwarded_to_judge_by'         => $this->currentUserId(),
            'forwarded_to_judge_at'         => $now,
            'president_remarks'             => $remarks !== '' ? $remarks : ($sub['president_remarks'] ?? null),
            'updated_at'                    => $now,
        ]);

        $this->judgeAssignmentModel->insert([
            'event_id'          => (int) $sub['event_id'],
            'round_id'          => (int) $sub['round_id'],
            'judge_user_id'     => $judgeId,
            'submission_id'     => $submissionId,
            'assigned_by'       => $this->currentUserId(),
            'assignment_status' => 'assigned',
            'assigned_at'       => $now,
        ]);
        $this->db->transComplete();

        $this->notifier->send(
            $judgeId,
            'Verified Project Forwarded to You',
            'College President verified and forwarded anonymous project ' . $sub['anonymous_eval_code'] . ' for your blind evaluation.',
            'evaluation',
            (int) $sub['event_id'],
            '/judge/evaluations'
        );
        $this->notifier->send(
            (int) $sub['user_id'],
            'Submission Forwarded to Judge',
            'Your project "' . $sub['project_title'] . '" was verified by the College President and forwarded to the judging panel.',
            'info',
            (int) $sub['event_id'],
            '/student/submissions'
        );

        $this->audit->log(
            'submission.forward_judge',
            'submissions',
            "College President verified & forwarded submission #{$submissionId} ({$sub['anonymous_eval_code']}) to judge #{$judgeId}",
            'project_submissions',
            $submissionId
        );

        return redirect()->back()->with(
            $coiReason ? 'warning' : 'success',
            "Submission {$sub['submission_code']} ({$sub['anonymous_eval_code']}) verified and forwarded to judge." . ($coiReason ? " (COI overridden: {$coiReason})" : '')
        );
    }

    public function rejectByPresident(int $submissionId)
    {
        if (! has_role(['college_president', 'super_admin']) && ! has_permission('submissions.verify_forward')) {
            return redirect()->back()->with('error', 'Only the College President can reject submissions.');
        }

        $sub = $this->submissionModel->find($submissionId);
        if (! $sub) {
            return redirect()->back()->with('error', 'Submission not found.');
        }

        $remarks = trim((string) $this->request->getPost('president_remarks')) ?: 'Returned by College President for revision before judge forwarding.';
        $now     = date('Y-m-d H:i:s');

        $this->submissionModel->update($submissionId, [
            'president_verification_status' => 'rejected',
            'verified_by'                   => $this->currentUserId(),
            'verified_at'                   => $now,
            'president_remarks'             => $remarks,
            'status'                        => 'reopened',
            'is_locked'                     => 0,
            'reopened_by'                   => $this->currentUserId(),
            'reopen_reason'                 => $remarks,
            'reopened_at'                   => $now,
            'updated_at'                    => $now,
        ]);

        $this->notifier->send(
            (int) $sub['user_id'],
            'Submission Returned by College President',
            'Your submission "' . $sub['project_title'] . '" needs revision before going to a judge. Remarks: ' . $remarks,
            'warning',
            (int) $sub['event_id'],
            '/student/submissions'
        );

        $this->audit->log('submission.president_reject', 'submissions', "College President returned submission #{$submissionId}: {$remarks}", 'project_submissions', $submissionId);
        return redirect()->back()->with('warning', 'Submission returned to participant with feedback.');
    }

    public function streamVideo(int $fileId)
    {
        $file = $this->submissionModel->findFileById($fileId);
        if (! $file || ($file['file_type'] ?? '') !== 'demo_video') {
            return $this->response->setStatusCode(404)->setBody('Demo video not found.');
        }

        return $this->streamPrivateMedia($file);
    }

    public function downloadFile(int $fileId)
    {
        $file = $this->submissionModel->findFileById($fileId);
        if (! $file) {
            return $this->response->setStatusCode(404)->setBody('File not found.');
        }
        $fullPath = WRITEPATH . 'uploads/' . ltrim($file['file_path'], '/');
        if (! is_file($fullPath)) {
            return $this->response->setStatusCode(404)->setBody('File missing from disk.');
        }

        return $this->response->download($fullPath, null)->setFileName($file['original_filename']);
    }
}

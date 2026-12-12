<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;
use App\Services\SubmissionIntegrityService;

class SubmissionController extends BaseController
{
    public function index(): string
    {
        $eventId = (int) ($this->request->getGet('event_id') ?: 0);
        $events  = $this->db->table('events')->where('deleted_at IS NULL', null, false)->orderBy('created_at', 'DESC')->get()->getResultArray();

        $b = $this->db->table('project_submissions ps')
            ->select('ps.*, e.title AS event_title, r.round_name, r.round_number, r.submission_deadline, u.name AS submitter_name, t.team_name, c.name AS college_name')
            ->join('events e', 'e.id = ps.event_id')
            ->join('event_rounds r', 'r.id = ps.round_id')
            ->join('users u', 'u.id = ps.user_id')
            ->join('teams t', 't.id = ps.team_id', 'left')
            ->join('colleges c', 'c.id = u.college_id', 'left');

        if ($eventId > 0) {
            $b->where('ps.event_id', $eventId);
        }

        $submissions = $b->orderBy('ps.submitted_at', 'DESC')->get()->getResultArray();

        $dupQuery = $this->db->table('duplicate_detection_logs d')
            ->select('d.*, ps1.project_title AS sub_title, ps1.submission_code AS sub_code, ps2.project_title AS matched_title, ps2.submission_code AS matched_code')
            ->join('project_submissions ps1', 'ps1.id = d.submission_id')
            ->join('project_submissions ps2', 'ps2.id = d.matched_submission_id');
        if ($eventId > 0) {
            $dupQuery->where('d.event_id', $eventId);
        }
        $duplicates = $dupQuery->orderBy('d.detected_at', 'DESC')->get()->getResultArray();

        $flags = $this->db->table('submission_flags sf')
            ->select('sf.*, ps.submission_code, ps.project_title')
            ->join('project_submissions ps', 'ps.id = sf.submission_id')
            ->orderBy('sf.created_at', 'DESC')
            ->limit(50)
            ->get()
            ->getResultArray();

        $filesMap = [];
        foreach ($submissions as $s) {
            $filesMap[(int) $s['id']] = $this->db->table('submission_files')->where('submission_id', $s['id'])->get()->getResultArray();
        }

        return $this->render('teacher/submissions', [
            'pageTitle'     => 'Submissions, Duplicate & Integrity Monitor',
            'pageSubtitle'  => 'Inspect submissions, manage deadline locks, review duplicate flags, and check post-deadline commits',
            'events'        => $events,
            'submissions'   => $submissions,
            'duplicates'    => $duplicates,
            'flags'         => $flags,
            'filesMap'      => $filesMap,
            'activeEventId' => $eventId,
        ]);
    }

    public function reopen(int $submissionId)
    {
        $reason = trim((string) $this->request->getPost('reopen_reason'));
        if ($reason === '') {
            return redirect()->back()->with('error', 'A recorded reason is mandatory to reopen a submission.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('project_submissions')->where('id', $submissionId)->update([
            'status'        => 'reopened',
            'is_locked'     => 0,
            'reopened_by'   => $this->currentUserId(),
            'reopen_reason' => $reason,
            'reopened_at'   => $now,
            'updated_at'    => $now,
        ]);

        $sub = $this->db->table('project_submissions')->where('id', $submissionId)->get()->getRowArray();
        if ($sub) {
            $this->notifier->send((int) $sub['user_id'], 'Submission Reopened', 'Your submission "' . $sub['project_title'] . '" was reopened. Reason: ' . $reason, 'warning', (int) $sub['event_id'], '/student/submissions');
        }

        $this->audit->log('submission.reopen', 'submissions', "Reopened submission #{$submissionId}: {$reason}", 'project_submissions', $submissionId);
        return redirect()->back()->with('success', 'Submission reopened with audit reason logged.');
    }

    public function lock(int $submissionId)
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('project_submissions')->where('id', $submissionId)->update([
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

        $this->db->table('duplicate_detection_logs')->where('id', $dupId)->update([
            'review_status' => $status,
            'reviewed_by'   => $this->currentUserId(),
            'review_notes'  => $notes,
            'reviewed_at'   => date('Y-m-d H:i:s'),
        ]);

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

    public function downloadFile(int $fileId)
    {
        $file = $this->db->table('submission_files')->where('id', $fileId)->get()->getRowArray();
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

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
        $eventId     = (int) ($this->request->getGet('event_id') ?: 0);
        $events      = $this->eventModel->getAllActiveEvents();
        $submissions = $this->submissionModel->getTeacherMonitorList($eventId);
        $duplicates  = $this->submissionModel->getDuplicateLogs($eventId);
        $flags       = $this->submissionModel->getSubmissionFlags(50);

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
            'pageTitle'               => 'Submissions, Integrity & Judge Assignment',
            'pageSubtitle'            => 'Inspect submissions, manage deadline locks, review duplicates, and assign projects to blind judges',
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

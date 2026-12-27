<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;
use App\Models\EventRoundModel;
use App\Models\ProjectSubmissionModel;
use App\Models\RegistrationModel;
use App\Models\UserModel;
use App\Services\FileUploadService;
use App\Services\SubmissionIntegrityService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class SubmissionController extends BaseController
{
    protected RegistrationModel $registrationModel;
    protected EventRoundModel $roundModel;
    protected ProjectSubmissionModel $submissionModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->registrationModel = new RegistrationModel($this->db);
        $this->roundModel        = new EventRoundModel($this->db);
        $this->submissionModel   = new ProjectSubmissionModel($this->db);
    }

    public function index(): string
    {
        $userId      = $this->currentUserId();
        $regs        = $this->registrationModel->getStudentActiveRegistrationsWithTeam($userId);
        $eventIds    = array_column($regs, 'event_id');
        $teamIds     = array_values(array_filter(array_column($regs, 'team_id')));
        $rounds      = $this->roundModel->getRoundsByEventIds($eventIds);
        $submissions = $this->submissionModel->getStudentSubmissions($userId, $teamIds);

        $versionsMap = [];
        $filesMap    = [];
        foreach ($submissions as $s) {
            $sid               = (int) $s['id'];
            $versionsMap[$sid] = $this->submissionModel->getVersionsBySubmission($sid);
            $filesMap[$sid]    = $this->submissionModel->getFilesForSubmission($sid);
        }

        return $this->appTemplate('student/submissions', [
            'pageTitle'     => 'Project Submissions',
            'pageSubtitle'  => 'Submit round-wise repositories, documentation, and inspect version history',
            'registrations' => $regs,
            'rounds'        => $rounds,
            'submissions'   => $submissions,
            'versionsMap'   => $versionsMap,
            'filesMap'      => $filesMap,
        ]);
    }

    public function store()
    {
        $userId  = $this->currentUserId();
        $eventId = (int) $this->request->getPost('event_id');
        $roundId = (int) $this->request->getPost('round_id');

        $rules = [
            'event_id'            => 'required|integer',
            'round_id'            => 'required|integer',
            'project_title'       => 'required|min_length[3]|max_length[220]',
            'project_description' => 'required|min_length[15]',
            'github_repo_url'     => 'required|valid_url|max_length[255]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $reg = $this->registrationModel->findStudentActiveRegistration($eventId, $userId);
        if (! $reg) {
            return redirect()->back()->with('error', 'You are not registered for the selected event.');
        }

        if ($reg['approval_status'] === 'rejected') {
            return redirect()->back()->with('error', 'Your registration for this event was rejected. Contact event coordinators before submitting.');
        }

        $round = $this->roundModel->findByEventAndId($eventId, $roundId);
        if (! $round) {
            return redirect()->back()->with('error', 'Invalid round selected for this event.');
        }

        $existing = $this->submissionModel->findExistingForRound(
            $eventId,
            $roundId,
            $userId,
            ! empty($reg['team_id']) ? (int) $reg['team_id'] : null
        );

        $now          = date('Y-m-d H:i:s');
        $deadlinePass = ! empty($round['submission_deadline']) && strtotime($now) > strtotime($round['submission_deadline']);
        $isReopened   = $existing && $existing['status'] === 'reopened';

        // Strict backend deadline enforcement
        if ($deadlinePass && ! $isReopened) {
            if ($existing) {
                $this->submissionModel->lockLateAttempt((int) $existing['id'], $userId, $now);
            }
            $this->audit->log('submission.late_blocked', 'submissions', "Blocked post-deadline submission attempt for round {$roundId}", 'event_rounds', $roundId);
            return redirect()->back()->with('error', 'Submission deadline (' . format_ist($round['submission_deadline'], 'd M Y, h:i A') . ') has passed. Ask your coordinator or College President to extend the round deadline or reopen your submission.');
        }

        if ($existing && (int) $existing['is_locked'] === 1 && ! $isReopened) {
            return redirect()->back()->with('error', 'This submission is locked.');
        }

        $title     = trim((string) $this->request->getPost('project_title'));
        $desc      = trim((string) $this->request->getPost('project_description'));
        $problem   = trim((string) $this->request->getPost('problem_statement'));
        $solution  = trim((string) $this->request->getPost('proposed_solution'));
        $repoUrl   = trim((string) $this->request->getPost('github_repo_url'));
        $extraRepo = trim((string) $this->request->getPost('extra_repo_urls'));
        $commit    = trim((string) $this->request->getPost('latest_commit_hash'));
        $notes     = trim((string) $this->request->getPost('change_notes')) ?: 'Updated submission';

        $this->db->transStart();

        if ($existing) {
            $subId      = (int) $existing['id'];
            $newVersion = (int) $existing['current_version'] + 1;
            $this->submissionModel->update($subId, [
                'project_title'       => $title,
                'project_description' => $desc,
                'problem_statement'   => $problem,
                'proposed_solution'   => $solution,
                'github_repo_url'     => $repoUrl,
                'extra_repo_urls'     => $extraRepo,
                'latest_commit_hash'  => $commit ?: $existing['latest_commit_hash'],
                'current_version'     => $newVersion,
                'status'              => 'submitted',
                'is_locked'           => 0,
                'submitted_at'        => $now,
                'updated_at'          => $now,
            ]);
        } else {
            $newVersion = 1;
            $subCode    = 'SUB-E' . $eventId . 'R' . $round['round_number'] . '-' . strtoupper(bin2hex(random_bytes(2)));
            $anonCode   = 'ANON-' . strtoupper(bin2hex(random_bytes(3)));
            $subId      = (int) $this->submissionModel->insert([
                'submission_code'     => $subCode,
                'anonymous_eval_code' => $anonCode,
                'event_id'            => $eventId,
                'round_id'            => $roundId,
                'team_id'             => $reg['team_id'] ? (int) $reg['team_id'] : null,
                'user_id'             => $userId,
                'project_title'       => $title,
                'project_description' => $desc,
                'problem_statement'   => $problem,
                'proposed_solution'   => $solution,
                'github_repo_url'     => $repoUrl,
                'extra_repo_urls'     => $extraRepo,
                'latest_commit_hash'  => $commit,
                'current_version'     => 1,
                'status'              => 'submitted',
                'is_locked'           => 0,
                'submitted_at'        => $now,
                'created_at'          => $now,
                'updated_at'          => $now,
            ], true);
        }

        $versionData = [
            'submission_id'       => $subId,
            'version_number'      => $newVersion,
            'project_title'       => $title,
            'project_description' => $desc,
            'problem_statement'   => $problem,
            'proposed_solution'   => $solution,
            'github_repo_url'     => $repoUrl,
            'commit_hash'         => $commit,
            'snapshot_json'       => json_encode(['title' => $title, 'repo' => $repoUrl, 'commit' => $commit, 'extra' => $extraRepo]),
            'submitted_by'        => $userId,
            'change_notes'        => $newVersion === 1 ? 'Initial submission' : $notes,
            'is_post_deadline'    => $deadlinePass ? 1 : 0,
            'created_at'          => $now,
        ];

        $snapshotData = [
            'submission_id'        => $subId,
            'repo_url'             => $repoUrl,
            'recorded_commit_hash' => $commit,
            'check_method'         => 'participant_declared',
            'checked_at'           => $now,
            'created_at'           => $now,
        ];

        $fileData = null;
        $docFile  = $this->request->getFile('documentation_file');
        if ($docFile && $docFile->isValid() && ! $docFile->hasMoved()) {
            $up = (new FileUploadService($this->db))->storePrivate($docFile, 'submissions', ['pdf', 'docx', 'pptx', 'zip', 'png', 'jpg'], 15360, $userId);
            if ($up['ok']) {
                $fileData = [
                    'submission_id'     => $subId,
                    'version_number'    => $newVersion,
                    'file_type'         => (string) ($this->request->getPost('file_type') ?: 'documentation'),
                    'file_path'         => $up['relative_path'],
                    'original_filename' => $up['original_name'],
                    'mime_type'         => $up['mime_type'],
                    'file_size'         => $up['file_size'],
                    'file_hash'         => $up['sha256_hash'],
                    'uploaded_by'       => $userId,
                    'created_at'        => $now,
                ];
            }
        }

        $this->submissionModel->recordVersionAndSnapshot($versionData, $snapshotData, $fileData);
        $this->db->transComplete();

        (new SubmissionIntegrityService($this->db))->runDuplicateChecks($subId);

        $this->audit->log('submission.save', 'submissions', "Saved submission #{$subId} v{$newVersion}", 'project_submissions', $subId);
        $this->notifier->send($userId, 'Submission Recorded (v' . $newVersion . ')', 'Project "' . $title . '" was saved for ' . $round['round_name'] . '.', 'success', $eventId, '/student/submissions');

        $oversightIds = (new UserModel($this->db))->getEventOversightRecipients($eventId);
        $this->notifier->sendBulk(
            $oversightIds,
            'Project Submitted: Ready for Judge Assignment',
            'Project "' . $title . '" (' . $round['round_name'] . ', v' . $newVersion . ') was submitted and is ready to be assigned to judges.',
            'submission',
            $eventId,
            '/teacher/workflow?event_id=' . $eventId
        );

        return redirect()->to(base_url('student/submissions'))->with('success', 'Project submission saved (Version ' . $newVersion . ').');
    }
}

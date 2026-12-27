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

        $title        = trim((string) $this->request->getPost('project_title'));
        $desc         = trim((string) $this->request->getPost('project_description'));
        $problem      = trim((string) $this->request->getPost('problem_statement'));
        $solution     = trim((string) $this->request->getPost('proposed_solution'));
        $repoUrl      = trim((string) $this->request->getPost('github_repo_url'));
        $extraRepo    = trim((string) $this->request->getPost('extra_repo_urls'));
        $demoVideoUrl = trim((string) $this->request->getPost('demo_video_url'));
        $commit       = trim((string) $this->request->getPost('latest_commit_hash'));
        $notes        = trim((string) $this->request->getPost('change_notes')) ?: 'Updated submission';

        if ($demoVideoUrl !== '' && ! filter_var($demoVideoUrl, FILTER_VALIDATE_URL)) {
            return redirect()->back()->withInput()->with('error', 'Demo Video URL must be a valid https:// link if provided.');
        }

        $uploadSvc     = new FileUploadService($this->db);
        $uploadedFiles = [];

        $docFile = $this->request->getFile('documentation_file');
        if ($docFile && $docFile->getError() !== UPLOAD_ERR_NO_FILE) {
            $up = $uploadSvc->storePrivate($docFile, 'submissions', ['pdf', 'docx', 'pptx', 'zip', 'png', 'jpg'], 15360, $userId);
            if (! $up['ok']) {
                return redirect()->back()->withInput()->with('error', 'Documentation upload error: ' . $up['error']);
            }
            $uploadedFiles[] = [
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

        $videoFile = $this->request->getFile('demo_video_file');
        if ($videoFile && $videoFile->getError() !== UPLOAD_ERR_NO_FILE) {
            $upVid = $uploadSvc->storePrivate($videoFile, 'submissions', ['webm', 'mp4', 'mov', 'mkv', 'ogg'], 51200, $userId);
            if (! $upVid['ok']) {
                return redirect()->back()->withInput()->with('error', 'Working website video upload error: ' . $upVid['error']);
            }
            $uploadedFiles[] = [
                'file_type'         => 'demo_video',
                'file_path'         => $upVid['relative_path'],
                'original_filename' => $upVid['original_name'],
                'mime_type'         => $upVid['mime_type'],
                'file_size'         => $upVid['file_size'],
                'file_hash'         => $upVid['sha256_hash'],
                'uploaded_by'       => $userId,
                'created_at'        => $now,
            ];
        }

        $this->db->transStart();

        if ($existing) {
            $subId      = (int) $existing['id'];
            $newVersion = (int) $existing['current_version'] + 1;
            $this->submissionModel->update($subId, [
                'project_title'                 => $title,
                'project_description'           => $desc,
                'problem_statement'             => $problem,
                'proposed_solution'             => $solution,
                'github_repo_url'               => $repoUrl,
                'extra_repo_urls'               => $extraRepo,
                'demo_video_url'                => $demoVideoUrl !== '' ? $demoVideoUrl : ($existing['demo_video_url'] ?? null),
                'latest_commit_hash'            => $commit ?: $existing['latest_commit_hash'],
                'current_version'               => $newVersion,
                'status'                        => 'submitted',
                'president_verification_status' => 'pending',
                'verified_by'                   => null,
                'verified_at'                   => null,
                'forwarded_to_judge_by'         => null,
                'forwarded_to_judge_at'         => null,
                'president_remarks'             => null,
                'is_locked'                     => 0,
                'submitted_at'                  => $now,
                'updated_at'                    => $now,
            ]);
        } else {
            $newVersion = 1;
            $subCode    = 'SUB-E' . $eventId . 'R' . $round['round_number'] . '-' . strtoupper(bin2hex(random_bytes(2)));
            $anonCode   = 'ANON-' . strtoupper(bin2hex(random_bytes(3)));
            $subId      = (int) $this->submissionModel->insert([
                'submission_code'               => $subCode,
                'anonymous_eval_code'           => $anonCode,
                'event_id'                      => $eventId,
                'round_id'                      => $roundId,
                'team_id'                       => $reg['team_id'] ? (int) $reg['team_id'] : null,
                'user_id'                       => $userId,
                'project_title'                 => $title,
                'project_description'           => $desc,
                'problem_statement'             => $problem,
                'proposed_solution'             => $solution,
                'github_repo_url'               => $repoUrl,
                'extra_repo_urls'               => $extraRepo,
                'demo_video_url'                => $demoVideoUrl !== '' ? $demoVideoUrl : null,
                'latest_commit_hash'            => $commit,
                'current_version'               => 1,
                'status'                        => 'submitted',
                'president_verification_status' => 'pending',
                'is_locked'                     => 0,
                'submitted_at'                  => $now,
                'created_at'                    => $now,
                'updated_at'                    => $now,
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
            'demo_video_url'      => $demoVideoUrl !== '' ? $demoVideoUrl : null,
            'commit_hash'         => $commit,
            'snapshot_json'       => json_encode(['title' => $title, 'repo' => $repoUrl, 'commit' => $commit, 'extra' => $extraRepo, 'demo_video_url' => $demoVideoUrl]),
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

        foreach ($uploadedFiles as &$uf) {
            $uf['submission_id']  = $subId;
            $uf['version_number'] = $newVersion;
        }
        unset($uf);

        $this->submissionModel->recordVersionAndSnapshot($versionData, $snapshotData, $uploadedFiles);
        $this->db->transComplete();

        (new SubmissionIntegrityService($this->db))->runDuplicateChecks($subId);

        // Notify College President(s) of the event's college that this submission awaits verification & forwarding
        $evRow = $this->db->table('events')->select('college_id, created_by, title')->where('id', $eventId)->get()->getRowArray();
        if ($evRow) {
            $presidents = $this->db->table('users u')
                ->select('u.id')
                ->join('roles r', 'r.id = u.role_id')
                ->where('r.name', 'college_president')
                ->where('u.college_id', (int) $evRow['college_id'])
                ->where('u.is_active', 1)
                ->get()
                ->getResultArray();
            $submitterName = current_user()['name'] ?? 'Participant';
            foreach ($presidents as $pr) {
                $this->notifier->send(
                    (int) $pr['id'],
                    'Project Submission Ready for Verification',
                    "{$submitterName} submitted \"{$title}\" for {$evRow['title']}. Verify it and forward to a judge.",
                    'info',
                    $eventId,
                    '/teacher/submissions?event_id=' . $eventId
                );
            }
        }

        $oversightIds = (new UserModel($this->db))->getEventOversightRecipients($eventId);
        $this->notifier->sendBulk(
            $oversightIds,
            'Project Submitted: Ready for President Verification',
            'Project "' . $title . '" (' . $round['round_name'] . ', v' . $newVersion . ') was submitted and awaits College President verification before judge evaluation.',
            'submission',
            $eventId,
            '/teacher/submissions?event_id=' . $eventId
        );

        $this->audit->log('submission.save', 'submissions', "Saved submission #{$subId} v{$newVersion}", 'project_submissions', $subId);
        $this->notifier->send($userId, 'Submission Sent to College President (v' . $newVersion . ')', 'Project "' . $title . '" (' . $round['round_name'] . ') was submitted and awaits College President verification before judge evaluation.', 'success', $eventId, '/student/submissions');

        return redirect()->to(base_url('student/submissions'))->with('success', 'Project submission saved (Version ' . $newVersion . ') and routed to the College President for verification.');
    }

    public function streamVideo(int $fileId)
    {
        $file = $this->submissionModel->findFileById($fileId);
        if (! $file || ($file['file_type'] ?? '') !== 'demo_video') {
            return $this->response->setStatusCode(404)->setBody('Video not found.');
        }

        $sub = $this->submissionModel->find((int) $file['submission_id']);
        if (! $sub) {
            return $this->response->setStatusCode(404)->setBody('Submission not found.');
        }

        $userId = $this->currentUserId();
        $owns   = ((int) $sub['user_id'] === $userId);
        if (! $owns && ! empty($sub['team_id'])) {
            $member = $this->db->table('team_members')
                ->where(['team_id' => (int) $sub['team_id'], 'user_id' => $userId])
                ->countAllResults();
            $owns = $member > 0;
        }
        if (! $owns) {
            return $this->response->setStatusCode(403)->setBody('Unauthorized.');
        }

        return $this->streamPrivateMedia($file);
    }
}

<?php

namespace App\Controllers\Student;

use App\Controllers\BaseController;
use App\Services\FileUploadService;
use App\Services\SubmissionIntegrityService;

class SubmissionController extends BaseController
{
    public function index(): string
    {
        $userId = $this->currentUserId();
        $regs   = $this->db->table('registrations r')
            ->select('r.*, e.title AS event_title, t.team_name')
            ->join('events e', 'e.id = r.event_id')
            ->join('teams t', 't.id = r.team_id', 'left')
            ->where('r.user_id', $userId)
            ->where('r.approval_status !=', 'cancelled')
            ->get()
            ->getResultArray();

        $eventIds = array_column($regs, 'event_id');
        $teamIds  = array_values(array_filter(array_column($regs, 'team_id')));

        $rounds = [];
        if ($eventIds !== []) {
            $rounds = $this->db->table('event_rounds r')
                ->select('r.*, e.title AS event_title')
                ->join('events e', 'e.id = r.event_id')
                ->whereIn('r.event_id', $eventIds)
                ->orderBy('r.event_id', 'ASC')
                ->orderBy('r.round_number', 'ASC')
                ->get()
                ->getResultArray();
        }

        $subQuery = $this->db->table('project_submissions ps')
            ->select('ps.*, e.title AS event_title, r.round_name, r.submission_deadline')
            ->join('events e', 'e.id = ps.event_id')
            ->join('event_rounds r', 'r.id = ps.round_id');
        if ($teamIds !== []) {
            $subQuery->groupStart()->where('ps.user_id', $userId)->orWhereIn('ps.team_id', $teamIds)->groupEnd();
        } else {
            $subQuery->where('ps.user_id', $userId);
        }
        $submissions = $subQuery->orderBy('ps.updated_at', 'DESC')->get()->getResultArray();

        $versionsMap = [];
        $filesMap    = [];
        foreach ($submissions as $s) {
            $sid = (int) $s['id'];
            $versionsMap[$sid] = $this->db->table('submission_versions')->where('submission_id', $sid)->orderBy('version_number', 'DESC')->get()->getResultArray();
            $filesMap[$sid]    = $this->db->table('submission_files')->where('submission_id', $sid)->orderBy('id', 'DESC')->get()->getResultArray();
        }

        return $this->render('student/submissions', [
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

        $reg = $this->db->table('registrations')
            ->where(['event_id' => $eventId, 'user_id' => $userId])
            ->where('approval_status !=', 'cancelled')
            ->get()
            ->getRowArray();

        if (! $reg) {
            return redirect()->back()->with('error', 'You are not registered for the selected event.');
        }

        $round = $this->db->table('event_rounds')->where(['id' => $roundId, 'event_id' => $eventId])->get()->getRowArray();
        if (! $round) {
            return redirect()->back()->with('error', 'Invalid round selected for this event.');
        }

        // Check existing submission for this round by this user or team
        $existingQuery = $this->db->table('project_submissions')->where(['event_id' => $eventId, 'round_id' => $roundId]);
        if (! empty($reg['team_id'])) {
            $existingQuery->where('team_id', $reg['team_id']);
        } else {
            $existingQuery->where('user_id', $userId);
        }
        $existing = $existingQuery->get()->getRowArray();

        $now          = date('Y-m-d H:i:s');
        $deadlinePass = ! empty($round['submission_deadline']) && strtotime($now) > strtotime($round['submission_deadline']);
        $isReopened   = $existing && $existing['status'] === 'reopened';

        // Strict backend deadline enforcement
        if ($deadlinePass && ! $isReopened) {
            if ($existing) {
                $this->db->table('project_submissions')->where('id', $existing['id'])->update(['is_locked' => 1, 'status' => 'locked', 'locked_at' => $now]);
                $this->db->table('submission_flags')->insert([
                    'submission_id' => $existing['id'],
                    'flag_type'     => 'late_attempt',
                    'severity'      => 'medium',
                    'description'   => 'Blocked post-deadline modification attempt by user ID ' . $userId,
                    'status'        => 'open',
                    'flagged_by'    => $userId,
                    'created_at'    => $now,
                ]);
            }
            $this->audit->log('submission.late_blocked', 'submissions', "Blocked post-deadline submission attempt for round {$roundId}", 'event_rounds', $roundId);
            return redirect()->back()->with('error', 'Submission deadline (' . $round['submission_deadline'] . ') has passed. Editing is locked; contact an administrator to reopen.');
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
            $this->db->table('project_submissions')->where('id', $subId)->update([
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
            $this->db->table('project_submissions')->insert([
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
            ]);
            $subId = (int) $this->db->insertID();
        }

        // Snapshot version record
        $this->db->table('submission_versions')->insert([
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
        ]);

        $this->db->table('repository_snapshots')->insert([
            'submission_id'        => $subId,
            'repo_url'             => $repoUrl,
            'recorded_commit_hash' => $commit,
            'check_method'         => 'participant_declared',
            'checked_at'           => $now,
            'created_at'           => $now,
        ]);

        // Handle optional file upload
        $docFile = $this->request->getFile('documentation_file');
        if ($docFile && $docFile->isValid() && ! $docFile->hasMoved()) {
            $up = (new FileUploadService($this->db))->storePrivate($docFile, 'submissions', ['pdf', 'docx', 'pptx', 'zip', 'png', 'jpg'], 15360, $userId);
            if ($up['ok']) {
                $this->db->table('submission_files')->insert([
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
                ]);
            }
        }

        $this->db->transComplete();

        // Run automated duplicate detection (never auto-disqualifies)
        (new SubmissionIntegrityService($this->db))->runDuplicateChecks($subId);

        $this->audit->log('submission.save', 'submissions', "Saved submission #{$subId} v{$newVersion}", 'project_submissions', $subId);
        $this->notifier->send($userId, 'Submission Recorded (v' . $newVersion . ')', 'Project "' . $title . '" was saved for ' . $round['round_name'] . '.', 'success', $eventId, '/student/submissions');

        return redirect()->to(base_url('student/submissions'))->with('success', 'Project submission saved (Version ' . $newVersion . ').');
    }
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class ProjectSubmissionModel extends Model
{
    protected $table            = 'project_submissions';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'submission_code',
        'anonymous_eval_code',
        'event_id',
        'round_id',
        'team_id',
        'user_id',
        'project_title',
        'project_description',
        'problem_statement',
        'proposed_solution',
        'github_repo_url',
        'extra_repo_urls',
        'demo_video_url',
        'latest_commit_hash',
        'current_version',
        'status',
        'president_verification_status',
        'verified_by',
        'verified_at',
        'forwarded_to_judge_by',
        'forwarded_to_judge_at',
        'president_remarks',
        'is_locked',
        'locked_at',
        'reopened_by',
        'reopen_reason',
        'reopened_at',
        'submitted_at',
        'created_at',
        'updated_at',
    ];

    public function getStudentSubmissions(int $userId, array $teamIds = []): array
    {
        $subQuery = $this->db->table($this->table . ' ps')
            ->select('ps.*, e.title AS event_title, r.round_name, r.submission_deadline')
            ->join('events e', 'e.id = ps.event_id')
            ->join('event_rounds r', 'r.id = ps.round_id');

        if ($teamIds !== []) {
            $subQuery->groupStart()->where('ps.user_id', $userId)->orWhereIn('ps.team_id', $teamIds)->groupEnd();
        } else {
            $subQuery->where('ps.user_id', $userId);
        }

        return $subQuery->orderBy('ps.updated_at', 'DESC')->get()->getResultArray();
    }

    public function getAllWithEventAndRound(?int $collegeId = null, bool $isSuperAdmin = true, bool $onlyVerifiedForJudging = false): array
    {
        $b = $this->db->table($this->table . ' ps')
            ->select('ps.*, e.title AS event_title, e.college_id, r.round_name')
            ->join('events e', 'e.id = ps.event_id')
            ->join('event_rounds r', 'r.id = ps.round_id');

        if ($collegeId && ! $isSuperAdmin) {
            $b->where('e.college_id', $collegeId);
        }
        if ($onlyVerifiedForJudging) {
            $b->whereIn('ps.president_verification_status', ['verified', 'forwarded_to_judge']);
        }

        return $b->orderBy('ps.id', 'DESC')->get()->getResultArray();
    }

    public function getFilesForSubmission(int $submissionId, bool $publicFieldsOnly = false): array
    {
        $b = $this->db->table('submission_files');
        if ($publicFieldsOnly) {
            $b->select('id, file_type, mime_type, original_filename, file_size, version_number');
        }
        return $b->where('submission_id', $submissionId)->orderBy('id', 'DESC')->get()->getResultArray();
    }

    public function getPendingDuplicatesByEvents(array $eventIds, int $limit = 5): array
    {
        if ($eventIds === []) {
            return [];
        }

        return $this->db->table('duplicate_detection_logs d')
            ->select('d.*, e.title AS event_title, ps1.project_title AS sub_title, ps2.project_title AS matched_title')
            ->join('events e', 'e.id = d.event_id')
            ->join('project_submissions ps1', 'ps1.id = d.submission_id')
            ->join('project_submissions ps2', 'ps2.id = d.matched_submission_id')
            ->whereIn('d.event_id', $eventIds)
            ->where('d.review_status', 'pending')
            ->orderBy('d.detected_at', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    public function countPendingDuplicatesByEvents(array $eventIds): int
    {
        if ($eventIds === []) {
            return 0;
        }
        return (int) $this->db->table('duplicate_detection_logs')
            ->whereIn('event_id', $eventIds)
            ->where('review_status', 'pending')
            ->countAllResults();
    }

    public function getByRound(int $roundId, bool $onlyVerifiedForJudging = false): array
    {
        $b = $this->db->table($this->table)->where('round_id', $roundId);
        if ($onlyVerifiedForJudging) {
            $b->whereIn('president_verification_status', ['verified', 'forwarded_to_judge']);
        }

        return $b->get()->getResultArray();
    }

    public function findSubmissionFile(int $fileId, int $submissionId): ?array
    {
        $row = $this->db->table('submission_files')->where(['id' => $fileId, 'submission_id' => $submissionId])->get()->getRowArray();
        return $row ?: null;
    }

    public function findFileById(int $fileId): ?array
    {
        $row = $this->db->table('submission_files')->where('id', $fileId)->get()->getRowArray();
        return $row ?: null;
    }

    public function getTeacherMonitorList(int $eventId = 0, ?int $collegeId = null, bool $isSuperAdmin = true): array
    {
        $b = $this->db->table($this->table . ' ps')
            ->select('ps.*, e.title AS event_title, e.college_id, r.round_name, r.round_number, r.submission_deadline, u.name AS submitter_name, t.team_name, c.name AS college_name, vu.name AS verifier_name, fu.name AS forwarder_name, (SELECT COUNT(*) FROM judge_assignments ja WHERE ja.submission_id = ps.id) AS assigned_judges_count')
            ->join('events e', 'e.id = ps.event_id')
            ->join('event_rounds r', 'r.id = ps.round_id')
            ->join('users u', 'u.id = ps.user_id')
            ->join('teams t', 't.id = ps.team_id', 'left')
            ->join('colleges c', 'c.id = u.college_id', 'left')
            ->join('users vu', 'vu.id = ps.verified_by', 'left')
            ->join('users fu', 'fu.id = ps.forwarded_to_judge_by', 'left');

        if ($eventId > 0) {
            $b->where('ps.event_id', $eventId);
        }
        if ($collegeId && ! $isSuperAdmin) {
            $b->where('e.college_id', $collegeId);
        }

        return $b->orderBy('ps.submitted_at', 'DESC')->get()->getResultArray();
    }

    public function getPresidentVerificationQueue(?int $collegeId = null, int $limit = 12): array
    {
        $b = $this->db->table($this->table . ' ps')
            ->select('ps.*, e.title AS event_title, r.round_name, u.name AS submitter_name, t.team_name')
            ->join('events e', 'e.id = ps.event_id')
            ->join('event_rounds r', 'r.id = ps.round_id')
            ->join('users u', 'u.id = ps.user_id')
            ->join('teams t', 't.id = ps.team_id', 'left');

        if ($collegeId) {
            $b->where('e.college_id', $collegeId);
        }

        return $b->orderBy("CASE ps.president_verification_status WHEN 'pending' THEN 1 WHEN 'verified' THEN 2 WHEN 'forwarded_to_judge' THEN 3 ELSE 4 END", 'ASC', false)
            ->orderBy('ps.submitted_at', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    public function getDuplicateLogs(int $eventId = 0): array
    {
        $dupQuery = $this->db->table('duplicate_detection_logs d')
            ->select('d.*, ps1.project_title AS sub_title, ps1.submission_code AS sub_code, ps2.project_title AS matched_title, ps2.submission_code AS matched_code')
            ->join('project_submissions ps1', 'ps1.id = d.submission_id')
            ->join('project_submissions ps2', 'ps2.id = d.matched_submission_id');

        if ($eventId > 0) {
            $dupQuery->where('d.event_id', $eventId);
        }

        return $dupQuery->orderBy('d.detected_at', 'DESC')->get()->getResultArray();
    }

    public function getSubmissionFlags(int $limit = 50): array
    {
        return $this->db->table('submission_flags sf')
            ->select('sf.*, ps.submission_code, ps.project_title')
            ->join('project_submissions ps', 'ps.id = sf.submission_id')
            ->orderBy('sf.created_at', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    public function reviewDuplicateLog(int $dupId, string $status, int $actorId, string $notes, string $now): bool
    {
        return $this->db->table('duplicate_detection_logs')->where('id', $dupId)->update([
            'review_status' => $status,
            'reviewed_by'   => $actorId,
            'review_notes'  => $notes,
            'reviewed_at'   => $now,
        ]);
    }

    public function getVersionsBySubmission(int $submissionId): array
    {
        return $this->db->table('submission_versions')
            ->where('submission_id', $submissionId)
            ->orderBy('version_number', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function findExistingForRound(int $eventId, int $roundId, int $userId, ?int $teamId): ?array
    {
        $b = $this->db->table($this->table)->where(['event_id' => $eventId, 'round_id' => $roundId]);
        if (! empty($teamId)) {
            $b->where('team_id', $teamId);
        } else {
            $b->where('user_id', $userId);
        }

        $row = $b->get()->getRowArray();
        return $row ?: null;
    }

    public function lockLateAttempt(int $submissionId, int $userId, string $now): void
    {
        $this->db->table($this->table)->where('id', $submissionId)->update([
            'is_locked' => 1,
            'status'    => 'locked',
            'locked_at' => $now,
        ]);
        $this->db->table('submission_flags')->insert([
            'submission_id' => $submissionId,
            'flag_type'     => 'late_attempt',
            'severity'      => 'medium',
            'description'   => 'Blocked post-deadline modification attempt by user ID ' . $userId,
            'status'        => 'open',
            'flagged_by'    => $userId,
            'created_at'    => $now,
        ]);
    }

    public function recordVersionAndSnapshot(array $versionData, array $snapshotData, ?array $files = null): void
    {
        $this->db->table('submission_versions')->insert($versionData);
        $this->db->table('repository_snapshots')->insert($snapshotData);
        if ($files !== null && $files !== []) {
            if (isset($files['submission_id'])) {
                $this->db->table('submission_files')->insert($files);
            } else {
                foreach ($files as $f) {
                    if (is_array($f) && isset($f['submission_id'])) {
                        $this->db->table('submission_files')->insert($f);
                    }
                }
            }
        }
    }
}

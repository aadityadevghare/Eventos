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
        'latest_commit_hash',
        'current_version',
        'status',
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

    public function getAllWithEventAndRound(): array
    {
        return $this->db->table($this->table . ' ps')
            ->select('ps.*, e.title AS event_title, r.round_name')
            ->join('events e', 'e.id = ps.event_id')
            ->join('event_rounds r', 'r.id = ps.round_id')
            ->orderBy('ps.id', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function getFilesForSubmission(int $submissionId, bool $publicFieldsOnly = false): array
    {
        $b = $this->db->table('submission_files');
        if ($publicFieldsOnly) {
            $b->select('id, file_type, original_filename, file_size, version_number');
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

    public function getByRound(int $roundId): array
    {
        return $this->db->table($this->table)->where('round_id', $roundId)->get()->getResultArray();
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

    public function getTeacherMonitorList(int $eventId = 0): array
    {
        $b = $this->db->table($this->table . ' ps')
            ->select('ps.*, e.title AS event_title, r.round_name, r.round_number, r.submission_deadline, u.name AS submitter_name, t.team_name, c.name AS college_name')
            ->join('events e', 'e.id = ps.event_id')
            ->join('event_rounds r', 'r.id = ps.round_id')
            ->join('users u', 'u.id = ps.user_id')
            ->join('teams t', 't.id = ps.team_id', 'left')
            ->join('colleges c', 'c.id = u.college_id', 'left');

        if ($eventId > 0) {
            $b->where('ps.event_id', $eventId);
        }

        return $b->orderBy('ps.submitted_at', 'DESC')->get()->getResultArray();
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

    public function recordVersionAndSnapshot(array $versionData, array $snapshotData, ?array $fileData = null): void
    {
        $this->db->table('submission_versions')->insert($versionData);
        $this->db->table('repository_snapshots')->insert($snapshotData);
        if ($fileData !== null) {
            $this->db->table('submission_files')->insert($fileData);
        }
    }
}

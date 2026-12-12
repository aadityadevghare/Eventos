<?php

namespace App\Models;

use CodeIgniter\Model;

class JudgeAssignmentModel extends Model
{
    protected $table            = 'judge_assignments';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'event_id',
        'round_id',
        'judge_user_id',
        'submission_id',
        'assigned_by',
        'assignment_status',
        'assigned_at',
        'completed_at',
    ];

    public function getBlindAssignmentsForJudge(int $judgeUserId): array
    {
        // STRICT ANONYMITY: Never select participant name, team name, or college name!
        return $this->db->table($this->table . ' ja')
            ->select('ja.id, ja.event_id, ja.round_id, ja.submission_id, ja.assignment_status, ja.assigned_at, ja.completed_at, e.title AS event_title, r.round_number, r.round_name, r.end_date AS round_deadline, r.max_marks, ps.anonymous_eval_code, ps.project_title, ef.total_score')
            ->join('events e', 'e.id = ja.event_id')
            ->join('event_rounds r', 'r.id = ja.round_id')
            ->join('project_submissions ps', 'ps.id = ja.submission_id')
            ->join('evaluation_feedback ef', 'ef.assignment_id = ja.id', 'left')
            ->where('ja.judge_user_id', $judgeUserId)
            ->orderBy('ja.assignment_status', 'ASC')
            ->orderBy('r.round_number', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getBlindAssignmentDetail(int $assignmentId, int $judgeUserId): ?array
    {
        $row = $this->db->table($this->table . ' ja')
            ->select('ja.id, ja.event_id, ja.round_id, ja.submission_id, ja.assignment_status, ja.assigned_at, ja.completed_at, e.title AS event_title, r.round_number, r.round_name, r.max_marks AS round_max_marks, r.rubric_id, ps.anonymous_eval_code, ps.project_title, ps.project_description, ps.problem_statement, ps.proposed_solution, ps.github_repo_url, ps.extra_repo_urls')
            ->join('events e', 'e.id = ja.event_id')
            ->join('event_rounds r', 'r.id = ja.round_id')
            ->join('project_submissions ps', 'ps.id = ja.submission_id')
            ->where(['ja.id' => $assignmentId, 'ja.judge_user_id' => $judgeUserId])
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function getAllWithDetails(int $limit = 60): array
    {
        return $this->db->table($this->table . ' ja')
            ->select('ja.*, u.name AS judge_name, ps.anonymous_eval_code, ps.project_title, e.title AS event_title, r.round_name')
            ->join('users u', 'u.id = ja.judge_user_id')
            ->join('project_submissions ps', 'ps.id = ja.submission_id')
            ->join('events e', 'e.id = ja.event_id')
            ->join('event_rounds r', 'r.id = ja.round_id')
            ->orderBy('ja.assigned_at', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    public function getJudgeStatsForEvent(int $eventId): array
    {
        return $this->db->table($this->table . ' ja')
            ->select('u.name AS judge_name, COUNT(ja.id) AS assigned_count, SUM(CASE WHEN ja.assignment_status = "submitted" THEN 1 ELSE 0 END) AS completed_count, AVG(ef.total_score) AS avg_given')
            ->join('users u', 'u.id = ja.judge_user_id')
            ->join('evaluation_feedback ef', 'ef.assignment_id = ja.id', 'left')
            ->where('ja.event_id', $eventId)
            ->groupBy('ja.judge_user_id, u.name')
            ->get()
            ->getResultArray();
    }

    public function getRoundMarksForEvent(int $roundId): array
    {
        return $this->db->table('evaluation_feedback ef')
            ->select('ef.total_score, ef.submitted_at, ps.submission_code, ps.anonymous_eval_code, ps.project_title, t.team_name, u.name AS judge_name')
            ->join('project_submissions ps', 'ps.id = ef.submission_id')
            ->join('teams t', 't.id = ps.team_id', 'left')
            ->join('users u', 'u.id = ef.judge_user_id')
            ->where('ef.round_id', $roundId)
            ->orderBy('ef.total_score', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function getStatsByEvents(array $eventIds): array
    {
        if ($eventIds === []) {
            return ['total' => 0, 'completed' => 0];
        }
        return [
            'total'     => (int) $this->db->table($this->table)->whereIn('event_id', $eventIds)->countAllResults(),
            'completed' => (int) $this->db->table($this->table)->whereIn('event_id', $eventIds)->where('assignment_status', 'submitted')->countAllResults(),
        ];
    }

    public function createJudgeProfile(array $data): int
    {
        $this->db->table('judge_profiles')->insert($data);
        return (int) $this->db->insertID();
    }

    public function assignmentExists(int $roundId, int $judgeUserId, int $submissionId): bool
    {
        return $this->db->table($this->table)
            ->where([
                'round_id'      => $roundId,
                'judge_user_id' => $judgeUserId,
                'submission_id' => $submissionId,
            ])
            ->countAllResults() > 0;
    }

    public function findForJudge(int $assignmentId, int $judgeUserId): ?array
    {
        $row = $this->db->table($this->table)
            ->where(['id' => $assignmentId, 'judge_user_id' => $judgeUserId])
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function getLockByAssignment(int $assignmentId): ?array
    {
        $row = $this->db->table('evaluation_locks')->where('assignment_id', $assignmentId)->get()->getRowArray();
        return $row ?: null;
    }

    public function getFeedbackByAssignment(int $assignmentId): ?array
    {
        $row = $this->db->table('evaluation_feedback')->where('assignment_id', $assignmentId)->get()->getRowArray();
        return $row ?: null;
    }

    public function getExistingScoresMap(int $assignmentId): array
    {
        $map = [];
        foreach ($this->db->table('evaluation_scores')->where('assignment_id', $assignmentId)->get()->getResultArray() as $sc) {
            $map[(int) $sc['criterion_id']] = $sc;
        }
        return $map;
    }

    public function submitAndLockEvaluation(int $assignmentId, array $scoreRows, array $fbPayload, ?array $existingLock, string $now): void
    {
        $this->db->transStart();

        $this->db->table('evaluation_scores')->where('assignment_id', $assignmentId)->delete();
        $this->db->table('evaluation_scores')->insertBatch($scoreRows);

        $existingFb = $this->getFeedbackByAssignment($assignmentId);
        if ($existingFb) {
            $this->db->table('evaluation_feedback')->where('id', $existingFb['id'])->update($fbPayload);
        } else {
            $fbPayload['created_at'] = $now;
            $this->db->table('evaluation_feedback')->insert($fbPayload);
        }

        $this->db->table($this->table)->where('id', $assignmentId)->update([
            'assignment_status' => 'submitted',
            'completed_at'      => $now,
        ]);

        if ($existingLock) {
            $this->db->table('evaluation_locks')->where('id', $existingLock['id'])->update([
                'is_locked'  => 1,
                'locked_at'  => $now,
                'updated_at' => $now,
            ]);
        } else {
            $this->db->table('evaluation_locks')->insert([
                'assignment_id' => $assignmentId,
                'is_locked'     => 1,
                'locked_at'     => $now,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
        }

        $this->db->transComplete();
    }
}

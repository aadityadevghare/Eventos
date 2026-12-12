<?php

namespace App\Models;

use CodeIgniter\Model;

class ResultModel extends Model
{
    protected $table            = 'published_results';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'event_id',
        'submission_id',
        'team_id',
        'user_id',
        'final_score',
        'percentage',
        'final_rank',
        'award_category',
        'round_breakdown_json',
        'published_at',
    ];

    public function getPublishedForEvent(int $eventId): array
    {
        return $this->db->table($this->table . ' pr')
            ->select('pr.*, ps.project_title, t.team_name, u.name AS participant_name')
            ->join('project_submissions ps', 'ps.id = pr.submission_id')
            ->join('teams t', 't.id = pr.team_id', 'left')
            ->join('users u', 'u.id = pr.user_id')
            ->where('pr.event_id', $eventId)
            ->orderBy('pr.final_rank', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getCalculatedWinnersForEvent(int $eventId): array
    {
        return $this->db->table('result_calculations rc')
            ->select('rc.*, ps.project_title, ps.submission_code, t.team_name, u.name AS participant_name, c.name AS college_name')
            ->join('project_submissions ps', 'ps.id = rc.submission_id')
            ->join('teams t', 't.id = rc.team_id', 'left')
            ->join('users u', 'u.id = rc.user_id')
            ->join('colleges c', 'c.id = u.college_id', 'left')
            ->where('rc.event_id', $eventId)
            ->where('rc.round_id IS NULL', null, false)
            ->orderBy('rc.rank_position', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getStudentSubmissionCriterionScores(int $submissionId): array
    {
        return $this->db->table('evaluation_scores es')
            ->select('rc.criterion_name, rc.max_marks, AVG(es.marks_awarded) AS avg_marks')
            ->join('rubric_criteria rc', 'rc.id = es.criterion_id')
            ->where('es.submission_id', $submissionId)
            ->groupBy('es.criterion_id, rc.criterion_name, rc.max_marks')
            ->get()
            ->getResultArray();
    }

    public function getStudentSubmissionFeedback(int $submissionId): array
    {
        return $this->db->table('evaluation_feedback')
            ->select('overall_feedback, suggestions, strengths, improvements, total_score')
            ->where('submission_id', $submissionId)
            ->get()
            ->getResultArray();
    }

    public function getRawPublishedByEvent(int $eventId): array
    {
        return $this->db->table($this->table)->where('event_id', $eventId)->get()->getResultArray();
    }

    public function getCalculationsForEventManage(int $eventId): array
    {
        return $this->db->table('result_calculations rc')
            ->select('rc.*, ps.project_title, ps.anonymous_eval_code, ps.submission_code, t.team_name, u.name AS participant_name, c.name AS college_name')
            ->join('project_submissions ps', 'ps.id = rc.submission_id')
            ->join('teams t', 't.id = rc.team_id', 'left')
            ->join('users u', 'u.id = rc.user_id')
            ->join('colleges c', 'c.id = u.college_id', 'left')
            ->where('rc.event_id', $eventId)
            ->where('rc.round_id IS NULL', null, false)
            ->orderBy('rc.rank_position', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getRawOverallCalculationsByEvent(int $eventId): array
    {
        return $this->db->table('result_calculations')
            ->where('event_id', $eventId)
            ->where('round_id IS NULL', null, false)
            ->orderBy('rank_position', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getApprovalByEvent(int $eventId): ?array
    {
        $row = $this->db->table('result_approvals')
            ->where('event_id', $eventId)
            ->where('round_id IS NULL', null, false)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function getEvaluationLocksByEvent(int $eventId): array
    {
        return $this->db->table('judge_assignments ja')
            ->select('ja.*, u.name AS judge_name, ps.anonymous_eval_code, ps.project_title, r.round_name, ef.total_score, el.is_locked, el.reopen_reason')
            ->join('users u', 'u.id = ja.judge_user_id')
            ->join('project_submissions ps', 'ps.id = ja.submission_id')
            ->join('event_rounds r', 'r.id = ja.round_id')
            ->join('evaluation_feedback ef', 'ef.assignment_id = ja.id', 'left')
            ->join('evaluation_locks el', 'el.assignment_id = ja.id', 'left')
            ->where('ja.event_id', $eventId)
            ->orderBy('r.round_number', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getChangeLogsByEvent(int $eventId): array
    {
        return $this->db->table('result_change_logs rcl')
            ->select('rcl.*, u.name AS actor_name, ps.anonymous_eval_code')
            ->join('users u', 'u.id = rcl.changed_by')
            ->join('project_submissions ps', 'ps.id = rcl.submission_id', 'left')
            ->where('rcl.event_id', $eventId)
            ->orderBy('rcl.created_at', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function reopenEvaluationAssignment(int $assignmentId, int $actorId, string $reason, string $now): void
    {
        $this->db->table('judge_assignments')->where('id', $assignmentId)->update(['assignment_status' => 'reopened']);
        $this->db->table('evaluation_locks')->where('assignment_id', $assignmentId)->update([
            'is_locked'     => 0,
            'reopened_by'   => $actorId,
            'reopen_reason' => $reason,
            'reopened_at'   => $now,
            'updated_at'    => $now,
        ]);
    }

    public function publishEventResults(int $eventId, array $calcs, int $actorId, string $remarks, string $now): void
    {
        $this->db->table($this->table)->where('event_id', $eventId)->delete();
        foreach ($calcs as $c) {
            $awardCat = match ((int) $c['rank_position']) {
                1       => 'first',
                2       => 'second',
                3       => 'third',
                default => 'participant',
            };

            $roundRows = $this->db->table('result_calculations')
                ->where(['event_id' => $eventId, 'submission_id' => $c['submission_id']])
                ->where('round_id IS NOT NULL', null, false)
                ->get()
                ->getResultArray();

            $this->db->table($this->table)->insert([
                'event_id'             => $eventId,
                'submission_id'        => $c['submission_id'],
                'team_id'              => $c['team_id'],
                'user_id'              => $c['user_id'],
                'final_score'          => $c['weighted_score'],
                'percentage'           => $c['percentage'],
                'final_rank'           => $c['rank_position'],
                'award_category'       => $awardCat,
                'round_breakdown_json' => json_encode($roundRows),
                'published_at'         => $now,
            ]);
        }

        $approval = $this->getApprovalByEvent($eventId);
        $appData  = [
            'approval_status' => 'published',
            'approved_by'     => $actorId,
            'approved_at'     => $now,
            'published_by'    => $actorId,
            'published_at'    => $now,
            'remarks'         => $remarks,
            'updated_at'      => $now,
        ];
        if ($approval) {
            $this->db->table('result_approvals')->where('id', $approval['id'])->update($appData);
        } else {
            $appData['event_id']   = $eventId;
            $appData['created_at'] = $now;
            $this->db->table('result_approvals')->insert($appData);
        }

        $this->db->table('events')->where('id', $eventId)->update([
            'status'               => 'results_published',
            'results_published_at' => $now,
            'marks_revealed'       => 1,
            'updated_at'           => $now,
        ]);
    }
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class JudgeAssignmentModel extends Model
{
    public const NOMINATION_OPTIONS = [
        'Best Innovation',
        'Best Technical Execution',
        'Best UI/UX',
        'Social Impact',
        'Most Scalable Solution',
    ];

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
        'is_shortlisted',
        'nomination_tag',
        'recusal_reason',
        'recused_at',
        'draft_saved_at',
        'pitch_notes',
        'ai_copilot_summary',
        'ai_generated_at',
        'assigned_at',
        'completed_at',
    ];

    public function getBlindAssignmentsForJudge(int $judgeUserId): array
    {
        // STRICT ANONYMITY: Never select participant name, team name, or college name!
        return $this->db->table($this->table . ' ja')
            ->select('ja.id, ja.event_id, ja.round_id, ja.submission_id, ja.assignment_status, ja.is_shortlisted, ja.nomination_tag, ja.recusal_reason, ja.draft_saved_at, ja.assigned_at, ja.completed_at, e.title AS event_title, r.round_number, r.round_name, r.end_date AS round_deadline, r.max_marks, ps.anonymous_eval_code, ps.project_title, ef.total_score')
            ->join('events e', 'e.id = ja.event_id')
            ->join('event_rounds r', 'r.id = ja.round_id')
            ->join('project_submissions ps', 'ps.id = ja.submission_id')
            ->join('evaluation_feedback ef', 'ef.assignment_id = ja.id', 'left')
            ->where('ja.judge_user_id', $judgeUserId)
            ->orderBy("CASE ja.assignment_status WHEN 'reopened' THEN 1 WHEN 'in_progress' THEN 2 WHEN 'assigned' THEN 3 WHEN 'submitted' THEN 4 ELSE 5 END", 'ASC', false)
            ->orderBy('ja.is_shortlisted', 'DESC')
            ->orderBy('r.round_number', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getBlindAssignmentDetail(int $assignmentId, int $judgeUserId): ?array
    {
        // STRICT ANONYMITY: Only blind project fields + assignment metadata
        $row = $this->db->table($this->table . ' ja')
            ->select('ja.id, ja.event_id, ja.round_id, ja.submission_id, ja.assignment_status, ja.is_shortlisted, ja.nomination_tag, ja.recusal_reason, ja.recused_at, ja.draft_saved_at, ja.pitch_notes, ja.ai_copilot_summary, ja.ai_generated_at, ja.assigned_at, ja.completed_at, e.title AS event_title, r.round_number, r.round_name, r.max_marks AS round_max_marks, r.rubric_id, ps.anonymous_eval_code, ps.project_title, ps.project_description, ps.problem_statement, ps.proposed_solution, ps.github_repo_url, ps.extra_repo_urls, ps.demo_video_url')
            ->join('events e', 'e.id = ja.event_id')
            ->join('event_rounds r', 'r.id = ja.round_id')
            ->join('project_submissions ps', 'ps.id = ja.submission_id')
            ->where(['ja.id' => $assignmentId, 'ja.judge_user_id' => $judgeUserId])
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    /**
     * Fetches ONLY anonymous lab booth / workstation codes (never team or participant names)
     * so live judges know which lab desk to visit during pitch rounds.
     */
    public function getAnonymizedLabLocations(int $assignmentId, int $judgeUserId): array
    {
        $sub = $this->db->table($this->table . ' ja')
            ->select('ps.event_id, ps.team_id, ps.user_id')
            ->join('project_submissions ps', 'ps.id = ja.submission_id')
            ->where(['ja.id' => $assignmentId, 'ja.judge_user_id' => $judgeUserId])
            ->get()
            ->getRowArray();

        if (! $sub) {
            return [];
        }

        $b = $this->db->table('laboratory_allocations la')
            ->select('l.name AS lab_name, l.room_code, l.floor, ls.seat_label, ls.system_code')
            ->join('laboratories l', 'l.id = la.laboratory_id')
            ->join('laboratory_seats ls', 'ls.id = la.seat_id')
            ->where('la.event_id', (int) $sub['event_id']);

        if (! empty($sub['team_id'])) {
            $b->where('la.team_id', (int) $sub['team_id']);
        } else {
            $b->where('la.user_id', (int) $sub['user_id']);
        }

        return $b->orderBy('ls.seat_label', 'ASC')->get()->getResultArray();
    }

    public function getAllWithDetails(int $limit = 80): array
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

    /**
     * Coordinator-only Conflict-of-Interest (COI) check: checks if a judge shares
     * the same college or organization as the team/submitter of a submission.
     */
    public function checkConflictOfInterest(int $judgeUserId, int $submissionId): ?string
    {
        $judge = $this->db->table('users u')
            ->select('u.college_id, jp.organization, c.name AS judge_college_name')
            ->join('judge_profiles jp', 'jp.user_id = u.id', 'left')
            ->join('colleges c', 'c.id = u.college_id', 'left')
            ->where('u.id', $judgeUserId)
            ->get()
            ->getRowArray();

        $sub = $this->db->table('project_submissions ps')
            ->select('ps.user_id, ps.team_id, u.college_id AS submitter_college_id, c.name AS submitter_college_name')
            ->join('users u', 'u.id = ps.user_id')
            ->join('colleges c', 'c.id = u.college_id', 'left')
            ->where('ps.id', $submissionId)
            ->get()
            ->getRowArray();

        if (! $judge || ! $sub) {
            return null;
        }

        $subCollegeIds = [];
        if (! empty($sub['submitter_college_id'])) {
            $subCollegeIds[] = (int) $sub['submitter_college_id'];
        }
        if (! empty($sub['team_id'])) {
            $memberCols = $this->db->table('team_members tm')
                ->select('u.college_id')
                ->join('users u', 'u.id = tm.user_id')
                ->where('tm.team_id', (int) $sub['team_id'])
                ->where('u.college_id IS NOT NULL', null, false)
                ->get()
                ->getResultArray();
            foreach ($memberCols as $mc) {
                $subCollegeIds[] = (int) $mc['college_id'];
            }
        }

        if (! empty($judge['college_id']) && in_array((int) $judge['college_id'], $subCollegeIds, true)) {
            return 'Same college conflict (' . ($judge['judge_college_name'] ?? 'Institution #' . $judge['college_id']) . ')';
        }

        if (! empty($judge['organization']) && ! empty($sub['submitter_college_name'])) {
            $org  = strtolower(trim((string) $judge['organization']));
            $scol = strtolower(trim((string) $sub['submitter_college_name']));
            if (strlen($org) >= 4 && (str_contains($scol, $org) || str_contains($org, $scol))) {
                return 'Organization matches participant college (' . $sub['submitter_college_name'] . ')';
            }
        }

        return null;
    }

    /**
     * Builds Multi-Judge Score Variance & Calibration Monitor rows for coordinators.
     */
    public function getCalibrationMonitor(int $eventId = 0): array
    {
        $b = $this->db->table($this->table . ' ja')
            ->select('ja.id AS assignment_id, ja.event_id, ja.round_id, ja.submission_id, ja.assignment_status, ja.is_shortlisted, ja.nomination_tag, ja.recusal_reason, u.name AS judge_name, ps.anonymous_eval_code, ps.project_title, e.title AS event_title, r.round_name, r.max_marks, ef.total_score')
            ->join('users u', 'u.id = ja.judge_user_id')
            ->join('project_submissions ps', 'ps.id = ja.submission_id')
            ->join('events e', 'e.id = ja.event_id')
            ->join('event_rounds r', 'r.id = ja.round_id')
            ->join('evaluation_feedback ef', 'ef.assignment_id = ja.id', 'left');

        if ($eventId > 0) {
            $b->where('ja.event_id', $eventId);
        }

        $rows    = $b->orderBy('r.round_number', 'ASC')->orderBy('ps.id', 'ASC')->get()->getResultArray();
        $grouped = [];

        foreach ($rows as $r) {
            $key = $r['round_id'] . '_' . $r['submission_id'];
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'event_id'            => (int) $r['event_id'],
                    'event_title'         => $r['event_title'],
                    'round_id'            => (int) $r['round_id'],
                    'round_name'          => $r['round_name'],
                    'submission_id'       => (int) $r['submission_id'],
                    'anonymous_eval_code' => $r['anonymous_eval_code'],
                    'project_title'       => $r['project_title'],
                    'max_marks'           => max(1.0, (float) $r['max_marks']),
                    'submitted_scores'    => [],
                    'judges'              => [],
                    'shortlist_count'     => 0,
                    'nominations'         => [],
                    'recused_count'       => 0,
                ];
            }

            $isSub = $r['assignment_status'] === 'submitted' && $r['total_score'] !== null;
            if ($isSub) {
                $grouped[$key]['submitted_scores'][] = (float) $r['total_score'];
            }
            if ((int) ($r['is_shortlisted'] ?? 0) === 1) {
                $grouped[$key]['shortlist_count']++;
            }
            if (! empty($r['nomination_tag'])) {
                $grouped[$key]['nominations'][] = $r['nomination_tag'];
            }
            if ($r['assignment_status'] === 'recused') {
                $grouped[$key]['recused_count']++;
            }

            $grouped[$key]['judges'][] = [
                'assignment_id'  => (int) $r['assignment_id'],
                'judge_name'     => $r['judge_name'],
                'status'         => $r['assignment_status'],
                'total_score'    => $r['total_score'] !== null ? (float) $r['total_score'] : null,
                'nomination_tag' => $r['nomination_tag'],
                'recusal_reason' => $r['recusal_reason'],
            ];
        }

        foreach ($grouped as &$g) {
            $scores            = $g['submitted_scores'];
            $cnt               = count($scores);
            $g['judges_total'] = count($g['judges']);
            $g['judges_done']  = $cnt;
            $g['min_score']    = $cnt > 0 ? min($scores) : null;
            $g['max_score']    = $cnt > 0 ? max($scores) : null;
            $g['avg_score']    = $cnt > 0 ? round(array_sum($scores) / $cnt, 2) : null;
            $g['spread']       = $cnt >= 2 ? round(max($scores) - min($scores), 2) : 0.0;
            $g['spread_pct']   = $cnt >= 2 ? round(($g['spread'] / $g['max_marks']) * 100, 1) : 0.0;
            $g['needs_review'] = ($cnt >= 2 && $g['spread_pct'] >= 20.0) || $g['recused_count'] > 0;
            $g['nominations']  = array_values(array_unique($g['nominations']));
        }
        unset($g);

        $list = array_values($grouped);
        usort($list, static function ($a, $b) {
            if ($a['needs_review'] !== $b['needs_review']) {
                return $b['needs_review'] <=> $a['needs_review'];
            }
            return $b['spread_pct'] <=> $a['spread_pct'];
        });

        return $list;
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

    public function saveDraftEvaluation(int $assignmentId, array $scoreRows, array $fbPayload, array $metaUpdates, string $now): void
    {
        $this->db->transStart();

        $this->db->table('evaluation_scores')->where('assignment_id', $assignmentId)->delete();
        if ($scoreRows !== []) {
            $this->db->table('evaluation_scores')->insertBatch($scoreRows);
        }

        $existingFb = $this->getFeedbackByAssignment($assignmentId);
        if ($existingFb) {
            $this->db->table('evaluation_feedback')->where('id', $existingFb['id'])->update($fbPayload);
        } else {
            $fbPayload['created_at'] = $now;
            $this->db->table('evaluation_feedback')->insert($fbPayload);
        }

        $this->db->table($this->table)->where('id', $assignmentId)->update(array_merge($metaUpdates, [
            'assignment_status' => 'in_progress',
            'draft_saved_at'    => $now,
        ]));

        $this->db->transComplete();
    }

    public function submitAndLockEvaluation(int $assignmentId, array $scoreRows, array $fbPayload, ?array $existingLock, string $now, array $metaUpdates = []): void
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

        $this->db->table($this->table)->where('id', $assignmentId)->update(array_merge($metaUpdates, [
            'assignment_status' => 'submitted',
            'completed_at'      => $now,
        ]));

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

    public function recuseAssignment(int $assignmentId, string $reason, string $now): void
    {
        $this->db->transStart();
        $this->db->table('evaluation_scores')->where('assignment_id', $assignmentId)->delete();
        $this->db->table('evaluation_feedback')->where('assignment_id', $assignmentId)->delete();
        $this->db->table($this->table)->where('id', $assignmentId)->update([
            'assignment_status' => 'recused',
            'recusal_reason'    => $reason,
            'recused_at'        => $now,
            'is_shortlisted'    => 0,
            'nomination_tag'    => null,
        ]);
        $this->db->transComplete();
    }

    /**
     * Groups judge assignments by submission_id for inline oversight inside Submissions & Workflow Pipeline.
     *
     * @param list<int> $submissionIds
     * @return array<int, list<array>>
     */
    public function getAssignmentsBySubmissionIds(array $submissionIds): array
    {
        $submissionIds = array_values(array_unique(array_filter(array_map('intval', $submissionIds))));
        if ($submissionIds === []) {
            return [];
        }

        $rows = $this->db->table($this->table . ' ja')
            ->select('ja.id, ja.submission_id, ja.judge_user_id, ja.assignment_status, ja.is_shortlisted, ja.nomination_tag, ja.assigned_at, ja.completed_at, u.name AS judge_name, u.username AS judge_username, ef.total_score, r.max_marks')
            ->join('users u', 'u.id = ja.judge_user_id')
            ->join('event_rounds r', 'r.id = ja.round_id')
            ->join('evaluation_feedback ef', 'ef.assignment_id = ja.id', 'left')
            ->whereIn('ja.submission_id', $submissionIds)
            ->orderBy('ja.assigned_at', 'ASC')
            ->get()
            ->getResultArray();

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int) $row['submission_id']][] = $row;
        }

        return $grouped;
    }

    /**
     * Fetches assignment detail along with lock and submission code for safe reassignment/unassignment.
     */
    public function findWithLockAndSubmission(int $assignmentId): ?array
    {
        $row = $this->db->table($this->table . ' ja')
            ->select('ja.*, ps.anonymous_eval_code, ps.submission_code, u.name AS judge_name, el.is_locked')
            ->join('project_submissions ps', 'ps.id = ja.submission_id')
            ->join('users u', 'u.id = ja.judge_user_id')
            ->join('evaluation_locks el', 'el.assignment_id = ja.id', 'left')
            ->where('ja.id', $assignmentId)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }
}

<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class ResultCalculationService
{
    protected BaseConnection $db;
    protected AuditService $audit;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db    = $db ?? Database::connect();
        $this->audit = new AuditService($this->db);
    }

    public function calculateForEvent(int $eventId, int $actorUserId): array
    {
        $event = $this->db->table('events')->where('id', $eventId)->get()->getRowArray();
        if (! $event) {
            return ['ok' => false, 'message' => 'Event not found.'];
        }

        $settings = $this->db->table('event_settings')->where('event_id', $eventId)->get()->getRowArray();
        $method   = $settings['score_aggregation_method'] ?? 'weighted_average';
        $tieRule  = $settings['tie_breaker_rule'] ?? 'final_round_score';

        $rounds = $this->db->table('event_rounds')
            ->where('event_id', $eventId)
            ->orderBy('round_number', 'ASC')
            ->get()
            ->getResultArray();

        if ($rounds === []) {
            return ['ok' => false, 'message' => 'No rounds configured for this event.'];
        }

        $submissions = $this->db->table('project_submissions ps')
            ->select('ps.*, r.round_number, r.max_marks, r.weightage, r.is_final_round')
            ->join('event_rounds r', 'r.id = ps.round_id')
            ->where('ps.event_id', $eventId)
            ->get()
            ->getResultArray();

        if ($submissions === []) {
            return ['ok' => false, 'message' => 'No project submissions found for this event.'];
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transStart();

        // Clear previous un-published calculations for this event
        $this->db->table('result_calculations')->where('event_id', $eventId)->delete();

        // Group submissions by team_id (if team event) or user_id
        $entities = [];
        foreach ($submissions as $sub) {
            $entityKey = ! empty($sub['team_id']) ? ('T_' . $sub['team_id']) : ('U_' . $sub['user_id']);
            if (! isset($entities[$entityKey])) {
                $entities[$entityKey] = [
                    'latest_submission_id' => (int) $sub['id'],
                    'team_id'              => $sub['team_id'] ? (int) $sub['team_id'] : null,
                    'user_id'              => (int) $sub['user_id'],
                    'earliest_submit'      => $sub['submitted_at'] ?? $sub['created_at'],
                    'round_scores'         => [],
                    'final_round_score'    => 0.0,
                    'judges_total'         => 0,
                ];
            }
            if ($sub['is_final_round']) {
                $entities[$entityKey]['latest_submission_id'] = (int) $sub['id'];
            }

            // Compute average score across submitted judge evaluations for this submission
            $feedbacks = $this->db->table('evaluation_feedback ef')
                ->join('judge_assignments ja', 'ja.id = ef.assignment_id')
                ->where('ef.submission_id', $sub['id'])
                ->where('ja.assignment_status', 'submitted')
                ->get()
                ->getResultArray();

            $judgeCount = count($feedbacks);
            $avgRound   = 0.0;
            if ($judgeCount > 0) {
                $sum      = array_sum(array_map(static fn ($f) => (float) $f['total_score'], $feedbacks));
                $avgRound = $sum / $judgeCount;
            }

            $maxRoundMarks = max(1.0, (float) $sub['max_marks']);
            $roundPct      = ($avgRound / $maxRoundMarks) * 100.0;

            $entities[$entityKey]['round_scores'][(int) $sub['round_id']] = [
                'round_id'     => (int) $sub['round_id'],
                'round_number' => (int) $sub['round_number'],
                'avg_score'    => round($avgRound, 2),
                'max_marks'    => $maxRoundMarks,
                'weightage'    => (float) $sub['weightage'],
                'pct'          => round($roundPct, 2),
                'judges_count' => $judgeCount,
                'is_final'     => (int) $sub['is_final_round'],
            ];
            $entities[$entityKey]['judges_total'] += $judgeCount;

            if ((int) $sub['is_final_round'] === 1) {
                $entities[$entityKey]['final_round_score'] = $avgRound;
            }

            // Store per-round row in result_calculations
            $this->db->table('result_calculations')->insert([
                'event_id'           => $eventId,
                'round_id'           => (int) $sub['round_id'],
                'submission_id'      => (int) $sub['id'],
                'team_id'            => $sub['team_id'] ? (int) $sub['team_id'] : null,
                'user_id'            => (int) $sub['user_id'],
                'judges_count'       => $judgeCount,
                'raw_total'          => round($avgRound, 2),
                'weighted_score'     => round(($roundPct * (float) $sub['weightage']) / 100.0, 2),
                'max_possible_score' => $maxRoundMarks,
                'percentage'         => round($roundPct, 2),
                'rank_position'      => 0,
                'is_qualified'       => 1,
                'calculated_by'      => $actorUserId,
                'calculated_at'      => $now,
            ]);
        }

        // Compute overall final scores per team/participant
        $overallRows = [];
        $totalWeight = array_sum(array_map(static fn ($r) => (float) $r['weightage'], $rounds));
        $totalMax    = array_sum(array_map(static fn ($r) => (float) $r['max_marks'], $rounds));
        $totalRounds = count($rounds);

        foreach ($entities as $key => $ent) {
            $rawSum       = 0.0;
            $weightedSum  = 0.0;
            $pctSum       = 0.0;

            foreach ($ent['round_scores'] as $rs) {
                $rawSum      += $rs['avg_score'];
                $pctSum      += $rs['pct'];
                $weightedSum += ($rs['pct'] * $rs['weightage']) / 100.0;
            }

            if ($method === 'sum') {
                $finalScore = $rawSum;
                $finalPct   = $totalMax > 0 ? ($rawSum / $totalMax) * 100.0 : 0.0;
                $maxPos     = $totalMax;
            } elseif ($method === 'average') {
                // Divide across all configured rounds so skipping rounds cannot artificially inflate averages
                $denom      = max(1, $totalRounds);
                $finalScore = $rawSum / $denom;
                $finalPct   = $pctSum / $denom;
                $maxPos     = 100.0;
            } else { // weighted_average
                $normFactor = $totalWeight > 0 ? (100.0 / $totalWeight) : 1.0;
                $finalScore = $weightedSum * $normFactor;
                $finalPct   = $finalScore;
                $maxPos     = 100.0;
            }

            $overallRows[] = [
                'submission_id'      => $ent['latest_submission_id'],
                'team_id'            => $ent['team_id'],
                'user_id'            => $ent['user_id'],
                'judges_count'       => $ent['judges_total'],
                'raw_total'          => round($rawSum, 2),
                'weighted_score'     => round($finalScore, 2),
                'max_possible_score' => round($maxPos, 2),
                'percentage'         => round($finalPct, 2),
                'final_round_score'  => $ent['final_round_score'],
                'earliest_submit'    => $ent['earliest_submit'],
            ];
        }

        // Sort with configured tie-breaker
        usort($overallRows, static function ($a, $b) use ($tieRule) {
            if (abs($b['weighted_score'] - $a['weighted_score']) > 0.001) {
                return $b['weighted_score'] <=> $a['weighted_score'];
            }
            if ($tieRule === 'final_round_score' && abs($b['final_round_score'] - $a['final_round_score']) > 0.001) {
                return $b['final_round_score'] <=> $a['final_round_score'];
            }
            if ($tieRule === 'earliest_submission') {
                return strcmp((string) $a['earliest_submit'], (string) $b['earliest_submit']);
            }
            return 0;
        });

        $rank     = 0;
        $prevRow  = null;
        $tieGroup = 0;

        foreach ($overallRows as $idx => $row) {
            $isTie = false;
            if ($prevRow !== null && abs($row['weighted_score'] - $prevRow['weighted_score']) <= 0.001) {
                if ($tieRule === 'manual') {
                    $isTie = true;
                } elseif ($tieRule === 'final_round_score') {
                    $isTie = abs($row['final_round_score'] - $prevRow['final_round_score']) <= 0.001;
                } elseif ($tieRule === 'earliest_submission') {
                    $isTie = strcmp((string) $row['earliest_submit'], (string) $prevRow['earliest_submit']) === 0;
                }
            }

            if (! $isTie) {
                $rank = $idx + 1;
            } else {
                $tieGroup++;
            }
            $prevRow = $row;

            $award = match ($rank) {
                1       => '1st Place',
                2       => '2nd Place',
                3       => '3rd Place',
                default => 'Participant',
            };

            $this->db->table('result_calculations')->insert([
                'event_id'           => $eventId,
                'round_id'           => null, // Overall Final Result
                'submission_id'      => $row['submission_id'],
                'team_id'            => $row['team_id'],
                'user_id'            => $row['user_id'],
                'judges_count'       => $row['judges_count'],
                'raw_total'          => $row['raw_total'],
                'weighted_score'     => $row['weighted_score'],
                'max_possible_score' => $row['max_possible_score'],
                'percentage'         => $row['percentage'],
                'rank_position'      => $rank,
                'tie_group'          => $isTie ? $tieGroup : null,
                'award_title'        => $award,
                'is_qualified'       => 1,
                'calculated_by'      => $actorUserId,
                'calculated_at'      => $now,
            ]);
        }

        // Ensure pending approval record exists
        $approval = $this->db->table('result_approvals')->where('event_id', $eventId)->where('round_id IS NULL', null, false)->get()->getRowArray();
        if (! $approval) {
            $this->db->table('result_approvals')->insert([
                'event_id'        => $eventId,
                'round_id'        => null,
                'approval_status' => 'pending',
                'created_at'      => $now,
                'updated_at'      => $now,
            ]);
        }

        $this->audit->logResultChange($eventId, null, null, null, null, 'result_recalculate', null, null, 'Automated backend result calculation executed (' . $method . ')', $actorUserId);

        $this->db->transComplete();
        if (! $this->db->transStatus()) {
            return ['ok' => false, 'count' => 0, 'message' => 'Failed to persist calculated rankings due to a database transaction error.'];
        }

        return ['ok' => true, 'count' => count($overallRows), 'message' => 'Calculated rankings for ' . count($overallRows) . ' entries using ' . $method . '.'];
    }
}

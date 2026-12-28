<?php

namespace Tests\Unit;

use App\Models\CertificateModel;
use App\Models\CoreCommitteeModel;
use App\Services\CustomReportService;
use App\Services\ResultCalculationService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * Unit tests verifying mathematical calculations, tie-breaker ranking rules,
 * SLA timeliness boundary conditions, and mapping helpers across OUTPLAY.
 */
final class BusinessCalculationsUnitTest extends CIUnitTestCase
{
    /** @var array<string, list<int>> */
    private array $cleanup = [
        'colleges' => [],
        'users'    => [],
        'events'   => [],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureTestSchema();
    }

    private function ensureTestSchema(): void
    {
        try {
            $db = Database::connect();
            $db->initialize();
            $hasCols = $db->tableExists('colleges') && $db->query("SHOW COLUMNS FROM colleges LIKE 'deleted_at'")->getNumRows() > 0;
            $hasSeed = $db->tableExists('roles') && $db->tableExists('report_formats') && $db->table('roles')->countAllResults() >= 6;
            if (! $hasCols || ! $hasSeed) {
                $db->query('SET FOREIGN_KEY_CHECKS=0');
                foreach ($db->listTables() as $tbl) {
                    $db->query("DROP TABLE IF EXISTS `{$tbl}`");
                }
                $db->query('SET FOREIGN_KEY_CHECKS=1');
                $db->resetDataCache();
                \Config\Services::migrations(null, $db, false)->setNamespace('App')->latest('tests');
                \Config\Database::seeder('tests')->call(\App\Database\Seeds\DatabaseSeeder::class);
            }
        } catch (\Throwable $e) {
            // Skip cleanly in tests needing DB if MySQL is unreachable
        }
    }

    protected function tearDown(): void
    {
        try {
            $db = Database::connect();
            if ($this->cleanup['events'] !== []) {
                $eids = $this->cleanup['events'];
                $db->table('result_change_logs')->whereIn('event_id', $eids)->delete();
                $db->table('result_approvals')->whereIn('event_id', $eids)->delete();
                $db->table('result_calculations')->whereIn('event_id', $eids)->delete();
                $db->table('published_results')->whereIn('event_id', $eids)->delete();
                $subs = array_column($db->table('project_submissions')->select('id')->whereIn('event_id', $eids)->get()->getResultArray(), 'id');
                if ($subs !== []) {
                    $db->table('evaluation_feedback')->whereIn('submission_id', $subs)->delete();
                    $db->table('evaluation_scores')->whereIn('submission_id', $subs)->delete();
                }
                $assigns = array_column($db->table('judge_assignments')->select('id')->whereIn('event_id', $eids)->get()->getResultArray(), 'id');
                if ($assigns !== []) {
                    $db->table('evaluation_locks')->whereIn('assignment_id', $assigns)->delete();
                }
                $db->table('judge_assignments')->whereIn('event_id', $eids)->delete();
                $db->table('project_submissions')->whereIn('event_id', $eids)->delete();
                $db->table('event_rounds')->whereIn('event_id', $eids)->delete();
                $db->table('event_settings')->whereIn('event_id', $eids)->delete();
                $db->table('core_tasks')->whereIn('event_id', $eids)->delete();
                $db->table('core_members')->whereIn('event_id', $eids)->delete();
                $db->table('events')->whereIn('id', $eids)->delete();
            }
            if ($this->cleanup['users'] !== []) {
                $db->table('audit_logs')->whereIn('user_id', $this->cleanup['users'])->delete();
                $db->table('users')->whereIn('id', $this->cleanup['users'])->delete();
            }
            if ($this->cleanup['colleges'] !== []) {
                $db->table('colleges')->whereIn('id', $this->cleanup['colleges'])->delete();
            }
        } catch (\Throwable $e) {
            // ignore
        }
        parent::tearDown();
    }

    private function seedTwoRoundScoringFixture(\CodeIgniter\Database\BaseConnection $db, string $method, string $tieRule): array
    {
        $now    = date('Y-m-d H:i:s');
        $suffix = time() . '_' . random_int(100, 999);

        $db->table('colleges')->insert(['name' => "Math Test College {$suffix}", 'code' => "MTC{$suffix}", 'created_at' => $now, 'updated_at' => $now]);
        $colId = (int) $db->insertID();
        $this->cleanup['colleges'][] = $colId;

        $roles = [];
        foreach ($db->table('roles')->get()->getResultArray() as $r) {
            $roles[$r['name']] = (int) $r['id'];
        }

        $mkUser = function (string $role, string $tag) use ($db, $roles, $colId, $now, $suffix): int {
            $db->table('users')->insert([
                'role_id'           => $roles[$role],
                'college_id'        => $colId,
                'name'              => "Logic {$tag} {$suffix}",
                'email'             => "logic_{$tag}_{$suffix}@example.test",
                'username'          => "logic_{$tag}_{$suffix}",
                'password_hash'     => password_hash('Pass@12345', PASSWORD_BCRYPT),
                'is_active'         => 1,
                'email_verified_at' => $now,
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
            $uid = (int) $db->insertID();
            $this->cleanup['users'][] = $uid;
            return $uid;
        };

        $adminId = $mkUser('teacher', 'admin');
        $judge1  = $mkUser('judge', 'j1');
        $judge2  = $mkUser('judge', 'j2');
        $s1      = $mkUser('student', 's1');
        $s2      = $mkUser('student', 's2');
        $s3      = $mkUser('student', 's3');

        $db->table('events')->insert([
            'college_id'            => $colId,
            'created_by'            => $adminId,
            'title'                 => "Calculation Event {$suffix}",
            'slug'                  => "calc-ev-{$suffix}",
            'description'           => 'Weighted and tie logic test event',
            'event_type'            => 'hackathon',
            'venue'                 => 'Auditorium',
            'start_date'            => date('Y-m-d H:i:s', strtotime('-1 hour')),
            'end_date'              => date('Y-m-d H:i:s', strtotime('+2 days')),
            'registration_start'    => date('Y-m-d H:i:s', strtotime('-2 days')),
            'registration_deadline' => date('Y-m-d H:i:s', strtotime('+1 day')),
            'max_participants'      => 50,
            'total_rounds'          => 2,
            'status'                => 'evaluation',
            'approval_status'       => 'approved',
            'created_at'            => $now,
            'updated_at'            => $now,
        ]);
        $eventId = (int) $db->insertID();
        $this->cleanup['events'][] = $eventId;

        $db->table('event_settings')->insert([
            'event_id'                 => $eventId,
            'score_aggregation_method' => $method,
            'tie_breaker_rule'         => $tieRule,
            'updated_at'               => $now,
        ]);

        // Round 1: max 50, weight 40
        $db->table('event_rounds')->insert([
            'event_id' => $eventId, 'round_number' => 1, 'round_name' => 'R1',
            'start_date' => $now, 'end_date' => $now, 'max_marks' => 50, 'weightage' => 40,
            'is_final_round' => 0, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $r1 = (int) $db->insertID();

        // Round 2 (Final): max 100, weight 60
        $db->table('event_rounds')->insert([
            'event_id' => $eventId, 'round_number' => 2, 'round_name' => 'R2 Final',
            'start_date' => $now, 'end_date' => $now, 'max_marks' => 100, 'weightage' => 60,
            'is_final_round' => 1, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $r2 = (int) $db->insertID();

        return compact('eventId', 'adminId', 'judge1', 'judge2', 's1', 's2', 's3', 'r1', 'r2', 'now', 'suffix');
    }

    private function addScoredSubmission(\CodeIgniter\Database\BaseConnection $db, int $eventId, int $roundId, int $userId, int $assignedBy, string $code, array $judgeScores, string $submittedAt, array $recusedScores = []): int
    {
        $now = date('Y-m-d H:i:s');
        $db->table('project_submissions')->insert([
            'submission_code'     => $code,
            'anonymous_eval_code' => 'ANON-' . $code,
            'event_id'            => $eventId,
            'round_id'            => $roundId,
            'user_id'             => $userId,
            'project_title'       => 'Project ' . $code,
            'project_description' => 'Project calculation validation fixture',
            'github_repo_url'     => 'https://github.com/example/' . strtolower($code),
            'status'              => 'submitted',
            'president_verification_status' => 'forwarded_to_judge',
            'submitted_at'        => $submittedAt,
            'created_at'          => $now,
            'updated_at'          => $now,
        ]);
        $subId = (int) $db->insertID();

        foreach ($judgeScores as $jid => $score) {
            $db->table('judge_assignments')->insert([
                'event_id' => $eventId, 'round_id' => $roundId, 'judge_user_id' => $jid, 'submission_id' => $subId,
                'assigned_by' => $assignedBy, 'assignment_status' => 'submitted', 'assigned_at' => $now, 'completed_at' => $now,
            ]);
            $aid = (int) $db->insertID();
            $db->table('evaluation_feedback')->insert([
                'assignment_id' => $aid, 'submission_id' => $subId, 'round_id' => $roundId, 'judge_user_id' => $jid,
                'total_score' => $score, 'submitted_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // Recused / draft evaluations must NEVER be averaged into final score
        foreach ($recusedScores as $row) {
            $db->table('judge_assignments')->insert([
                'event_id' => $eventId, 'round_id' => $roundId, 'judge_user_id' => $row['judge_id'], 'submission_id' => $subId,
                'assigned_by' => $assignedBy, 'assignment_status' => $row['status'], 'assigned_at' => $now,
            ]);
            $aid = (int) $db->insertID();
            $db->table('evaluation_feedback')->insert([
                'assignment_id' => $aid, 'submission_id' => $subId, 'round_id' => $roundId, 'judge_user_id' => $row['judge_id'],
                'total_score' => $row['score'], 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        return $subId;
    }

    public function testWeightedAverageCalculationTieBreakingAndRecusedExclusion(): void
    {
        try {
            $db = Database::connect();
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $fx = $this->seedTwoRoundScoringFixture($db, 'weighted_average', 'final_round_score');

        // Student 1: R1 avg (40+50)/2 = 45/50 = 90% (*0.4 = 36), R2 = 80/100 = 80% (*0.6 = 48) => Total = 84.00
        // Also attach a recused/in_progress score of 10.0 to ensure non-submitted assignments are excluded!
        $this->addScoredSubmission($db, $fx['eventId'], $fx['r1'], $fx['s1'], $fx['adminId'], 'S1R1_' . $fx['suffix'], [$fx['judge1'] => 40, $fx['judge2'] => 50], '2026-12-20 10:00:00');
        $this->addScoredSubmission($db, $fx['eventId'], $fx['r2'], $fx['s1'], $fx['adminId'], 'S1R2_' . $fx['suffix'], [$fx['judge1'] => 80], '2026-12-20 12:00:00', [['judge_id' => $fx['judge2'], 'status' => 'recused', 'score' => 10]]);

        // Student 2: R1 = 30/50 = 60% (*0.4 = 24), R2 = 100/100 = 100% (*0.6 = 60) => Total = 84.00 (tied primary, HIGHER final round score!)
        $this->addScoredSubmission($db, $fx['eventId'], $fx['r1'], $fx['s2'], $fx['adminId'], 'S2R1_' . $fx['suffix'], [$fx['judge1'] => 30], '2026-12-20 11:00:00');
        $this->addScoredSubmission($db, $fx['eventId'], $fx['r2'], $fx['s2'], $fx['adminId'], 'S2R2_' . $fx['suffix'], [$fx['judge1'] => 100], '2026-12-20 13:00:00');

        // Student 3: R1 = 30/50 = 60% (*0.4 = 24), R2 = 100/100 = 100% (*0.6 = 60) => Total = 84.00 & Final = 100 (TRUE TIE with Student 2!)
        $this->addScoredSubmission($db, $fx['eventId'], $fx['r1'], $fx['s3'], $fx['adminId'], 'S3R1_' . $fx['suffix'], [$fx['judge1'] => 30], '2026-12-20 11:30:00');
        $this->addScoredSubmission($db, $fx['eventId'], $fx['r2'], $fx['s3'], $fx['adminId'], 'S3R2_' . $fx['suffix'], [$fx['judge1'] => 100], '2026-12-20 13:30:00');

        $svc = new ResultCalculationService($db);
        $res = $svc->calculateForEvent($fx['eventId'], $fx['adminId']);
        $this->assertTrue($res['ok']);

        $overall = $db->table('result_calculations')
            ->where('event_id', $fx['eventId'])
            ->where('round_id IS NULL', null, false)
            ->orderBy('rank_position', 'ASC')
            ->orderBy('user_id', 'ASC')
            ->get()->getResultArray();

        $this->assertCount(3, $overall);
        // S2 and S3 tie for Rank 1 (84.00 weighted AND 100 final round), S1 gets Rank 3 (84.00 weighted, 80 final round)
        $byUser = [];
        foreach ($overall as $row) {
            $byUser[(int) $row['user_id']] = $row;
        }
        $this->assertEqualsWithDelta(84.0, (float) $byUser[$fx['s2']]['weighted_score'], 0.01);
        $this->assertEquals(1, (int) $byUser[$fx['s2']]['rank_position']);
        $this->assertEquals(1, (int) $byUser[$fx['s3']]['rank_position']);
        $this->assertNotNull($byUser[$fx['s3']]['tie_group']);
        $this->assertEquals(3, (int) $byUser[$fx['s1']]['rank_position']);
        $this->assertEquals(3, (int) $byUser[$fx['s1']]['judges_count']); // recused judge excluded
    }

    public function testAverageAggregationDividesByConfiguredRoundsSoSkippedRoundsCannotInflateScore(): void
    {
        try {
            $db = Database::connect();
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $fx = $this->seedTwoRoundScoringFixture($db, 'average', 'manual');

        // Student 1 submits ONLY R1 with 45/50 (90%) and skips R2 => average must divide by 2 total rounds -> pct = 45.0%, raw_avg = 22.5
        $this->addScoredSubmission($db, $fx['eventId'], $fx['r1'], $fx['s1'], $fx['adminId'], 'SKIP_S1R1_' . $fx['suffix'], [$fx['judge1'] => 45], '2026-12-20 09:00:00');

        // Student 2 completes BOTH R1 (40/50 = 80%) and R2 (80/100 = 80%) => pct = 80.0%, raw_avg = 60.0 -> MUST beat S1!
        $this->addScoredSubmission($db, $fx['eventId'], $fx['r1'], $fx['s2'], $fx['adminId'], 'FULL_S2R1_' . $fx['suffix'], [$fx['judge1'] => 40], '2026-12-20 09:30:00');
        $this->addScoredSubmission($db, $fx['eventId'], $fx['r2'], $fx['s2'], $fx['adminId'], 'FULL_S2R2_' . $fx['suffix'], [$fx['judge1'] => 80], '2026-12-20 10:30:00');

        $res = (new ResultCalculationService($db))->calculateForEvent($fx['eventId'], $fx['adminId']);
        $this->assertTrue($res['ok']);

        $overall = $db->table('result_calculations')
            ->where('event_id', $fx['eventId'])
            ->where('round_id IS NULL', null, false)
            ->get()->getResultArray();
        $byUser = [];
        foreach ($overall as $row) {
            $byUser[(int) $row['user_id']] = $row;
        }

        $this->assertEqualsWithDelta(60.0, (float) $byUser[$fx['s2']]['weighted_score'], 0.01);
        $this->assertEqualsWithDelta(80.0, (float) $byUser[$fx['s2']]['percentage'], 0.01);
        $this->assertSame(1, (int) $byUser[$fx['s2']]['rank_position']);

        $this->assertEqualsWithDelta(22.5, (float) $byUser[$fx['s1']]['weighted_score'], 0.01);
        $this->assertEqualsWithDelta(45.0, (float) $byUser[$fx['s1']]['percentage'], 0.01);
        $this->assertSame(2, (int) $byUser[$fx['s1']]['rank_position']);
    }

    public function testSumCalculationAndEmptyEdgeCases(): void
    {
        try {
            $db = Database::connect();
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $svc = new ResultCalculationService($db);
        $missing = $svc->calculateForEvent(99999999, 1);
        $this->assertFalse($missing['ok']);

        $fx = $this->seedTwoRoundScoringFixture($db, 'sum', 'earliest_submission');
        $emptySub = $svc->calculateForEvent($fx['eventId'], $fx['adminId']);
        $this->assertFalse($emptySub['ok']);

        // S1 & S2 get identical sum (40 + 50 = 90 / 150 = 60.0%), S2 submitted earlier
        $this->addScoredSubmission($db, $fx['eventId'], $fx['r1'], $fx['s1'], $fx['adminId'], 'SUM_S1R1_' . $fx['suffix'], [$fx['judge1'] => 40], '2026-12-20 12:00:00');
        $this->addScoredSubmission($db, $fx['eventId'], $fx['r2'], $fx['s1'], $fx['adminId'], 'SUM_S1R2_' . $fx['suffix'], [$fx['judge1'] => 50], '2026-12-20 12:30:00');

        $this->addScoredSubmission($db, $fx['eventId'], $fx['r1'], $fx['s2'], $fx['adminId'], 'SUM_S2R1_' . $fx['suffix'], [$fx['judge1'] => 40], '2026-12-20 08:00:00');
        $this->addScoredSubmission($db, $fx['eventId'], $fx['r2'], $fx['s2'], $fx['adminId'], 'SUM_S2R2_' . $fx['suffix'], [$fx['judge1'] => 50], '2026-12-20 09:00:00');

        $ok = $svc->calculateForEvent($fx['eventId'], $fx['adminId']);
        $this->assertTrue($ok['ok']);

        $rows = $db->table('result_calculations')
            ->where('event_id', $fx['eventId'])->where('round_id IS NULL', null, false)->get()->getResultArray();
        $byUser = [];
        foreach ($rows as $r) {
            $byUser[(int) $r['user_id']] = $r;
        }
        $this->assertEqualsWithDelta(90.0, (float) $byUser[$fx['s2']]['weighted_score'], 0.01);
        $this->assertEqualsWithDelta(60.0, (float) $byUser[$fx['s2']]['percentage'], 0.01);
        $this->assertEqualsWithDelta(150.0, (float) $byUser[$fx['s2']]['max_possible_score'], 0.01);
        $this->assertSame(1, (int) $byUser[$fx['s2']]['rank_position']); // earlier submitter wins tie
        $this->assertSame(2, (int) $byUser[$fx['s1']]['rank_position']);
    }

    public function testCoreTaskTimelinessBoundariesAndReportCertificateMappings(): void
    {
        $now = strtotime('2026-12-20 12:00:00');

        $onTime = CoreCommitteeModel::enrichTaskTimeliness([
            'status'       => 'completed',
            'due_at'       => '2026-12-20 12:00:00', // exact boundary <= due_at
            'completed_at' => '2026-12-20 12:00:00',
        ], $now);
        $this->assertSame('on_time', $onTime['timeliness_state']);
        $this->assertSame(0, $onTime['delay_hours']);

        $late = CoreCommitteeModel::enrichTaskTimeliness([
            'status'       => 'completed',
            'due_at'       => '2026-12-20 10:00:00',
            'completed_at' => '2026-12-20 12:30:00',
        ], $now);
        $this->assertSame('late', $late['timeliness_state']);
        $this->assertSame(3, $late['delay_hours']);

        $overdue = CoreCommitteeModel::enrichTaskTimeliness([
            'status' => 'pending',
            'due_at' => '2026-12-20 09:00:00',
        ], $now);
        $this->assertSame('overdue', $overdue['timeliness_state']);
        $this->assertSame(3, $overdue['delay_hours']);

        $dueSoon = CoreCommitteeModel::enrichTaskTimeliness([
            'status' => 'in_progress',
            'due_at' => '2026-12-20 20:00:00', // 8h remaining (<= 24h)
        ], $now);
        $this->assertSame('due_soon', $dueSoon['timeliness_state']);

        $onTrack = CoreCommitteeModel::enrichTaskTimeliness([
            'status' => 'pending',
            'due_at' => '2026-12-22 12:00:00', // 48h remaining (> 24h)
        ], $now);
        $this->assertSame('on_track', $onTrack['timeliness_state']);

        // Mapping consistency
        $this->assertSame('{{expense_summary}}', CustomReportService::mapHeadingToToken('Financial & Budget Statement'));
        $this->assertSame('{{core_tasks_summary}}', CustomReportService::mapHeadingToToken('Pre-Event Planning & Deadlines'));
        $this->assertSame('{{winners_table}}', CustomReportService::mapHeadingToToken('Final Winners & Prize Rank'));
        $this->assertSame('student_roll_no', CertificateModel::normalizeFieldKey('Student Roll No.'));
        $this->assertSame('Full Name', CertificateModel::humanizeKey('holder_name'));
    }
}

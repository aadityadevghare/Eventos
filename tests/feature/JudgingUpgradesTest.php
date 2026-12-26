<?php

namespace Tests\Feature;

use App\Filters\RoleFilter;
use App\Models\JudgeAssignmentModel;
use App\Services\AIProviderService;
use App\Services\JudgeCopilotService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/**
 * Automated verification for Judging Features 1-6:
 * - Blind AI Jury Copilot payload stripping & range clamping
 * - Judge route role protection & unauthenticated blocking
 * - Conflict-of-Interest detection (same college vs different college)
 * - Draft scoring vs Lock submission & Blind recusal
 * - Multi-Judge Score Variance & Calibration Monitor
 */
class JudgingUpgradesTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testJudgeCopilotServiceStrictBlindPayloadAndClamping(): void
    {
        $capturedPayload = '';

        $transport = static function (string $url, string $encodedPayload) use (&$capturedPayload): array {
            $capturedPayload = $encodedPayload;

            $aiJson = json_encode([
                'executive_summary'       => 'Solid edge-computing telemetry prototype using MQTT and TinyML.',
                'key_strengths'           => ['Clear sensor pipeline', 'Offline buffering support'],
                'technical_risks_or_gaps' => ['Missing benchmark latency under load'],
                'suggested_qa_questions'  => ['How do you reconcile MQTT packet loss on reconnect?'],
                'rubric_guidance'         => [
                    [
                        'criterion_id'  => 101,
                        'suggested_min' => -4,
                        'suggested_max' => 99,
                        'rationale'     => 'Strong architecture beyond rubric ceiling.',
                    ],
                ],
                'recommended_nomination' => 'Best Technical Execution',
            ]);

            return [
                'status' => 200,
                'body'   => json_encode([
                    'candidates' => [
                        ['content' => ['parts' => [['text' => $aiJson]]]],
                    ],
                ]),
            ];
        };

        $ai      = new AIProviderService(['provider' => 'gemini', 'gemini_key' => 'AIzaFakeTestKeyForUnitSpec123456'], $transport);
        $copilot = new JudgeCopilotService($ai);

        // Include decoy identity keys that MUST NEVER be sent to AI
        $blindAssignment = [
            'anonymous_eval_code' => 'ANON-TEST-007',
            'round_name'          => 'Semi-Final Round',
            'project_title'       => 'EdgeSense Telemetry',
            'project_description' => 'Low-power anomaly detector for campus microgrids.',
            'problem_statement'   => 'Cloud-only telemetry stalls during outages.',
            'proposed_solution'   => 'Local TinyML inference with MQTT store-and-forward.',
            'github_repo_url'     => 'https://github.com/example/edgesense',
            'extra_repo_urls'     => '',
            'team_name'           => 'SECRET_TEAM_OMEGA',
            'user_name'           => 'SECRET_STUDENT_ALICE',
            'email'               => 'secret_alice@college.edu',
            'college_name'        => 'SECRET_COLLEGE_XYZ',
        ];

        $criteria = [
            [
                'id'                => 101,
                'criterion_name'    => 'Technical Implementation',
                'max_marks'         => 20,
                'description'       => 'Code quality and engineering depth',
                'scoring_guideline' => '16-20 for production architecture',
            ],
        ];

        $res = $copilot->analyzeAnonymousSubmission($blindAssignment, $criteria, [
            ['file_type' => 'pitch_deck', 'version_number' => 2],
        ]);

        $this->assertTrue($res['ok']);
        $this->assertNotSame('', $capturedPayload);
        $this->assertStringNotContainsString('SECRET_TEAM_OMEGA', $capturedPayload);
        $this->assertStringNotContainsString('SECRET_STUDENT_ALICE', $capturedPayload);
        $this->assertStringNotContainsString('secret_alice@college.edu', $capturedPayload);
        $this->assertStringNotContainsString('SECRET_COLLEGE_XYZ', $capturedPayload);
        $this->assertStringContainsString('ANON-TEST-007', $capturedPayload);

        $guidance = $res['copilot']['rubric_guidance'][0] ?? null;
        $this->assertNotNull($guidance);
        $this->assertSame(0.0, (float) $guidance['suggested_min']);
        $this->assertSame(20.0, (float) $guidance['suggested_max']);
        $this->assertSame(10.0, (float) $guidance['suggested_mid']);
        $this->assertSame('Best Technical Execution', $res['copilot']['recommended_nomination']);
    }

    public function testJudgeUpgradeRoutesRequireJudgeAuthenticationAndRole(): void
    {
        session()->destroy();

        foreach (['/judge/evaluations', '/judge/evaluate/1'] as $route) {
            $result = $this->get($route);
            $this->assertTrue($result->isRedirect(), "Expected redirect for unauthenticated GET {$route}");
        }

        foreach (['/judge/evaluate/1/copilot', '/judge/evaluate/1/bookmark', '/judge/evaluate/1/recuse'] as $route) {
            $result = $this->post($route, [csrf_token() => csrf_hash()]);
            $this->assertTrue($result->isRedirect(), "Expected redirect for unauthenticated POST {$route}");
        }

        $filter = new RoleFilter();
        foreach (['student', 'teacher', 'president'] as $otherRole) {
            session()->set([
                'auth_logged_in'     => true,
                'auth_user_id'       => 888,
                'auth_role'          => $otherRole,
                'auth_last_activity' => time(),
            ]);
            $resp = $filter->before(service('request'), ['judge']);
            $this->assertNotNull($resp);
            $this->assertSame(403, $resp->getStatusCode());
        }
    }

    public function testJudgingWorkflowsCoIBlindQueriesDraftLockRecusalAndCalibration(): void
    {
        try {
            $db = Database::connect('default');
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable in test runner: ' . $e->getMessage());
            return;
        }

        $suffix = (string) time() . '_' . random_int(100, 999);
        $now    = date('Y-m-d H:i:s');

        $roleIds = [];
        foreach ($db->table('roles')->select('id, name')->get()->getResultArray() as $r) {
            $roleIds[$r['name']] = (int) $r['id'];
        }
        $this->assertArrayHasKey('judge', $roleIds);
        $this->assertArrayHasKey('student', $roleIds);
        $this->assertArrayHasKey('teacher', $roleIds);

        $created = [];

        try {
            // 1. Two colleges (same-college conflict vs clean external judge)
            $db->table('colleges')->insert([
                'name'       => "Alpha Tech Institute {$suffix}",
                'code'       => "ALP{$suffix}",
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $collegeA = (int) $db->insertID();
            $created['colleges'][] = $collegeA;

            $db->table('colleges')->insert([
                'name'       => "Beta Engineering College {$suffix}",
                'code'       => "BET{$suffix}",
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $collegeB = (int) $db->insertID();
            $created['colleges'][] = $collegeB;

            // 2. Teacher, Student (College A), Same-College Judge (College A), External Judge 1 & 2 (College B)
            $insertUser = static function (int $roleId, ?int $collegeId, string $name, string $tag) use ($db, $suffix, $now, &$created): int {
                $db->table('users')->insert([
                    'role_id'       => $roleId,
                    'college_id'    => $collegeId,
                    'name'          => $name,
                    'email'         => "test_{$tag}_{$suffix}@example.test",
                    'password_hash' => password_hash('SecretPass123!', PASSWORD_BCRYPT),
                    'is_active'     => 1,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);
                $id = (int) $db->insertID();
                $created['users'][] = $id;
                return $id;
            };

            $teacherId = $insertUser($roleIds['teacher'], $collegeA, "Coord {$suffix}", 'coord');
            $studentId = $insertUser($roleIds['student'], $collegeA, "Student Identity {$suffix}", 'stud');
            $judgeSame = $insertUser($roleIds['judge'], $collegeA, "Judge Alpha {$suffix}", 'jsame');
            $judgeExt1 = $insertUser($roleIds['judge'], $collegeB, "Judge Beta One {$suffix}", 'jext1');
            $judgeExt2 = $insertUser($roleIds['judge'], $collegeB, "Judge Beta Two {$suffix}", 'jext2');

            $db->table('judge_profiles')->insert([
                'user_id'      => $judgeSame,
                'organization' => "Alpha Tech Institute {$suffix}",
                'created_by'   => $teacherId,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
            $created['judge_profiles'][] = (int) $db->insertID();

            // 3. Rubric + 2 Criteria (max 100 total)
            $db->table('evaluation_rubrics')->insert([
                'title'      => "Judging Upgrade Rubric {$suffix}",
                'created_by' => $teacherId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $rubricId = (int) $db->insertID();
            $created['rubrics'][] = $rubricId;

            $db->table('rubric_criteria')->insert([
                'rubric_id'      => $rubricId,
                'criterion_name' => 'Innovation',
                'max_marks'      => 50,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
            $crit1 = (int) $db->insertID();

            $db->table('rubric_criteria')->insert([
                'rubric_id'      => $rubricId,
                'criterion_name' => 'Execution',
                'max_marks'      => 50,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
            $crit2 = (int) $db->insertID();

            // 4. Event + Round + Team + Submission
            $db->table('events')->insert([
                'college_id'          => $collegeA,
                'created_by'          => $teacherId,
                'title'               => "Judging Upgrade Hack {$suffix}",
                'slug'                => "judging-hack-{$suffix}",
                'description'         => 'Test event',
                'venue'               => 'Main Lab',
                'start_date'          => $now,
                'end_date'            => $now,
                'registration_start'  => $now,
                'registration_deadline' => $now,
                'status'              => 'evaluation',
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
            $eventId = (int) $db->insertID();
            $created['events'][] = $eventId;

            $db->table('event_rounds')->insert([
                'event_id'     => $eventId,
                'round_number' => 1,
                'round_name'   => 'Finals',
                'max_marks'    => 100,
                'rubric_id'    => $rubricId,
                'status'       => 'active',
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
            $roundId = (int) $db->insertID();
            $created['rounds'][] = $roundId;

            $db->table('teams')->insert([
                'event_id'       => $eventId,
                'team_code'      => "TM{$suffix}",
                'team_name'      => "Secret Team Name {$suffix}",
                'leader_user_id' => $studentId,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
            $teamId = (int) $db->insertID();
            $created['teams'][] = $teamId;

            $db->table('project_submissions')->insert([
                'submission_code'     => "SUB{$suffix}",
                'anonymous_eval_code' => "ANON{$suffix}",
                'event_id'            => $eventId,
                'round_id'            => $roundId,
                'team_id'             => $teamId,
                'user_id'             => $studentId,
                'project_title'       => 'Smart Energy Grid',
                'project_description' => 'Decentralized solar load balancer.',
                'github_repo_url'     => 'https://github.com/test/smart-grid',
                'status'              => 'submitted',
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
            $subId = (int) $db->insertID();
            $created['submissions'][] = $subId;

            $model = new JudgeAssignmentModel($db);

            // A) Conflict-of-interest check
            $coiSame = $model->checkConflictOfInterest($judgeSame, $subId);
            $this->assertNotNull($coiSame);
            $this->assertStringContainsString('conflict', strtolower($coiSame));
            $this->assertNull($model->checkConflictOfInterest($judgeExt1, $subId));

            // Create 3 assignments: Ext1 (for draft -> lock), Ext2 (for lock with high spread), Same (for recusal)
            $createAssign = static function (int $judgeId) use ($db, $eventId, $roundId, $subId, $teacherId, $now, &$created): int {
                $db->table('judge_assignments')->insert([
                    'event_id'          => $eventId,
                    'round_id'          => $roundId,
                    'judge_user_id'     => $judgeId,
                    'submission_id'     => $subId,
                    'assigned_by'       => $teacherId,
                    'assignment_status' => 'assigned',
                    'assigned_at'       => $now,
                ]);
                $id = (int) $db->insertID();
                $created['assignments'][] = $id;
                return $id;
            };

            $assign1   = $createAssign($judgeExt1);
            $assign2   = $createAssign($judgeExt2);
            $assignRec = $createAssign($judgeSame);

            // B) Strict blind detail check
            $detail = $model->getBlindAssignmentDetail($assign1, $judgeExt1);
            $this->assertNotNull($detail);
            $this->assertArrayNotHasKey('team_name', $detail);
            $this->assertArrayNotHasKey('user_name', $detail);
            $this->assertArrayNotHasKey('college_name', $detail);
            $this->assertArrayNotHasKey('email', $detail);
            $this->assertSame("ANON{$suffix}", $detail['anonymous_eval_code']);

            // C) Draft save keeps in_progress without lock
            $draftScores = [
                [
                    'assignment_id' => $assign1,
                    'event_id'      => $eventId,
                    'round_id'      => $roundId,
                    'submission_id' => $subId,
                    'judge_user_id' => $judgeExt1,
                    'criterion_id'  => $crit1,
                    'marks_awarded' => 45,
                    'max_marks'     => 50,
                    'remarks'       => 'Strong novel concept',
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ],
            ];
            $model->saveDraftEvaluation($assign1, $draftScores, [
                'assignment_id'    => $assign1,
                'submission_id'    => $subId,
                'round_id'         => $roundId,
                'judge_user_id'    => $judgeExt1,
                'overall_feedback' => 'Draft notes',
                'suggestions'      => '',
                'strengths'        => '',
                'improvements'     => '',
                'total_score'      => 45,
                'submitted_at'     => null,
                'updated_at'       => $now,
            ], [
                'is_shortlisted' => 1,
                'nomination_tag' => 'Best Innovation',
                'pitch_notes'    => 'Answered scalability Q&A clearly',
            ], $now);

            $afterDraft = $model->findForJudge($assign1, $judgeExt1);
            $this->assertSame('in_progress', $afterDraft['assignment_status']);
            $this->assertSame(1, (int) $afterDraft['is_shortlisted']);
            $this->assertSame('Best Innovation', $afterDraft['nomination_tag']);
            $this->assertNull($model->getLockByAssignment($assign1));

            // D) Blind recusal clears draft & marks recused
            $model->saveDraftEvaluation($assignRec, [
                [
                    'assignment_id' => $assignRec,
                    'event_id'      => $eventId,
                    'round_id'      => $roundId,
                    'submission_id' => $subId,
                    'judge_user_id' => $judgeSame,
                    'criterion_id'  => $crit1,
                    'marks_awarded' => 30,
                    'max_marks'     => 50,
                    'remarks'       => 'Temp',
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ],
            ], [
                'assignment_id' => $assignRec,
                'submission_id' => $subId,
                'round_id'      => $roundId,
                'judge_user_id' => $judgeSame,
                'total_score'   => 30,
                'updated_at'    => $now,
            ], ['is_shortlisted' => 1], $now);

            $model->recuseAssignment($assignRec, 'Recognized student from home institute', $now);
            $afterRec = $model->findForJudge($assignRec, $judgeSame);
            $this->assertSame('recused', $afterRec['assignment_status']);
            $this->assertSame([], $model->getExistingScoresMap($assignRec));
            $this->assertNull($model->getFeedbackByAssignment($assignRec));

            // E) Submit & Lock Ext1 (90/100) and Ext2 (55/100) -> 35% spread triggers Calibration Monitor
            $model->submitAndLockEvaluation($assign1, [
                [
                    'assignment_id' => $assign1, 'event_id' => $eventId, 'round_id' => $roundId,
                    'submission_id' => $subId, 'judge_user_id' => $judgeExt1, 'criterion_id' => $crit1,
                    'marks_awarded' => 45, 'max_marks' => 50, 'remarks' => '', 'created_at' => $now, 'updated_at' => $now,
                ],
                [
                    'assignment_id' => $assign1, 'event_id' => $eventId, 'round_id' => $roundId,
                    'submission_id' => $subId, 'judge_user_id' => $judgeExt1, 'criterion_id' => $crit2,
                    'marks_awarded' => 45, 'max_marks' => 50, 'remarks' => '', 'created_at' => $now, 'updated_at' => $now,
                ],
            ], [
                'assignment_id' => $assign1, 'submission_id' => $subId, 'round_id' => $roundId,
                'judge_user_id' => $judgeExt1, 'total_score' => 90, 'submitted_at' => $now, 'updated_at' => $now,
            ], null, $now, ['is_shortlisted' => 1, 'nomination_tag' => 'Best Innovation']);

            $model->submitAndLockEvaluation($assign2, [
                [
                    'assignment_id' => $assign2, 'event_id' => $eventId, 'round_id' => $roundId,
                    'submission_id' => $subId, 'judge_user_id' => $judgeExt2, 'criterion_id' => $crit1,
                    'marks_awarded' => 30, 'max_marks' => 50, 'remarks' => '', 'created_at' => $now, 'updated_at' => $now,
                ],
                [
                    'assignment_id' => $assign2, 'event_id' => $eventId, 'round_id' => $roundId,
                    'submission_id' => $subId, 'judge_user_id' => $judgeExt2, 'criterion_id' => $crit2,
                    'marks_awarded' => 25, 'max_marks' => 50, 'remarks' => '', 'created_at' => $now, 'updated_at' => $now,
                ],
            ], [
                'assignment_id' => $assign2, 'submission_id' => $subId, 'round_id' => $roundId,
                'judge_user_id' => $judgeExt2, 'total_score' => 55, 'submitted_at' => $now, 'updated_at' => $now,
            ], null, $now);

            $lock1 = $model->getLockByAssignment($assign1);
            $this->assertNotNull($lock1);
            $this->assertSame(1, (int) $lock1['is_locked']);

            $calRows = $model->getCalibrationMonitor($eventId);
            $this->assertCount(1, $calRows);
            $cal = $calRows[0];
            $this->assertSame(35.0, (float) $cal['spread']);
            $this->assertSame(35.0, (float) $cal['spread_pct']);
            $this->assertSame(1, (int) $cal['recused_count']);
            $this->assertSame(1, (int) $cal['shortlist_count']);
            $this->assertTrue($cal['needs_review']);
            $this->assertContains('Best Innovation', $cal['nominations']);
        } finally {
            // Reverse dependency cleanup so zero sample/test rows remain in drishya_events
            if (! empty($created['assignments'])) {
                $db->table('evaluation_locks')->whereIn('assignment_id', $created['assignments'])->delete();
                $db->table('evaluation_feedback')->whereIn('assignment_id', $created['assignments'])->delete();
                $db->table('evaluation_scores')->whereIn('assignment_id', $created['assignments'])->delete();
                $db->table('judge_assignments')->whereIn('id', $created['assignments'])->delete();
            }
            if (! empty($created['submissions'])) {
                $db->table('project_submissions')->whereIn('id', $created['submissions'])->delete();
            }
            if (! empty($created['teams'])) {
                $db->table('teams')->whereIn('id', $created['teams'])->delete();
            }
            if (! empty($created['rounds'])) {
                $db->table('event_rounds')->whereIn('id', $created['rounds'])->delete();
            }
            if (! empty($created['events'])) {
                $db->table('events')->whereIn('id', $created['events'])->delete();
            }
            if (! empty($created['rubrics'])) {
                $db->table('rubric_criteria')->whereIn('rubric_id', $created['rubrics'])->delete();
                $db->table('evaluation_rubrics')->whereIn('id', $created['rubrics'])->delete();
            }
            if (! empty($created['judge_profiles'])) {
                $db->table('judge_profiles')->whereIn('id', $created['judge_profiles'])->delete();
            }
            if (! empty($created['users'])) {
                $db->table('users')->whereIn('id', $created['users'])->delete();
            }
            if (! empty($created['colleges'])) {
                $db->table('colleges')->whereIn('id', $created['colleges'])->delete();
            }
        }
    }
}

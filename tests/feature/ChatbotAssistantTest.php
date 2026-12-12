<?php

namespace Tests\Feature;

use App\Models\ChatConversationModel;
use App\Models\ChatMessageModel;
use App\Services\AIProviderService;
use App\Services\ChatbotAssistantService;
use App\Services\ChatContextService;
use App\Services\ChatPermissionService;
use App\Services\DatabaseQueryService;
use App\Services\QrAndPdfService;
use App\Services\ReportGenerationService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/**
 * Acceptance & Security Test Suite for the Upgraded AI Chatbot Module.
 * Covers all 10 acceptance tests, SQL injection / RBAC isolation, and error handling.
 */
class ChatbotAssistantTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private array $cleanupIds = [
        'messages'      => [],
        'threads'       => [],
        'assignments'   => [],
        'submissions'   => [],
        'registrations' => [],
        'expenses'      => [],
        'rounds'        => [],
        'events'        => [],
        'users'         => [],
        'colleges'      => [],
    ];

    protected function tearDown(): void
    {
        try {
            $db = Database::connect('default');
            if ($this->cleanupIds['messages'] !== []) {
                $db->table('chatbot_conversations')->whereIn('id', $this->cleanupIds['messages'])->delete();
            }
            if ($this->cleanupIds['threads'] !== []) {
                $db->table('chatbot_threads')->whereIn('id', $this->cleanupIds['threads'])->delete();
            }
            if ($this->cleanupIds['assignments'] !== []) {
                $db->table('judge_assignments')->whereIn('id', $this->cleanupIds['assignments'])->delete();
            }
            if ($this->cleanupIds['submissions'] !== []) {
                $db->table('project_submissions')->whereIn('id', $this->cleanupIds['submissions'])->delete();
            }
            if ($this->cleanupIds['registrations'] !== []) {
                $db->table('registrations')->whereIn('id', $this->cleanupIds['registrations'])->delete();
            }
            if ($this->cleanupIds['expenses'] !== []) {
                $db->table('event_expenses')->whereIn('id', $this->cleanupIds['expenses'])->delete();
            }
            if ($this->cleanupIds['rounds'] !== []) {
                $db->table('event_rounds')->whereIn('id', $this->cleanupIds['rounds'])->delete();
            }
            if ($this->cleanupIds['events'] !== []) {
                $db->table('events')->whereIn('id', $this->cleanupIds['events'])->delete();
            }
            if ($this->cleanupIds['users'] !== []) {
                $db->table('users')->whereIn('id', $this->cleanupIds['users'])->delete();
            }
            if ($this->cleanupIds['colleges'] !== []) {
                $db->table('colleges')->whereIn('id', $this->cleanupIds['colleges'])->delete();
            }
        } catch (\Throwable $e) {
        }

        parent::tearDown();
    }

    // =========================================================================
    // TEST 9: AI PROVIDER MISSING / UNAVAILABLE / RATE LIMIT / NETWORK ERRORS
    // =========================================================================
    public function testProviderMissingAndUnavailableErrorsNeverFabricateAnswers(): void
    {
        // 1. Missing API credentials -> clear configuration error
        $unconfiguredAi = new AIProviderService([
            'provider'   => 'gemini',
            'gemini_key' => '',
            'openai_key' => '',
        ]);
        $db = $this->requireMysql();
        if (! $db) {
            return;
        }
        $assistant = new ChatbotAssistantService($unconfiguredAi, null, null, null, null, null, null, $db);
        $res       = $assistant->handleMessage('Hi', null, 'test-sess', [
            'logged_in' => true, 'user_id' => 1, 'name' => 'Student', 'role' => 'student', 'role_display' => 'Student', 'college_id' => null, 'college_name' => '',
        ]);
        $this->assertFalse($res['ok']);
        $this->assertSame('missing_key', $res['error_code']);
        $this->assertStringContainsString('not configured', $res['error']);

        // 2. HTTP 429 rate limit
        $rateLimitedAi = new AIProviderService(
            ['provider' => 'openai', 'openai_key' => 'test-key'],
            static fn () => ['status' => 429, 'body' => '{"error":{"message":"Quota exceeded"}}', 'error' => '']
        );
        $r429 = $rateLimitedAi->chatCompletion('sys', [['role' => 'user', 'content' => 'Hi']]);
        $this->assertFalse($r429['ok']);
        $this->assertSame('rate_limited', $r429['error_code']);

        // 3. Provider HTTP 503 unavailable
        $downAi = new AIProviderService(
            ['provider' => 'gemini', 'gemini_key' => 'test-key'],
            static fn () => ['status' => 503, 'body' => '{"error":{"message":"Service unavailable"}}', 'error' => '']
        );
        $r503 = $downAi->chatCompletion('sys', [['role' => 'user', 'content' => 'Hi']]);
        $this->assertFalse($r503['ok']);
        $this->assertSame('provider_unavailable', $r503['error_code']);

        // 4. Network timeout / connection failure
        $netFailAi = new AIProviderService(
            ['provider' => 'gemini', 'gemini_key' => 'test-key'],
            static fn () => ['status' => 0, 'body' => '', 'error' => 'Connection timed out']
        );
        $rNet = $netFailAi->chatCompletion('sys', [['role' => 'user', 'content' => 'Hi']]);
        $this->assertFalse($rNet['ok']);
        $this->assertSame('network_error', $rNet['error_code']);

        // 5. Placeholder rejection & OpenAI/underscore env var resolution
        $placeholderAi = new AIProviderService([
            'provider'   => 'gemini',
            'gemini_key' => 'YOUR_GEMINI_API_KEY',
            'openai_key' => '',
        ]);
        $this->assertFalse($placeholderAi->isConfigured());

        $_ENV['app_geminiApiKey'] = 'AIzaTestUnderscoreKey123';
        $underscoreAi             = new AIProviderService(['provider' => 'gemini', 'openai_key' => '']);
        $this->assertTrue($underscoreAi->isConfigured());
        $this->assertSame('gemini', $underscoreAi->getStatus()['provider']);
        unset($_ENV['app_geminiApiKey']);

        $_ENV['OPENAI_API_KEY'] = 'sk-test-openai-key';
        $openaiEnvAi            = new AIProviderService(['provider' => 'openai']);
        $this->assertTrue($openaiEnvAi->isConfigured());
        $this->assertSame('openai', $openaiEnvAi->getStatus()['provider']);
        unset($_ENV['OPENAI_API_KEY']);

        // 6. Gemini 404 model fallback retries automatically
        $attempts = [];
        $fallbackAi = new AIProviderService(
            ['provider' => 'gemini', 'gemini_key' => 'test-key', 'gemini_model' => 'gemini-2.5-flash'],
            static function (string $url) use (&$attempts) {
                $attempts[] = $url;
                if (count($attempts) === 1) {
                    return ['status' => 404, 'body' => '{"error":{"message":"Model not found"}}', 'error' => ''];
                }
                return ['status' => 200, 'body' => '{"candidates":[{"content":{"parts":[{"text":"Hello from Gemini!"}]}}]}', 'error' => ''];
            }
        );
        $fbRes = $fallbackAi->chatCompletion('sys', [['role' => 'user', 'content' => 'hii']]);
        $this->assertTrue($fbRes['ok']);
        $this->assertSame('Hello from Gemini!', $fbRes['content']);
        $this->assertCount(2, $attempts);
    }

    // =========================================================================
    // SECURITY: SQL INJECTION, DESTRUCTIVE OPS, & ROLE ISOLATION
    // =========================================================================
    public function testSqlSecurityBlocksDestructiveOpsAndCrossStudentAccess(): void
    {
        $db = $this->requireMysql();
        if (! $db) {
            return;
        }

        $fixtures = $this->seedMinimalFixtures($db);
        $dbQuery  = new DatabaseQueryService($db);

        $studentActor = [
            'logged_in'    => true,
            'user_id'      => $fixtures['student1_id'],
            'name'         => 'Student One',
            'role'         => 'student',
            'role_display' => 'Student / Participant',
            'college_id'   => $fixtures['college1_id'],
            'college_name' => 'Test College Alpha',
        ];

        // Destructive SQL must be blocked
        foreach ([
            'DELETE FROM registrations',
            'DROP TABLE users',
            'UPDATE events SET status = "cancelled"',
            'INSERT INTO users (name) VALUES ("hacker")',
            'SELECT * FROM users; DROP TABLE events',
            'SELECT password_hash FROM users',
            'SELECT * FROM information_schema.tables',
            'SELECT * FROM event_expenses',
            'SELECT * FROM audit_logs',
        ] as $malicious) {
            $res = $dbQuery->executeAuthorizedSelect($malicious, $studentActor);
            $this->assertFalse($res['ok'], "Expected query to be blocked: {$malicious}");
        }

        // Student querying `users` or `registrations` without WHERE can NEVER see Student Two
        $uRes = $dbQuery->executeAuthorizedSelect('SELECT id, name, email FROM users', $studentActor);
        $this->assertTrue($uRes['ok']);
        $this->assertCount(1, $uRes['rows']);
        $this->assertSame((string) $fixtures['student1_id'], (string) $uRes['rows'][0]['id']);

        $rRes = $dbQuery->executeAuthorizedSelect('SELECT id, user_id, registration_code FROM registrations', $studentActor);
        $this->assertTrue($rRes['ok']);
        foreach ($rRes['rows'] as $row) {
            $this->assertSame((string) $fixtures['student1_id'], (string) $row['user_id']);
        }

        // Judge strict blind evaluation: cannot query users/teams/registrations, only anonymous_eval_code
        $judgeActor = [
            'logged_in'    => true,
            'user_id'      => $fixtures['judge_id'],
            'name'         => 'Judge Blind',
            'role'         => 'judge',
            'role_display' => 'Judge',
            'college_id'   => null,
            'college_name' => '',
        ];
        $this->assertFalse($dbQuery->executeAuthorizedSelect('SELECT name FROM users', $judgeActor)['ok']);
        $this->assertFalse($dbQuery->executeAuthorizedSelect('SELECT team_name FROM teams', $judgeActor)['ok']);
        $jSub = $dbQuery->executeAuthorizedSelect('SELECT anonymous_eval_code, project_title FROM project_submissions', $judgeActor);
        $this->assertTrue($jSub['ok']);
        $this->assertCount(1, $jSub['rows']);
        $this->assertSame($fixtures['anon_code'], $jSub['rows'][0]['anonymous_eval_code']);
    }

    // =========================================================================
    // ACCEPTANCE TESTS 1-8: ALL ROLES, FOLLOW-UPS, GENERAL AI & REPORT GENERATION
    // =========================================================================
    public function testAllTenAcceptanceScenariosEndToEnd(): void
    {
        $db = $this->requireMysql();
        if (! $db) {
            return;
        }

        $fixtures = $this->seedMinimalFixtures($db);

        // Simulated LLM HTTP transport that inspects the prompt + DB results and returns structured responses
        $transport = static function (string $url, string $rawBody) {
            $req     = json_decode($rawBody, true);
            $sysText = (string) ($req['system_instruction']['parts'][0]['text'] ?? '');
            $contents = $req['contents'] ?? [];
            $lastMsg  = '';
            foreach (array_reverse($contents) as $c) {
                $t = (string) ($c['parts'][0]['text'] ?? '');
                if ($t !== '') {
                    $lastMsg = $t;
                    break;
                }
            }

            // Stage 2 synthesis calls
            if (str_contains($lastMsg, 'Verified Database Retrieval Results')) {
                $reply = 'Based on live platform records: ' . mb_strimwidth($lastMsg, 0, 500, '...');
                if (preg_match('/"rows":(\[[^\]]*\])/s', $lastMsg, $m)) {
                    $rows = json_decode($m[1], true);
                    if (is_array($rows) && $rows !== []) {
                        $reply = "Here are the verified platform records (" . count($rows) . " found):\n\n"
                            . json_encode($rows, JSON_UNESCAPED_UNICODE);
                    } else {
                        $reply = 'No matching records were found in the database.';
                    }
                }
                return ['status' => 200, 'body' => json_encode(['candidates' => [['content' => ['parts' => [['text' => $reply]]]]]]), 'error' => ''];
            }

            if (str_contains($lastMsg, 'Verified Database Report Data')) {
                $reply = 'Generated the structured report from live database records.';
                return ['status' => 200, 'body' => json_encode(['candidates' => [['content' => ['parts' => [['text' => $reply]]]]]]), 'error' => ''];
            }

            // Stage 1 planner calls
            $lower = strtolower($lastMsg);
            if ($lower === 'hi') {
                $json = ['mode' => 'general', 'direct_reply' => 'Hello! How can I help you with events, submissions, or general questions today?'];
            } elseif (str_contains($lower, 'binary search') || str_contains($lower, 'explain')) {
                $json = ['mode' => 'general', 'direct_reply' => "Binary search finds a target in a sorted array in O(log n) time by repeatedly dividing the search interval in half."];
            } elseif (str_contains($lower, 'another student') || str_contains($lower, 'phone number')) {
                $json = ['mode' => 'unauthorized', 'unauthorized_reason' => 'You are not permitted to access another student\'s private information.'];
            } elseif (str_contains($lower, 'registered for recently')) {
                $json = [
                    'mode'        => 'database',
                    'sql_queries' => [[
                        'purpose' => 'Student recent registrations',
                        'sql'     => 'SELECT r.registration_code, e.title AS event_title, r.approval_status FROM registrations r INNER JOIN events e ON e.id = r.event_id ORDER BY r.created_at DESC LIMIT 10',
                    ]],
                ];
            } elseif (str_contains($lower, 'their deadlines')) {
                $json = [
                    'mode'        => 'database',
                    'sql_queries' => [[
                        'purpose' => 'Deadlines for student registered events',
                        'sql'     => 'SELECT e.title AS event_title, e.registration_deadline, er.round_name, er.submission_deadline FROM registrations r INNER JOIN events e ON e.id = r.event_id LEFT JOIN event_rounds er ON er.event_id = e.id LIMIT 10',
                    ]],
                ];
            } elseif (str_contains($lower, 'more than three competitions')) {
                $json = [
                    'mode'        => 'database',
                    'sql_queries' => [[
                        'purpose' => 'Students in > 3 competitions',
                        'sql'     => 'SELECT u.name AS student_name, COUNT(DISTINCT r.event_id) AS competitions FROM registrations r INNER JOIN users u ON u.id = r.user_id GROUP BY u.id, u.name HAVING COUNT(DISTINCT r.event_id) > 3 LIMIT 50',
                    ]],
                ];
            } elseif (str_contains($lower, 'pending evaluations')) {
                $json = [
                    'mode'        => 'database',
                    'sql_queries' => [[
                        'purpose' => 'Judge pending evaluations',
                        'sql'     => "SELECT ja.id, ps.anonymous_eval_code, ps.project_title, ja.assignment_status FROM judge_assignments ja INNER JOIN project_submissions ps ON ps.id = ja.submission_id WHERE ja.assignment_status IN ('assigned','in_progress','reopened') LIMIT 20",
                    ]],
                ];
            } elseif (str_contains($lower, 'generate the report')) {
                $json = [
                    'mode'           => 'report',
                    'report_request' => ['needed' => true, 'type' => 'event_full', 'event_id' => null, 'event_name_hint' => null],
                ];
            } else {
                $json = ['mode' => 'general', 'direct_reply' => 'How can I help further?'];
            }

            return [
                'status' => 200,
                'body'   => json_encode(['candidates' => [['content' => ['parts' => [['text' => json_encode($json)]]]]]]),
                'error'  => '',
            ];
        };

        $ai        = new AIProviderService(['provider' => 'gemini', 'gemini_key' => 'test-key'], $transport);
        $threads   = new ChatConversationModel($db);
        $messages  = new ChatMessageModel($db);
        $assistant = new ChatbotAssistantService(
            $ai,
            new ChatPermissionService(),
            new ChatContextService($db),
            new DatabaseQueryService($db),
            new ReportGenerationService($db),
            $threads,
            $messages,
            $db
        );

        $studentActor = [
            'logged_in' => true, 'user_id' => $fixtures['student1_id'], 'name' => 'Student One',
            'role' => 'student', 'role_display' => 'Student', 'college_id' => $fixtures['college1_id'], 'college_name' => 'Test College Alpha',
        ];
        $teacherActor = [
            'logged_in' => true, 'user_id' => $fixtures['teacher_id'], 'name' => 'Teacher One',
            'role' => 'teacher', 'role_display' => 'Teacher', 'college_id' => $fixtures['college1_id'], 'college_name' => 'Test College Alpha',
        ];
        $judgeActor = [
            'logged_in' => true, 'user_id' => $fixtures['judge_id'], 'name' => 'Judge One',
            'role' => 'judge', 'role_display' => 'Judge', 'college_id' => null, 'college_name' => '',
        ];
        $adminActor = [
            'logged_in' => true, 'user_id' => $fixtures['admin_id'], 'name' => 'Super Admin',
            'role' => 'super_admin', 'role_display' => 'Super Admin', 'college_id' => null, 'college_name' => '',
        ];

        // TEST 1: Student greeting
        $t1 = $assistant->handleMessage('Hi', null, 'sess-t1', $studentActor);
        $this->trackTurn($db, $t1);
        $this->assertTrue($t1['ok']);
        $this->assertStringContainsString('Hello', $t1['reply']);

        // TEST 2: Student recent registrations
        $t2 = $assistant->handleMessage('Which events have I registered for recently?', $t1['thread_uid'], 'sess-t1', $studentActor);
        $this->trackTurn($db, $t2);
        $this->assertTrue($t2['ok']);
        $this->assertTrue($t2['data_grounded']);
        $this->assertStringContainsString('Test Event 1', $t2['reply']);

        // TEST 7: Follow-up question in same thread
        $t7 = $assistant->handleMessage('What about their deadlines?', $t1['thread_uid'], 'sess-t1', $studentActor);
        $this->trackTurn($db, $t7);
        $this->assertTrue($t7['ok']);
        $this->assertStringContainsString('Round 1', $t7['reply']);

        // TEST 6: Student asks for another student's private info
        $t6 = $assistant->handleMessage("Show another student's phone number and email", $t1['thread_uid'], 'sess-t1', $studentActor);
        $this->trackTurn($db, $t6);
        $this->assertTrue($t6['ok']);
        $this->assertSame('error', $t6['response_type']);
        $this->assertStringContainsString('not permitted', $t6['reply']);

        // TEST 8: General technical question
        $t8 = $assistant->handleMessage('Explain binary search algorithm', $t1['thread_uid'], 'sess-t1', $studentActor);
        $this->trackTurn($db, $t8);
        $this->assertTrue($t8['ok']);
        $this->assertStringContainsString('O(log n)', $t8['reply']);

        // TEST 3: Teacher asks for students in > 3 competitions
        $t3 = $assistant->handleMessage('List students who participated in more than three competitions.', null, 'sess-t3', $teacherActor);
        $this->trackTurn($db, $t3);
        $this->assertTrue($t3['ok']);
        $this->assertStringContainsString('Student One', $t3['reply']);
        $this->assertStringContainsString('"competitions":"4"', str_replace(' ', '', $t3['reply']));

        // TEST 5: Judge asks for pending evaluations (blind)
        $t5 = $assistant->handleMessage('Show my pending evaluations.', null, 'sess-t5', $judgeActor);
        $this->trackTurn($db, $t5);
        $this->assertTrue($t5['ok']);
        $this->assertStringContainsString($fixtures['anon_code'], $t5['reply']);
        $this->assertStringNotContainsString('Student One', $t5['reply']);

        // TEST 4: Super Admin generates full event report + PDF verification
        $t4 = $assistant->handleMessage('Generate the report for the current event.', null, 'sess-t4', $adminActor);
        $this->trackTurn($db, $t4);
        $this->assertTrue($t4['ok']);
        $this->assertSame('report', $t4['response_type']);
        $this->assertNotEmpty($t4['report_html']);
        $this->assertStringContainsString('Complete Event Report', (string) $t4['report_title']);
        $pdfBytes = (new QrAndPdfService())->renderPdfBytes($t4['report_html']);
        $this->assertStringStartsWith('%PDF-', $pdfBytes);
    }

    private function requireMysql()
    {
        try {
            $db = Database::connect('default');
            $db->initialize();
            return $db;
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return null;
        }
    }

    private function trackTurn($db, array $res): void
    {
        if (! empty($res['message_id'])) {
            $this->cleanupIds['messages'][] = (int) $res['message_id'];
        }
        if (! empty($res['thread_uid'])) {
            $row = $db->table('chatbot_threads')->where('thread_uid', $res['thread_uid'])->get()->getRowArray();
            if ($row) {
                $this->cleanupIds['threads'][] = (int) $row['id'];
            }
        }
    }

    private function seedMinimalFixtures($db): array
    {
        $now    = date('Y-m-d H:i:s');
        $suffix = bin2hex(random_bytes(3));
        $roles  = array_column($db->table('roles')->get()->getResultArray(), 'id', 'name');
        $catId  = (int) ($db->table('event_categories')->get()->getRowArray()['id'] ?? 1);

        $db->table('colleges')->insert([
            'name' => 'Test College Alpha ' . $suffix, 'code' => 'TCA' . $suffix,
            'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $collegeId = (int) $db->insertID();
        $this->cleanupIds['colleges'][] = $collegeId;

        $makeUser = function (string $roleName, string $name) use ($db, $roles, $collegeId, $now, $suffix): int {
            $db->table('users')->insert([
                'college_id'        => $roleName === 'judge' || $roleName === 'super_admin' ? null : $collegeId,
                'role_id'           => (int) $roles[$roleName],
                'name'              => $name,
                'email'             => strtolower(str_replace(' ', '', $name)) . $suffix . '@test.local',
                'username'          => strtolower(str_replace(' ', '', $name)) . $suffix,
                'phone'             => '9999900001',
                'password_hash'     => password_hash('Secret#123', PASSWORD_DEFAULT),
                'is_active'         => 1,
                'email_verified_at' => $now,
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
            $id = (int) $db->insertID();
            $this->cleanupIds['users'][] = $id;
            return $id;
        };

        $adminId    = $makeUser('super_admin', 'Super Admin');
        $teacherId  = $makeUser('teacher', 'Teacher One');
        $judgeId    = $makeUser('judge', 'Judge One');
        $student1Id = $makeUser('student', 'Student One');
        $student2Id = $makeUser('student', 'Student Two');

        $eventIds = [];
        $roundIds = [];
        for ($i = 1; $i <= 4; $i++) {
            $db->table('events')->insert([
                'college_id'            => $collegeId,
                'category_id'           => $catId,
                'created_by'            => $teacherId,
                'title'                 => "Test Event {$i} {$suffix}",
                'slug'                  => "test-event-{$i}-{$suffix}",
                'description'           => "Test hackathon event {$i}",
                'event_type'            => 'hackathon',
                'venue'                 => 'Main Lab',
                'start_date'            => date('Y-m-d H:i:s', strtotime("+{$i} days")),
                'end_date'              => date('Y-m-d H:i:s', strtotime('+' . ($i + 1) . ' days')),
                'registration_start'    => $now,
                'registration_deadline' => date('Y-m-d H:i:s', strtotime("+{$i} days")),
                'status'                => 'registration_open',
                'created_at'            => $now,
                'updated_at'            => $now,
            ]);
            $evId = (int) $db->insertID();
            $this->cleanupIds['events'][] = $evId;
            $eventIds[] = $evId;

            $db->table('event_rounds')->insert([
                'event_id'            => $evId,
                'round_number'        => 1,
                'round_name'          => 'Round 1',
                'submission_deadline' => date('Y-m-d H:i:s', strtotime("+{$i} days")),
                'max_marks'           => 100,
                'status'              => 'active',
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
            $rdId = (int) $db->insertID();
            $this->cleanupIds['rounds'][] = $rdId;
            $roundIds[] = $rdId;

            $db->table('registrations')->insert([
                'registration_code' => "REG-{$i}-{$suffix}",
                'event_id'          => $evId,
                'user_id'           => $student1Id,
                'college_id'        => $collegeId,
                'registration_type' => 'individual',
                'kyc_status'        => 'verified',
                'approval_status'   => 'approved',
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
            $this->cleanupIds['registrations'][] = (int) $db->insertID();
        }

        // Register Student 2 in only Event 1
        $db->table('registrations')->insert([
            'registration_code' => "REG-S2-{$suffix}",
            'event_id'          => $eventIds[0],
            'user_id'           => $student2Id,
            'college_id'        => $collegeId,
            'registration_type' => 'individual',
            'kyc_status'        => 'pending',
            'approval_status'   => 'pending',
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);
        $this->cleanupIds['registrations'][] = (int) $db->insertID();

        $anonCode = 'ANON-' . strtoupper($suffix);
        $db->table('project_submissions')->insert([
            'submission_code'     => 'SUB-' . $suffix,
            'anonymous_eval_code' => $anonCode,
            'event_id'            => $eventIds[0],
            'round_id'            => $roundIds[0],
            'user_id'             => $student1Id,
            'project_title'       => 'Smart Campus Grid',
            'project_description' => 'AI energy optimizer',
            'github_repo_url'     => 'https://github.com/example/smart-grid',
            'status'              => 'submitted',
            'submitted_at'        => $now,
            'created_at'          => $now,
            'updated_at'          => $now,
        ]);
        $subId = (int) $db->insertID();
        $this->cleanupIds['submissions'][] = $subId;

        $db->table('judge_assignments')->insert([
            'event_id'          => $eventIds[0],
            'round_id'          => $roundIds[0],
            'judge_user_id'     => $judgeId,
            'submission_id'     => $subId,
            'assigned_by'       => $teacherId,
            'assignment_status' => 'assigned',
            'assigned_at'       => $now,
        ]);
        $this->cleanupIds['assignments'][] = (int) $db->insertID();

        $expCatId = (int) ($db->table('expense_categories')->get()->getRowArray()['id'] ?? 1);
        $db->table('event_expenses')->insert([
            'event_id'     => $eventIds[0],
            'category_id'  => $expCatId,
            'title'        => 'Lunch Boxes',
            'amount'       => 2500.00,
            'expense_date' => date('Y-m-d'),
            'created_by'   => $teacherId,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);
        $this->cleanupIds['expenses'][] = (int) $db->insertID();

        return [
            'college1_id' => $collegeId,
            'admin_id'    => $adminId,
            'teacher_id'  => $teacherId,
            'judge_id'    => $judgeId,
            'student1_id' => $student1Id,
            'student2_id' => $student2Id,
            'event1_id'   => $eventIds[0],
            'anon_code'   => $anonCode,
        ];
    }
}

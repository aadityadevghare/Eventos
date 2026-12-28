<?php

namespace Tests\Feature;

use App\Models\ExpenseModel;
use App\Services\EventPassService;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/**
 * Comprehensive Business Logic, Conditional Edge-Case, Cross-Module Consistency,
 * Financial Integrity, and Role-Based Authorization Validation Suite.
 */
class BusinessLogicAndRulesValidationTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    /** @var array<string, list<int>> */
    private array $cleanup = [
        'colleges'    => [],
        'users'       => [],
        'events'      => [],
        'teams'       => [],
        'submissions' => [],
    ];

    /** @var list<string> */
    private array $tempFiles = [];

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
            // Skip if DB unavailable
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $fp) {
            if (is_file($fp)) {
                @unlink($fp);
            }
        }

        try {
            $db = Database::connect();
            if ($this->cleanup['events'] !== []) {
                $eids = $this->cleanup['events'];
                $expIds = array_column($db->table('event_expenses')->select('id')->whereIn('event_id', $eids)->get()->getResultArray(), 'id');
                if ($expIds !== []) {
                    $atts = $db->table('expense_attachments')->whereIn('expense_id', $expIds)->get()->getResultArray();
                    foreach ($atts as $att) {
                        $p = WRITEPATH . 'uploads/' . ltrim((string) $att['file_path'], '/');
                        if (is_file($p)) {
                            @unlink($p);
                        }
                    }
                    $db->table('expense_attachments')->whereIn('expense_id', $expIds)->delete();
                    $db->table('event_expenses')->whereIn('id', $expIds)->delete();
                }

                $certs = $db->table('certificates')->whereIn('event_id', $eids)->get()->getResultArray();
                foreach ($certs as $c) {
                    if (! empty($c['pdf_path']) && is_file(WRITEPATH . ltrim((string) $c['pdf_path'], '/'))) {
                        @unlink(WRITEPATH . ltrim((string) $c['pdf_path'], '/'));
                    }
                }
                $cids = array_column($certs, 'id');
                if ($cids !== []) {
                    $db->table('certificate_revocations')->whereIn('certificate_id', $cids)->delete();
                    $db->table('certificate_verification_logs')->whereIn('certificate_id', $cids)->delete();
                }
                $db->table('certificates')->whereIn('event_id', $eids)->delete();
                $db->table('result_change_logs')->whereIn('event_id', $eids)->delete();
                $db->table('result_approvals')->whereIn('event_id', $eids)->delete();
                $db->table('result_calculations')->whereIn('event_id', $eids)->delete();
                $db->table('published_results')->whereIn('event_id', $eids)->delete();

                $assignIds = array_column($db->table('judge_assignments')->select('id')->whereIn('event_id', $eids)->get()->getResultArray(), 'id');
                if ($assignIds !== []) {
                    $db->table('evaluation_locks')->whereIn('assignment_id', $assignIds)->delete();
                    $db->table('evaluation_scores')->whereIn('assignment_id', $assignIds)->delete();
                    $db->table('evaluation_feedback')->whereIn('assignment_id', $assignIds)->delete();
                }
                $db->table('judge_assignments')->whereIn('event_id', $eids)->delete();
                $db->table('duplicate_detection_logs')->whereIn('event_id', $eids)->delete();

                $subIds = array_column($db->table('project_submissions')->select('id')->whereIn('event_id', $eids)->get()->getResultArray(), 'id');
                if ($subIds !== []) {
                    $db->table('submission_versions')->whereIn('submission_id', $subIds)->delete();
                    $db->table('submission_files')->whereIn('submission_id', $subIds)->delete();
                    $db->table('repo_verification_snapshots')->whereIn('submission_id', $subIds)->delete();
                }
                $db->table('project_submissions')->whereIn('event_id', $eids)->delete();

                $passes = $db->table('event_passes')->whereIn('event_id', $eids)->get()->getResultArray();
                foreach ($passes as $ps) {
                    if (! empty($ps['qr_code_path']) && is_file(WRITEPATH . 'uploads/' . ltrim((string) $ps['qr_code_path'], '/'))) {
                        @unlink(WRITEPATH . 'uploads/' . ltrim((string) $ps['qr_code_path'], '/'));
                    }
                }
                $db->table('pass_verification_logs')->whereIn('event_id', $eids)->delete();
                $db->table('event_checkins')->whereIn('event_id', $eids)->delete();
                $db->table('event_passes')->whereIn('event_id', $eids)->delete();
                $regIds = array_column($db->table('registrations')->select('id')->whereIn('event_id', $eids)->get()->getResultArray(), 'id');
                if ($regIds !== []) {
                    $db->table('kyc_documents')->whereIn('registration_id', $regIds)->delete();
                }
                $db->table('registrations')->whereIn('event_id', $eids)->delete();
                $teamIds = array_column($db->table('teams')->select('id')->whereIn('event_id', $eids)->get()->getResultArray(), 'id');
                if ($teamIds !== []) {
                    $db->table('team_members')->whereIn('team_id', $teamIds)->delete();
                }
                $db->table('teams')->whereIn('event_id', $eids)->delete();
                $db->table('laboratory_allocation_history')->whereIn('event_id', $eids)->delete();
                $db->table('laboratory_allocations')->whereIn('event_id', $eids)->delete();
                $db->table('notifications')->whereIn('event_id', $eids)->delete();
                $db->table('event_rounds')->whereIn('event_id', $eids)->delete();
                $db->table('event_settings')->whereIn('event_id', $eids)->delete();
                $db->table('events')->whereIn('id', $eids)->delete();
            }

            if ($this->cleanup['users'] !== []) {
                $db->table('notifications')->whereIn('user_id', $this->cleanup['users'])->delete();
                $db->table('audit_logs')->whereIn('user_id', $this->cleanup['users'])->delete();
                $db->table('users')->whereIn('id', $this->cleanup['users'])->delete();
            }
            if ($this->cleanup['colleges'] !== []) {
                $db->table('colleges')->whereIn('id', $this->cleanup['colleges'])->delete();
            }
        } catch (\Throwable $e) {
            // ignore cleanup failures
        }
        parent::tearDown();
    }

    private function sess(array $user, string $role): array
    {
        return [
            'auth_logged_in'     => true,
            'auth_user_id'       => (int) $user['id'],
            'auth_role'          => $role,
            'auth_role_display'  => ucwords(str_replace('_', ' ', $role)),
            'auth_college_id'    => $user['college_id'] ? (int) $user['college_id'] : null,
            'auth_name'          => $user['name'],
            'auth_email'         => $user['email'],
            'auth_last_activity' => time(),
        ];
    }

    private function seedActorsAndBase(\CodeIgniter\Database\BaseConnection $db): array
    {
        $now = date('Y-m-d H:i:s');
        $sfx = time() . '_' . random_int(100, 999);

        $db->table('colleges')->insert(['name' => "Logic College {$sfx}", 'code' => "LC{$sfx}", 'created_at' => $now, 'updated_at' => $now]);
        $colHost = (int) $db->insertID();
        $this->cleanup['colleges'][] = $colHost;

        $db->table('colleges')->insert(['name' => "External College {$sfx}", 'code' => "EC{$sfx}", 'created_at' => $now, 'updated_at' => $now]);
        $colExt = (int) $db->insertID();
        $this->cleanup['colleges'][] = $colExt;

        $roles = [];
        foreach ($db->table('roles')->get()->getResultArray() as $r) {
            $roles[$r['name']] = (int) $r['id'];
        }

        $mkUser = function (string $role, int $cid, string $tag) use ($db, $roles, $now, $sfx): array {
            $email = "bl_{$tag}_{$sfx}@example.test";
            $db->table('users')->insert([
                'role_id'           => $roles[$role],
                'college_id'        => $cid,
                'name'              => "BL {$tag} {$sfx}",
                'email'             => $email,
                'username'          => "bl_{$tag}_{$sfx}",
                'password_hash'     => password_hash('Secret@1234', PASSWORD_BCRYPT),
                'is_active'         => 1,
                'email_verified_at' => $now,
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
            $id = (int) $db->insertID();
            $this->cleanup['users'][] = $id;
            return ['id' => $id, 'college_id' => $cid, 'name' => "BL {$tag} {$sfx}", 'email' => $email];
        };

        $teacher   = $mkUser('teacher', $colHost, 'teacher');
        $president = $mkUser('college_president', $colHost, 'president');
        $judgeExt1 = $mkUser('judge', $colExt, 'judge1');
        $judgeExt2 = $mkUser('judge', $colExt, 'judge2');
        $judgeHost = $mkUser('judge', $colHost, 'judge_coi');
        $student1  = $mkUser('student', $colHost, 'stud1');
        $student2  = $mkUser('student', $colHost, 'stud2');
        $student3  = $mkUser('student', $colHost, 'stud3');
        $verifier  = $mkUser('verifier', $colHost, 'verifier');

        return compact('colHost', 'colExt', 'teacher', 'president', 'judgeExt1', 'judgeExt2', 'judgeHost', 'student1', 'student2', 'student3', 'verifier', 'now', 'sfx');
    }

    public function testRegistrationDeadlineWindowCapacityApprovalAndTeamSizeGates(): void
    {
        try {
            $db = Database::connect();
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $b = $this->seedActorsAndBase($db);
        $now = $b['now'];

        // 1) Past registration_deadline MUST block even if status = 'registration_open'
        $db->table('events')->insert([
            'college_id' => $b['colHost'], 'created_by' => $b['president']['id'],
            'title' => "Closed Deadline {$b['sfx']}", 'slug' => "closed-dl-{$b['sfx']}",
            'description' => 'Deadline elapsed event', 'event_type' => 'hackathon', 'venue' => 'Hall',
            'start_date' => date('Y-m-d H:i:s', strtotime('+1 day')),
            'end_date'   => date('Y-m-d H:i:s', strtotime('+2 days')),
            'registration_start'    => date('Y-m-d H:i:s', strtotime('-5 days')),
            'registration_deadline' => date('Y-m-d H:i:s', strtotime('-2 minutes')),
            'max_participants' => 50, 'is_team_event' => 0, 'min_team_size' => 1, 'max_team_size' => 1,
            'status' => 'registration_open', 'approval_status' => 'approved', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $pastEvId = (int) $db->insertID();
        $this->cleanup['events'][] = $pastEvId;

        $resp = $this->withSession($this->sess($b['student1'], 'student'))
            ->post("student/events/register/{$pastEvId}", [csrf_token() => csrf_hash()]);
        $resp->assertRedirect();
        $this->assertSame(0, $db->table('registrations')->where('event_id', $pastEvId)->countAllResults());

        // 2) Upcoming event whose registration_start is in future MUST block
        $db->table('events')->insert([
            'college_id' => $b['colHost'], 'created_by' => $b['president']['id'],
            'title' => "Future Open {$b['sfx']}", 'slug' => "future-{$b['sfx']}",
            'description' => 'Not open yet', 'event_type' => 'hackathon', 'venue' => 'Hall',
            'start_date' => date('Y-m-d H:i:s', strtotime('+5 days')),
            'end_date'   => date('Y-m-d H:i:s', strtotime('+6 days')),
            'registration_start'    => date('Y-m-d H:i:s', strtotime('+1 day')),
            'registration_deadline' => date('Y-m-d H:i:s', strtotime('+4 days')),
            'max_participants' => 50, 'is_team_event' => 0, 'min_team_size' => 1, 'max_team_size' => 1,
            'status' => 'upcoming', 'approval_status' => 'approved', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $futEvId = (int) $db->insertID();
        $this->cleanup['events'][] = $futEvId;

        $this->withSession($this->sess($b['student1'], 'student'))
            ->post("student/events/register/{$futEvId}", [csrf_token() => csrf_hash()])
            ->assertRedirect();
        $this->assertSame(0, $db->table('registrations')->where('event_id', $futEvId)->countAllResults());

        // 3) Unapproved event MUST block
        $db->table('events')->insert([
            'college_id' => $b['colHost'], 'created_by' => $b['teacher']['id'],
            'title' => "Pending App {$b['sfx']}", 'slug' => "pend-app-{$b['sfx']}",
            'description' => 'Pending approval', 'event_type' => 'hackathon', 'venue' => 'Hall',
            'start_date' => date('Y-m-d H:i:s', strtotime('+1 day')),
            'end_date'   => date('Y-m-d H:i:s', strtotime('+2 days')),
            'registration_start'    => date('Y-m-d H:i:s', strtotime('-1 hour')),
            'registration_deadline' => date('Y-m-d H:i:s', strtotime('+1 day')),
            'max_participants' => 10, 'is_team_event' => 0, 'min_team_size' => 1, 'max_team_size' => 1,
            'status' => 'registration_open', 'approval_status' => 'pending_approval', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $unappEvId = (int) $db->insertID();
        $this->cleanup['events'][] = $unappEvId;

        $this->withSession($this->sess($b['student1'], 'student'))
            ->post("student/events/register/{$unappEvId}", [csrf_token() => csrf_hash()])
            ->assertRedirect();
        $this->assertSame(0, $db->table('registrations')->where('event_id', $unappEvId)->countAllResults());

        // 4) Team size max=2 and event capacity=2 enforcement + duplicate block
        $db->table('events')->insert([
            'college_id' => $b['colHost'], 'created_by' => $b['president']['id'],
            'title' => "Cap2 Team {$b['sfx']}", 'slug' => "cap2-{$b['sfx']}",
            'description' => 'Capacity and team cap check', 'event_type' => 'hackathon', 'venue' => 'Lab A',
            'start_date' => date('Y-m-d H:i:s', strtotime('+1 day')),
            'end_date'   => date('Y-m-d H:i:s', strtotime('+2 days')),
            'registration_start'    => date('Y-m-d H:i:s', strtotime('-1 hour')),
            'registration_deadline' => date('Y-m-d H:i:s', strtotime('+1 day')),
            'max_participants' => 2, 'is_team_event' => 1, 'min_team_size' => 1, 'max_team_size' => 2,
            'status' => 'registration_open', 'approval_status' => 'approved', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $capEvId = (int) $db->insertID();
        $this->cleanup['events'][] = $capEvId;
        $db->table('event_settings')->insert(['event_id' => $capEvId, 'require_kyc' => 1, 'auto_approve_registration' => 0, 'updated_at' => $now]);

        // Student 1 creates team
        $this->withSession($this->sess($b['student1'], 'student'))
            ->post("student/events/register/{$capEvId}", [
                csrf_token() => csrf_hash(), 'registration_type' => 'team', 'team_mode' => 'create', 'team_name' => 'AlphaSquad',
            ])->assertRedirectTo(base_url('student/teams'));

        $team = $db->table('teams')->where('event_id', $capEvId)->get()->getRowArray();
        $this->assertNotNull($team);

        // Duplicate registration by student1 blocked
        $this->withSession($this->sess($b['student1'], 'student'))
            ->post("student/events/register/{$capEvId}", [csrf_token() => csrf_hash()])
            ->assertRedirect();
        $this->assertSame(1, $db->table('registrations')->where('event_id', $capEvId)->countAllResults());

        // Student 2 joins team (fills both max_team_size=2 and max_participants=2)
        $this->withSession($this->sess($b['student2'], 'student'))
            ->post("student/events/register/{$capEvId}", [
                csrf_token() => csrf_hash(), 'registration_type' => 'team', 'team_mode' => 'join', 'join_team_code' => $team['team_code'],
            ])->assertRedirectTo(base_url('student/teams'));
        $this->assertSame(2, $db->table('registrations')->where('event_id', $capEvId)->countAllResults());

        // Student 3 MUST be blocked by capacity / team size
        $this->withSession($this->sess($b['student3'], 'student'))
            ->post("student/events/register/{$capEvId}", [
                csrf_token() => csrf_hash(), 'registration_type' => 'team', 'team_mode' => 'join', 'join_team_code' => $team['team_code'],
            ])->assertRedirect();
        $this->assertSame(2, $db->table('registrations')->where('event_id', $capEvId)->countAllResults());
    }

    public function testKycRejectAndTeamRemovalCancelEventPassCrossModule(): void
    {
        try {
            $db = Database::connect();
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $b = $this->seedActorsAndBase($db);
        $now = $b['now'];

        $db->table('events')->insert([
            'college_id' => $b['colHost'], 'created_by' => $b['president']['id'],
            'title' => "Pass Sync {$b['sfx']}", 'slug' => "pass-sync-{$b['sfx']}",
            'description' => 'Pass cancellation sync event', 'event_type' => 'hackathon', 'venue' => 'Main Hall',
            'start_date' => date('Y-m-d H:i:s', strtotime('+1 day')),
            'end_date'   => date('Y-m-d H:i:s', strtotime('+2 days')),
            'registration_start'    => date('Y-m-d H:i:s', strtotime('-1 hour')),
            'registration_deadline' => date('Y-m-d H:i:s', strtotime('+1 day')),
            'max_participants' => 20, 'is_team_event' => 1, 'min_team_size' => 1, 'max_team_size' => 3,
            'status' => 'registration_open', 'approval_status' => 'approved', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $evId = (int) $db->insertID();
        $this->cleanup['events'][] = $evId;

        $db->table('teams')->insert([
            'event_id' => $evId, 'team_code' => 'TM-' . $b['sfx'], 'team_name' => 'PassTeam',
            'leader_user_id' => $b['student1']['id'], 'status' => 'approved', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $teamId = (int) $db->insertID();
        $db->table('team_members')->insert(['team_id' => $teamId, 'user_id' => $b['student1']['id'], 'role_in_team' => 'leader', 'joined_at' => $now]);
        $db->table('team_members')->insert(['team_id' => $teamId, 'user_id' => $b['student2']['id'], 'role_in_team' => 'member', 'joined_at' => $now]);

        $db->table('registrations')->insert([
            'registration_code' => 'R1-' . $b['sfx'], 'event_id' => $evId, 'user_id' => $b['student1']['id'],
            'team_id' => $teamId, 'college_id' => $b['colHost'], 'kyc_status' => 'pending', 'approval_status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $reg1 = (int) $db->insertID();

        $db->table('registrations')->insert([
            'registration_code' => 'R2-' . $b['sfx'], 'event_id' => $evId, 'user_id' => $b['student2']['id'],
            'team_id' => $teamId, 'college_id' => $b['colHost'], 'kyc_status' => 'pending', 'approval_status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $reg2 = (int) $db->insertID();

        // Approve both registrations -> active passes created
        $tSess = $this->sess($b['teacher'], 'teacher');
        $this->withSession($tSess)->post("teacher/participants/approve/{$reg1}", [csrf_token() => csrf_hash()])->assertRedirect();
        $this->withSession($tSess)->post("teacher/participants/approve/{$reg2}", [csrf_token() => csrf_hash()])->assertRedirect();

        $pass1 = $db->table('event_passes')->where('registration_id', $reg1)->get()->getRowArray();
        $pass2 = $db->table('event_passes')->where('registration_id', $reg2)->get()->getRowArray();
        $this->assertSame('active', $pass1['status']);
        $this->assertSame('active', $pass2['status']);

        // Reject registration #1 -> MUST automatically cancel pass #1 and block PDF download + scanner
        $this->withSession($tSess)->post("teacher/participants/reject/{$reg1}", [
            csrf_token() => csrf_hash(), 'reason' => 'Forged ID photo',
        ])->assertRedirect();

        $pass1After = $db->table('event_passes')->where('id', $pass1['id'])->get()->getRowArray();
        $this->assertSame('cancelled', $pass1After['status']);

        // Student1 downloading cancelled pass MUST receive 403 Forbidden
        $dl1 = $this->withSession($this->sess($b['student1'], 'student'))->get("passes/download/{$pass1['id']}");
        $dl1->assertStatus(403);

        // Pass scanner MUST flag cancelled_registration
        $scan = $this->withSession($this->sess($b['verifier'], 'verifier'))->post('passes/verify', [
            csrf_token() => csrf_hash(), 'code' => $pass1['pass_uid'], 'event_id' => $evId, 'confirm_checkin' => 1,
        ]);
        $scan->assertOK();
        $this->assertStringContainsString('cancelled_registration', $scan->getJSON());

        // Leader removing Student2 from team MUST cancel reg2 AND pass2
        $this->withSession($this->sess($b['student1'], 'student'))
            ->post("student/teams/{$teamId}/remove/{$b['student2']['id']}", [csrf_token() => csrf_hash()])
            ->assertRedirect();

        $reg2After  = $db->table('registrations')->where('id', $reg2)->get()->getRowArray();
        $pass2After = $db->table('event_passes')->where('id', $pass2['id'])->get()->getRowArray();
        $this->assertSame('cancelled', $reg2After['approval_status']);
        $this->assertSame('cancelled', $pass2After['status']);

        // Student2 cannot download cancelled pass2 either
        $this->withSession($this->sess($b['student2'], 'student'))->get("passes/download/{$pass2['id']}")->assertStatus(403);
    }

    public function testEventBoundsRoundBoundsExpenseBillUploadAndNegativeAmountRejection(): void
    {
        try {
            $db = Database::connect();
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $b = $this->seedActorsAndBase($db);
        $pSess = $this->sess($b['president'], 'college_president');

        // 1) Invalid event date order (end < start) MUST reject without creating event
        $this->withSession($pSess)->post('teacher/events/store', [
            csrf_token() => csrf_hash(),
            'title' => "Bad Date Event {$b['sfx']}", 'description' => 'Testing inverted dates properly',
            'college_id' => $b['colHost'], 'venue' => 'Hall',
            'start_date' => '2026-12-30T10:00', 'end_date' => '2026-12-28T10:00',
            'registration_start' => '2026-12-20T09:00', 'registration_deadline' => '2026-12-25T18:00',
            'max_participants' => 50, 'min_team_size' => 1, 'max_team_size' => 4, 'total_rounds' => 1,
        ])->assertRedirect();
        $this->assertNull($db->table('events')->where('title', "Bad Date Event {$b['sfx']}")->get()->getRowArray());

        // 2) Invalid team sizes (min > max) MUST reject
        $this->withSession($pSess)->post('teacher/events/store', [
            csrf_token() => csrf_hash(),
            'title' => "Bad Team Event {$b['sfx']}", 'description' => 'Testing inverted team sizes',
            'college_id' => $b['colHost'], 'venue' => 'Hall',
            'start_date' => '2026-12-28T10:00', 'end_date' => '2026-12-30T10:00',
            'registration_start' => '2026-12-20T09:00', 'registration_deadline' => '2026-12-25T18:00',
            'max_participants' => 50, 'min_team_size' => 5, 'max_team_size' => 2, 'total_rounds' => 1,
        ])->assertRedirect();
        $this->assertNull($db->table('events')->where('title', "Bad Team Event {$b['sfx']}")->get()->getRowArray());

        // 3) Valid event creation -> verify round bounds check + Expense store WITH bill upload (regression test for fixed undefined $id)
        $now = $b['now'];
        $db->table('events')->insert([
            'college_id' => $b['colHost'], 'created_by' => $b['president']['id'],
            'title' => "Expense Integrity {$b['sfx']}", 'slug' => "exp-int-{$b['sfx']}",
            'description' => 'Testing financial logic & round bounds', 'event_type' => 'hackathon', 'venue' => 'Lab 1',
            'start_date' => date('Y-m-d H:i:s', strtotime('+1 day')),
            'end_date'   => date('Y-m-d H:i:s', strtotime('+2 days')),
            'registration_start'    => date('Y-m-d H:i:s', strtotime('-1 day')),
            'registration_deadline' => date('Y-m-d H:i:s', strtotime('+12 hours')),
            'max_participants' => 50, 'total_rounds' => 1, 'status' => 'ongoing', 'approval_status' => 'approved',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $evId = (int) $db->insertID();
        $this->cleanup['events'][] = $evId;

        $db->table('event_rounds')->insert([
            'event_id' => $evId, 'round_number' => 1, 'round_name' => 'Original Round',
            'start_date' => $now, 'end_date' => $now, 'max_marks' => 100, 'weightage' => 100,
            'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $roundId = (int) $db->insertID();

        // Updating round with negative max_marks MUST reject
        $this->withSession($pSess)->post("teacher/rounds/update/{$roundId}", [
            csrf_token() => csrf_hash(), 'round_name' => 'Original Round', 'max_marks' => -20, 'weightage' => 100,
        ])->assertRedirect();
        $this->assertEqualsWithDelta(100.0, (float) $db->table('event_rounds')->where('id', $roundId)->get()->getRowArray()['max_marks'], 0.01);

        $cat = $db->table('expense_categories')->where('is_active', 1)->get()->getRowArray();
        $catId = (int) ($cat['id'] ?? 1);

        // President has view/export only -> attempting expenses/store MUST return 403 Forbidden
        $this->withSession($pSess)->post('expenses/store', [
            csrf_token() => csrf_hash(), 'event_id' => $evId, 'category_id' => $catId,
            'title' => 'President Blocked', 'amount' => '100', 'expense_date' => date('Y-m-d'),
        ])->assertStatus(403);

        // Teacher (with expenses.create/edit/delete) executes expense workflow:
        $tSess = $this->sess($b['teacher'], 'teacher');

        // Negative amount MUST fail on expense store
        $this->withSession($tSess)->post('expenses/store', [
            csrf_token() => csrf_hash(), 'event_id' => $evId, 'category_id' => $catId,
            'title' => 'Negative Fee', 'amount' => '-500', 'expense_date' => date('Y-m-d'),
        ])->assertRedirect();
        $this->assertSame(0, $db->table('event_expenses')->where('event_id', $evId)->countAllResults());

        // Verify store() works cleanly with valid positive amount
        $rExp1 = $this->withSession($tSess)->post('expenses/store', [
            csrf_token() => csrf_hash(), 'event_id' => $evId, 'category_id' => $catId,
            'title' => 'Stage Lighting', 'amount' => '2500.50', 'expense_date' => date('Y-m-d'), 'vendor_name' => 'LightPro',
        ]);
        $rExp1->assertRedirect();

        $this->withSession($tSess)->post('expenses/store', [
            csrf_token() => csrf_hash(), 'event_id' => $evId, 'category_id' => $catId,
            'title' => 'Catering Snacks', 'amount' => '1499.50', 'expense_date' => date('Y-m-d'), 'vendor_name' => 'FoodHub',
        ])->assertRedirect();

        $expenses = (new ExpenseModel($db))->getByEvent($evId);
        $this->assertCount(2, $expenses);

        // Attempting to update expense #0 with negative amount MUST reject
        $exp1Id = (int) $expenses[0]['id'];
        $this->withSession($tSess)->post("expenses/update/{$exp1Id}", [
            csrf_token() => csrf_hash(), 'category_id' => $catId, 'title' => 'Tampered Negative', 'amount' => '-100', 'expense_date' => date('Y-m-d'),
        ])->assertRedirect();
        $this->assertEqualsWithDelta(4000.0, array_sum(array_map(static fn ($x) => (float) $x['amount'], (new ExpenseModel($db))->getByEvent($evId))), 0.01);

        // Soft-delete one expense -> summary and dashboard subtotals MUST update consistently
        $this->withSession($tSess)->post("expenses/delete/{$exp1Id}", [csrf_token() => csrf_hash()])->assertRedirect();
        $remaining = (new ExpenseModel($db))->getByEvent($evId);
        $this->assertCount(1, $remaining);
        $presDash = (new \App\Models\EventModel($db))->getPresidentDashboardEvents($b['colHost']);
        $found = array_values(array_filter($presDash, static fn ($e) => (int) $e['id'] === $evId));
        $this->assertCount(1, $found);
        $this->assertEqualsWithDelta((float) $remaining[0]['amount'], (float) $found[0]['total_expense'], 0.01);
    }

    public function testWorkflowPrerequisitesVerificationRejectionLabSeatGuardsAndRoleIsolation(): void
    {
        try {
            $db = Database::connect();
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $b = $this->seedActorsAndBase($db);
        $now = $b['now'];

        // Seed rubric with 2 criteria (max 50 each)
        $db->table('evaluation_rubrics')->insert([
            'created_by' => $b['president']['id'],
            'title' => "Logic Rubric {$b['sfx']}", 'total_max_marks' => 100, 'is_template' => 0, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $rubricId = (int) $db->insertID();
        $db->table('rubric_criteria')->insert(['rubric_id' => $rubricId, 'criterion_name' => 'Innovation', 'max_marks' => 50, 'weightage' => 50, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $c1 = (int) $db->insertID();
        $db->table('rubric_criteria')->insert(['rubric_id' => $rubricId, 'criterion_name' => 'Execution', 'max_marks' => 50, 'weightage' => 50, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now]);
        $c2 = (int) $db->insertID();

        $db->table('events')->insert([
            'college_id' => $b['colHost'], 'created_by' => $b['president']['id'],
            'title' => "Pipeline Gate {$b['sfx']}", 'slug' => "pipe-gate-{$b['sfx']}",
            'description' => 'Full prerequisite & boundary check event', 'event_type' => 'hackathon', 'venue' => 'Hall',
            'start_date' => date('Y-m-d H:i:s', strtotime('-1 hour')),
            'end_date'   => date('Y-m-d H:i:s', strtotime('+3 days')),
            'registration_start'    => date('Y-m-d H:i:s', strtotime('-2 days')),
            'registration_deadline' => date('Y-m-d H:i:s', strtotime('+1 day')),
            'max_participants' => 50, 'total_rounds' => 1, 'status' => 'ongoing', 'approval_status' => 'approved',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $evId = (int) $db->insertID();
        $this->cleanup['events'][] = $evId;

        $db->table('event_rounds')->insert([
            'event_id' => $evId, 'round_number' => 1, 'round_name' => 'Final',
            'start_date' => $now, 'end_date' => date('Y-m-d H:i:s', strtotime('+2 days')),
            'submission_deadline' => date('Y-m-d H:i:s', strtotime('-5 minutes')), // ALREADY PASSED
            'max_marks' => 100, 'weightage' => 100, 'is_final_round' => 1, 'rubric_id' => $rubricId,
            'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $roundId = (int) $db->insertID();

        $db->table('registrations')->insert([
            'registration_code' => 'PR-' . $b['sfx'], 'event_id' => $evId, 'user_id' => $b['student1']['id'],
            'college_id' => $b['colHost'], 'kyc_status' => 'verified', 'approval_status' => 'approved',
            'created_at' => $now, 'updated_at' => $now,
        ]);

        // 1) Student post-deadline submission MUST be blocked
        $s1Sess = $this->sess($b['student1'], 'student');
        $this->withSession($s1Sess)->post('student/submissions/store', [
            csrf_token() => csrf_hash(), 'event_id' => $evId, 'round_id' => $roundId,
            'project_title' => 'Late Entry', 'project_description' => 'Trying to submit after deadline closed!',
            'github_repo_url' => 'https://github.com/example/late-entry',
        ])->assertRedirect();
        $this->assertSame(0, $db->table('project_submissions')->where('event_id', $evId)->countAllResults());

        // Extend deadline -> student submits cleanly -> president_verification_status defaults to 'pending'
        $db->table('event_rounds')->where('id', $roundId)->update(['submission_deadline' => date('Y-m-d H:i:s', strtotime('+1 day'))]);
        $this->withSession($s1Sess)->post('student/submissions/store', [
            csrf_token() => csrf_hash(), 'event_id' => $evId, 'round_id' => $roundId,
            'project_title' => 'Gatekeeper App', 'project_description' => 'Valid on-time submission waiting president review.',
            'github_repo_url' => 'https://github.com/example/gatekeeper-app',
        ])->assertRedirectTo(base_url('student/submissions'));

        $sub = $db->table('project_submissions')->where('event_id', $evId)->get()->getRowArray();
        $this->assertNotNull($sub);
        $this->assertSame('pending', $sub['president_verification_status']);
        $subId = (int) $sub['id'];

        // 2) Student CANNOT access President/Teacher/Admin routes (Role & Permission filters return 403)
        $this->withSession($s1Sess)->get('/admin/dashboard')->assertStatus(403);
        $this->withSession($s1Sess)->post("teacher/submissions/verify/{$subId}", [csrf_token() => csrf_hash()])->assertStatus(403);
        $this->withSession($s1Sess)->post("teacher/results/publish/{$evId}", [csrf_token() => csrf_hash()])->assertStatus(403);

        // 3) Teacher (non-President) CANNOT assign an unverified submission to judge
        $tSess = $this->sess($b['teacher'], 'teacher');
        $this->withSession($tSess)->post('teacher/judges/assign', [
            csrf_token() => csrf_hash(), 'judge_user_id' => $b['judgeExt1']['id'], 'submission_id' => $subId,
        ])->assertRedirect();
        $this->assertSame(0, $db->table('judge_assignments')->where('submission_id', $subId)->countAllResults());

        // 4) Publishing results BEFORE calculation MUST fail cleanly (0 published_results)
        $pSess = $this->sess($b['president'], 'college_president');
        $this->withSession($pSess)->post("teacher/results/publish/{$evId}", [csrf_token() => csrf_hash()])->assertRedirect();
        $this->assertSame(0, $db->table('published_results')->where('event_id', $evId)->countAllResults());

        // 5) President COI check blocks same-college judge unless forced, then verifies & forwards to external judge
        $this->withSession($pSess)->post("teacher/submissions/forward-judge/{$subId}", [
            csrf_token() => csrf_hash(), 'judge_user_id' => $b['judgeHost']['id'],
        ])->assertRedirect();
        $this->assertSame(0, $db->table('judge_assignments')->where('submission_id', $subId)->countAllResults());

        $this->withSession($pSess)->post("teacher/submissions/forward-judge/{$subId}", [
            csrf_token() => csrf_hash(), 'judge_user_id' => $b['judgeExt1']['id'],
        ])->assertRedirect();
        $assign = $db->table('judge_assignments')->where(['submission_id' => $subId, 'judge_user_id' => $b['judgeExt1']['id']])->get()->getRowArray();
        $this->assertNotNull($assign);
        $aid = (int) $assign['id'];

        // 6) Judge2 CANNOT evaluate or submit Judge1's assignment (cross-user isolation)
        $j2Sess = $this->sess($b['judgeExt2'], 'judge');
        $this->withSession($j2Sess)->get("judge/evaluate/{$aid}")->assertRedirectTo(base_url('judge/evaluations'));
        $this->withSession($j2Sess)->post("judge/evaluate/{$aid}", [
            csrf_token() => csrf_hash(), 'action_mode' => 'lock', 'marks' => [$c1 => '40', $c2 => '40'],
        ])->assertRedirectTo(base_url('judge/evaluations'));
        $this->assertSame('assigned', $db->table('judge_assignments')->where('id', $aid)->get()->getRowArray()['assignment_status']);

        // 7) Out-of-bounds score (> 50 or < 0) and missing criterion on lock MUST be rejected
        $j1Sess = $this->sess($b['judgeExt1'], 'judge');
        $this->withSession($j1Sess)->post("judge/evaluate/{$aid}", [
            csrf_token() => csrf_hash(), 'action_mode' => 'lock', 'marks' => [$c1 => '55', $c2 => '40'],
        ])->assertRedirect();
        $this->assertSame('assigned', $db->table('judge_assignments')->where('id', $aid)->get()->getRowArray()['assignment_status']);

        $this->withSession($j1Sess)->post("judge/evaluate/{$aid}", [
            csrf_token() => csrf_hash(), 'action_mode' => 'lock', 'marks' => [$c1 => '40'], // c2 missing on lock
        ])->assertRedirect();
        $this->assertSame('assigned', $db->table('judge_assignments')->where('id', $aid)->get()->getRowArray()['assignment_status']);

        // 8) If President rejects submission back to student, judge CANNOT lock evaluation on it
        $this->withSession($pSess)->post("teacher/submissions/reject-verification/{$subId}", [
            csrf_token() => csrf_hash(), 'president_remarks' => 'Broken demo link',
        ])->assertRedirect();
        $this->withSession($j1Sess)->post("judge/evaluate/{$aid}", [
            csrf_token() => csrf_hash(), 'action_mode' => 'lock', 'marks' => [$c1 => '45', $c2 => '45'],
        ])->assertRedirect();
        $this->assertSame('assigned', $db->table('judge_assignments')->where('id', $aid)->get()->getRowArray()['assignment_status']);

        // President re-verifies -> Judge1 locks valid score (45 + 42 = 87) -> second lock attempt blocked
        $this->withSession($pSess)->post("teacher/submissions/verify/{$subId}", [csrf_token() => csrf_hash()])->assertRedirect();
        $this->withSession($j1Sess)->post("judge/evaluate/{$aid}", [
            csrf_token() => csrf_hash(), 'action_mode' => 'lock', 'marks' => [$c1 => '45', $c2 => '42'], 'overall_feedback' => 'Strong architecture',
        ])->assertRedirect();
        $this->assertSame('submitted', $db->table('judge_assignments')->where('id', $aid)->get()->getRowArray()['assignment_status']);

        // Second edit blocked (tamper protection)
        $this->withSession($j1Sess)->post("judge/evaluate/{$aid}", [
            csrf_token() => csrf_hash(), 'action_mode' => 'lock', 'marks' => [$c1 => '10', $c2 => '10'],
        ])->assertRedirect();
        $this->assertEqualsWithDelta(87.0, (float) $db->table('evaluation_feedback')->where('assignment_id', $aid)->get()->getRowArray()['total_score'], 0.01);

        // 9) Student marks MUST remain hidden BEFORE publish, then revealed AFTER calculate + approveAndPublish
        $preMarks = $this->withSession($s1Sess)->get('student/results');
        $preMarks->assertOK();
        $this->assertStringNotContainsString('Strong architecture', $preMarks->getBody());

        $this->withSession($pSess)->post("teacher/results/calculate/{$evId}", [csrf_token() => csrf_hash()])->assertRedirect();
        $this->withSession($pSess)->post("teacher/results/publish/{$evId}", [csrf_token() => csrf_hash()])->assertRedirect();

        $postMarks = $this->withSession($s1Sess)->get('student/results');
        $postMarks->assertOK();
        $this->assertStringContainsString('Strong architecture', $postMarks->getBody());

        // 10) Certificate revocation blocks student PDF download + cross-student download + verify-certificate reflects 'Revoked'
        $certUid = 'CERT-BL-' . $b['sfx'];
        $db->table('certificates')->insert([
            'certificate_uid' => $certUid, 'verification_token' => hash('sha256', $certUid),
            'event_id' => $evId, 'user_id' => $b['student1']['id'], 'category' => 'first_place',
            'holder_name' => $b['student1']['name'], 'recipient_email' => $b['student1']['email'],
            'college_name' => 'Logic College', 'event_name' => "Pipeline Gate {$b['sfx']}",
            'achievement_title' => 'First Place Winner', 'status' => 'valid', 'approval_status' => 'approved',
            'dispatched_to_portal' => 1, 'issued_by' => $b['president']['id'], 'issued_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $certId = (int) $db->insertID();

        // Another student CANNOT download student1's certificate (403)
        $this->withSession($this->sess($b['student2'], 'student'))->get("certificates/download/{$certId}")->assertStatus(403);

        // Public verify valid initially
        $v1 = $this->get('verify-certificate?uid=' . urlencode($certUid));
        $v1->assertOK();
        $v1->assertSee($b['student1']['name']);

        // Revoke certificate -> student1 download blocked (403) & verify shows Revoked
        $this->withSession($pSess)->post("certificates/revoke/{$certId}", [csrf_token() => csrf_hash(), 'reason' => 'Rules breach'])->assertRedirect();
        $this->withSession($s1Sess)->get("certificates/download/{$certId}")->assertStatus(403);

        $v2 = $this->get('verify-certificate?uid=' . urlencode($certUid));
        $v2->assertOK();
        $v2->assertSee('REVOKED CERTIFICATE');
        $v2->assertSee('Rules breach');

        // 11) Lab manualAssign MUST block assigning onto disabled/unavailable workstation (`is_available = 0`)
        $db->table('laboratories')->insert([
            'college_id' => $b['colHost'], 'name' => "Test Lab {$b['sfx']}", 'room_code' => "TL{$b['sfx']}",
            'rows_count' => 1, 'cols_count' => 2, 'total_capacity' => 2, 'available_systems' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $labId = (int) $db->insertID();
        $db->table('laboratory_seats')->insert([
            'laboratory_id' => $labId, 'seat_label' => 'A1', 'row_num' => 1, 'col_num' => 1,
            'seat_type' => 'participant', 'is_available' => 0,
        ]);
        $brokenSeatId = (int) $db->insertID();

        $this->withSession($pSess)->post('laboratories/manual-assign', [
            csrf_token() => csrf_hash(), 'event_id' => $evId, 'seat_id' => $brokenSeatId, 'user_id' => $b['student1']['id'],
        ])->assertRedirect();
        $this->assertSame(0, $db->table('laboratory_allocations')->where('seat_id', $brokenSeatId)->countAllResults());

        // Cleanup synthetic rubric & lab
        $db->table('laboratory_seats')->where('laboratory_id', $labId)->delete();
        $db->table('laboratories')->where('id', $labId)->delete();
        $db->table('rubric_criteria')->where('rubric_id', $rubricId)->delete();
        $db->table('evaluation_rubrics')->where('id', $rubricId)->delete();
    }
}

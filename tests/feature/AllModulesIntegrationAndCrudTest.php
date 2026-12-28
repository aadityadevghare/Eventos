<?php

namespace Tests\Feature;

use App\Services\AuthService;
use App\Services\FileUploadService;
use App\Services\NotificationService;
use App\Services\SubmissionIntegrityService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/**
 * End-to-end integration tests across Auth, SEO, Verification, Duplicate Detection,
 * Expense Cleanup, Notifications, and Data Integrity using isolated auto-cleaned DB records.
 */
class AllModulesIntegrationAndCrudTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    /** @var array<string, list<int>> */
    private array $cleanup = [
        'users'               => [],
        'colleges'            => [],
        'events'              => [],
        'event_rounds'        => [],
        'registrations'       => [],
        'project_submissions' => [],
        'event_expenses'      => [],
        'notifications'       => [],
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
            // Handled per-test via markTestSkipped when MySQL is unavailable
        }
    }

    protected function tearDown(): void
    {
        try {
            $db = Database::connect();
            if ($this->cleanup['notifications'] !== []) {
                $db->table('notifications')->whereIn('id', $this->cleanup['notifications'])->delete();
            }
            if ($this->cleanup['event_expenses'] !== []) {
                $db->table('expense_attachments')->whereIn('expense_id', $this->cleanup['event_expenses'])->delete();
                $db->table('event_expenses')->whereIn('id', $this->cleanup['event_expenses'])->delete();
            }
            if ($this->cleanup['project_submissions'] !== []) {
                $db->table('duplicate_detection_logs')->whereIn('submission_id', $this->cleanup['project_submissions'])->delete();
                $db->table('submission_flags')->whereIn('submission_id', $this->cleanup['project_submissions'])->delete();
                $db->table('submission_versions')->whereIn('submission_id', $this->cleanup['project_submissions'])->delete();
                $db->table('project_submissions')->whereIn('id', $this->cleanup['project_submissions'])->delete();
            }
            if ($this->cleanup['registrations'] !== []) {
                $db->table('registrations')->whereIn('id', $this->cleanup['registrations'])->delete();
            }
            if ($this->cleanup['event_rounds'] !== []) {
                $db->table('event_rounds')->whereIn('id', $this->cleanup['event_rounds'])->delete();
            }
            if ($this->cleanup['events'] !== []) {
                $db->table('event_settings')->whereIn('event_id', $this->cleanup['events'])->delete();
                $db->table('events')->whereIn('id', $this->cleanup['events'])->delete();
            }
            if ($this->cleanup['users'] !== []) {
                $db->table('login_logs')->whereIn('user_id', $this->cleanup['users'])->delete();
                $db->table('user_sessions')->whereIn('user_id', $this->cleanup['users'])->delete();
                $db->table('audit_logs')->whereIn('user_id', $this->cleanup['users'])->delete();
                $db->table('users')->whereIn('id', $this->cleanup['users'])->delete();
            }
            if ($this->cleanup['colleges'] !== []) {
                $db->table('colleges')->whereIn('id', $this->cleanup['colleges'])->delete();
            }
        } catch (\Throwable $e) {
            // Non-blocking cleanup
        }
        session()->destroy();
        parent::tearDown();
    }

    public function testSeoEndpointsAndInvalidCertificateVerification(): void
    {
        $robots = $this->get('/robots.txt');
        $robots->assertOK();
        $this->assertStringContainsString('Disallow: /admin/', (string) $robots->response()->getBody());

        $sitemap = $this->get('/sitemap.xml');
        $sitemap->assertOK();
        $this->assertStringContainsString('<urlset', (string) $sitemap->response()->getBody());

        $llms = $this->get('/llms.txt');
        $llms->assertOK();
        $this->assertStringContainsString('OUTPLAY', (string) $llms->response()->getBody());

        $verify = $this->get('/verify-certificate/NON-EXISTENT-CERT-99999');
        $verify->assertOK();
        $verify->assertSee('OUTPLAY');
    }

    public function testAuthLoginFailureInactiveAccountAndSuccessLifecycle(): void
    {
        try {
            $db = Database::connect();
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $role = $db->table('roles')->where('name', 'student')->get()->getRowArray();
        $this->assertNotNull($role);

        $suffix   = bin2hex(random_bytes(4));
        $email    = "qa.auth.{$suffix}@gmail.com";
        $password = 'QaPass#2026!';
        $now      = date('Y-m-d H:i:s');

        $db->table('users')->insert([
            'role_id'           => (int) $role['id'],
            'name'              => 'QA Auth User',
            'username'          => 'qa_auth_' . $suffix,
            'email'             => $email,
            'password_hash'     => password_hash($password, PASSWORD_DEFAULT),
            'is_active'         => 0,
            'email_verified_at' => $now,
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);
        $userId                  = (int) $db->insertID();
        $this->cleanup['users'][] = $userId;

        $auth = new AuthService($db);

        // Wrong password fails
        $badPwd = $auth->attemptLogin($email, 'WrongPassword!');
        $this->assertFalse($badPwd['ok']);

        // Deactivated verified account fails with clear message
        $inactive = $auth->attemptLogin($email, $password);
        $this->assertFalse($inactive['ok']);
        $this->assertStringContainsString('deactivated', strtolower((string) $inactive['message']));

        // Activate account -> login succeeds & validateActiveSession returns valid
        $db->table('users')->where('id', $userId)->update(['is_active' => 1]);
        $ok = $auth->attemptLogin($email, $password);
        $this->assertTrue($ok['ok'], $ok['message'] ?? '');
        $this->assertTrue((bool) session()->get('auth_logged_in'));

        $activeCheck = $auth->validateActiveSession();
        $this->assertTrue($activeCheck['valid']);

        // Logout revokes session
        $auth->logout('QA sign-out');
        $this->assertFalse((bool) session()->get('auth_logged_in'));
    }

    public function testSubmissionDuplicateDetectionAndExpenseAttachmentCleanup(): void
    {
        try {
            $db = Database::connect();
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $now        = date('Y-m-d H:i:s');
        $suffix     = bin2hex(random_bytes(3));
        $studentRol = $db->table('roles')->where('name', 'student')->get()->getRowArray();
        $catRow     = $db->table('expense_categories')->limit(1)->get()->getRowArray();

        $db->table('colleges')->insert([
            'name'       => 'QA Test College ' . $suffix,
            'code'       => 'QAC' . strtoupper($suffix),
            'is_active'  => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $collegeId                   = (int) $db->insertID();
        $this->cleanup['colleges'][] = $collegeId;

        $userIds = [];
        for ($i = 1; $i <= 2; $i++) {
            $db->table('users')->insert([
                'role_id'           => (int) $studentRol['id'],
                'college_id'        => $collegeId,
                'name'              => "QA Sub User {$i}",
                'username'          => "qa_sub_{$suffix}_{$i}",
                'email'             => "qa.sub.{$suffix}.{$i}@gmail.com",
                'password_hash'     => password_hash('QaPass#123', PASSWORD_DEFAULT),
                'is_active'         => 1,
                'email_verified_at' => $now,
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
            $uid                     = (int) $db->insertID();
            $this->cleanup['users'][] = $uid;
            $userIds[$i]              = $uid;
        }
        $userId = $userIds[1];

        $db->table('events')->insert([
            'college_id'            => $collegeId,
            'title'                 => 'QA Integrity Event ' . $suffix,
            'slug'                  => 'qa-integrity-' . $suffix,
            'description'           => 'Automated QA test event',
            'event_type'            => 'hackathon',
            'venue'                 => 'Lab QA',
            'start_date'            => date('Y-m-d H:i:s', strtotime('+1 day')),
            'end_date'              => date('Y-m-d H:i:s', strtotime('+2 days')),
            'registration_start'    => date('Y-m-d H:i:s', strtotime('-1 day')),
            'registration_deadline' => date('Y-m-d H:i:s', strtotime('+1 day')),
            'status'                => 'ongoing',
            'approval_status'       => 'approved',
            'is_active'             => 1,
            'created_by'            => $userId,
            'created_at'            => $now,
            'updated_at'            => $now,
        ]);
        $eventId                   = (int) $db->insertID();
        $this->cleanup['events'][] = $eventId;

        $db->table('event_rounds')->insert([
            'event_id'     => $eventId,
            'round_number' => 1,
            'round_name'   => 'QA Round 1',
            'status'       => 'active',
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);
        $roundId                         = (int) $db->insertID();
        $this->cleanup['event_rounds'][] = $roundId;

        // Two registrations + submissions with matching normalized GitHub repo URL
        $subIds = [];
        for ($i = 1; $i <= 2; $i++) {
            $db->table('registrations')->insert([
                'event_id'          => $eventId,
                'user_id'           => $userIds[$i],
                'registration_code' => 'REG-QA-' . $suffix . '-' . $i,
                'registration_type' => 'individual',
                'approval_status'   => 'approved',
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
            $regId                          = (int) $db->insertID();
            $this->cleanup['registrations'][] = $regId;

            $db->table('project_submissions')->insert([
                'event_id'                      => $eventId,
                'round_id'                      => $roundId,
                'team_id'                       => null,
                'user_id'                       => $userIds[$i],
                'submission_code'               => 'SUB-QA-' . $suffix . '-' . $i,
                'anonymous_eval_code'           => 'EVAL-QA-' . $suffix . '-' . $i,
                'project_title'                 => 'Smart Campus Assistant',
                'project_description'           => 'Automated campus competition assistant using AI workflows and lab allocations.',
                'github_repo_url'               => $i === 1 ? 'https://github.com/outplay/qa-project.git' : 'http://www.github.com/outplay/qa-project/',
                'status'                        => 'submitted',
                'president_verification_status' => 'pending',
                'created_at'                    => $now,
                'updated_at'                    => $now,
            ]);
            $subId                                  = (int) $db->insertID();
            $this->cleanup['project_submissions'][] = $subId;
            $subIds[]                               = $subId;
        }

        $flagsAdded = (new SubmissionIntegrityService($db))->runDuplicateChecks($subIds[1]);
        $this->assertGreaterThanOrEqual(2, $flagsAdded);

        // Notification creation & read mark check
        $notifSvc = new NotificationService($db);
        $notifSvc->send($userId, 'QA Notification', 'Verified automated notification delivery.', 'info', $eventId, '/student/dashboard');
        $row = $db->table('notifications')->where('user_id', $userId)->orderBy('id', 'DESC')->get()->getRowArray();
        $this->assertNotNull($row);
        $this->cleanup['notifications'][] = (int) $row['id'];
        $this->assertSame(0, (int) $row['is_read']);

        // Expense attachment cleanup check via FileUploadService
        if ($catRow) {
            $db->table('event_expenses')->insert([
                'event_id'     => $eventId,
                'category_id'  => (int) $catRow['id'],
                'title'        => 'QA Banner Print',
                'amount'       => 450.00,
                'expense_date' => date('Y-m-d'),
                'created_by'   => $userId,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
            $expId                           = (int) $db->insertID();
            $this->cleanup['event_expenses'][] = $expId;

            $rel = 'expenses/_qa_bill_' . $suffix . '.pdf';
            $abs = rtrim(WRITEPATH, '/\\') . '/uploads/' . $rel;
            if (! is_dir(dirname($abs))) {
                @mkdir(dirname($abs), 0775, true);
            }
            file_put_contents($abs, '%PDF-1.4 qa');
            $db->table('expense_attachments')->insert([
                'expense_id'        => $expId,
                'file_path'         => $rel,
                'original_filename' => 'qa_bill.pdf',
                'mime_type'         => 'application/pdf',
                'file_size'         => 11,
                'uploaded_by'       => $userId,
                'created_at'        => $now,
            ]);

            (new FileUploadService($db))->deletePrivate($rel);
            $this->assertFileDoesNotExist($abs);
        }
    }

    public function testDatabaseTransactionsRollbackAndForeignKeyIntegrity(): void
    {
        try {
            $db = Database::connect();
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $suffix = bin2hex(random_bytes(4));
        $now    = date('Y-m-d H:i:s');
        $code   = 'TXCOL' . strtoupper($suffix);

        // 1. Transaction rollback guarantees zero partial writes remain
        $db->transBegin();
        $db->table('colleges')->insert([
            'name'       => 'QA Rollback College ' . $suffix,
            'code'       => $code,
            'is_active'  => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->assertNotNull($db->table('colleges')->where('code', $code)->get()->getRowArray());
        $db->transRollback();
        $this->assertNull($db->table('colleges')->where('code', $code)->get()->getRowArray());

        // 2. Foreign key constraint prevents inserting user with non-existent role_id
        $fkFailed = false;
        try {
            $db->table('users')->insert([
                'role_id'       => 999999,
                'name'          => 'Bad FK User',
                'username'      => 'bad_fk_' . $suffix,
                'email'         => "bad.fk.{$suffix}@gmail.com",
                'password_hash' => password_hash('Secret#123', PASSWORD_DEFAULT),
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
        } catch (\Throwable $e) {
            $fkFailed = true;
        }
        $this->assertTrue($fkFailed, 'Expected foreign key constraint to reject nonexistent role_id.');
    }
}

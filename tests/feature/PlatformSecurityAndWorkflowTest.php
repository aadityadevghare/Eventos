<?php

namespace Tests\Feature;

use App\Services\GmailOtpService;
use App\Services\LabAiAnalyzerService;
use App\Services\QrAndPdfService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/**
 * Integration, Security & AI Verification Test Suite.
 */
class PlatformSecurityAndWorkflowTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    // =========================================================================
    // SECTION 1: PUBLIC PAGES & GUEST AUTH ROUTES
    // =========================================================================
    public function testPublicPagesRenderWithoutFatalErrors(): void
    {
        $this->get('/')->assertOK();
        $this->get('/login')->assertOK();
        $this->get('/register')->assertOK();
        $this->get('/staff-portal-login')->assertOK();
        $this->get('/super-vault-login')->assertOK();
        $this->get('/verify-email')->assertOK();
        $this->get('/forgot-password')->assertOK();
        $this->get('/reset-password')->assertOK();
        $this->get('/verify-certificate')->assertOK();
    }

    // =========================================================================
    // SECTION 2: AUTHENTICATION & ROLE BOUNDARY PROTECTION
    // =========================================================================
    public function testUnauthenticatedUsersRedirectFromProtectedRoutes(): void
    {
        $routes = [
            '/admin/dashboard',
            '/president/dashboard',
            '/teacher/dashboard',
            '/judge/dashboard',
            '/student/dashboard',
            '/passes/scanner',
        ];

        foreach ($routes as $route) {
            $this->get($route)->assertRedirectTo(base_url('login'));
        }
    }

    public function testTeacherCannotAccessSuperAdminRoutes(): void
    {
        $filter = new \App\Filters\RoleFilter();
        session()->set([
            'auth_logged_in'     => true,
            'auth_user_id'       => 999,
            'auth_role'          => 'teacher',
            'auth_role_display'  => 'Teacher / Coordinator',
            'auth_last_activity' => time(),
        ]);

        $resp = $filter->before(service('request'), ['super_admin']);
        $this->assertNotNull($resp);
        $this->assertSame(403, $resp->getStatusCode());
    }

    // =========================================================================
    // SECTION 3: QR CODE, DOMPDF & GMAIL OTP HASHING
    // =========================================================================
    public function testQrPdfAndGmailOtpServices(): void
    {
        $svc = new QrAndPdfService();
        $qr  = $svc->generateQrDataUri('CERT-DRISHYA-TEST');
        $this->assertStringStartsWith('data:image/png;base64,', $qr);

        $pdf = $svc->renderPdfBytes('<html><body><h1>Drishya Test PDF</h1></body></html>');
        $this->assertStringStartsWith('%PDF-', $pdf);

        $otpSvc = new GmailOtpService();
        $otp    = $otpSvc->generateOtp();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $otp);
        $this->assertTrue(hash_equals($otpSvc->hashOtp($otp, 'test@gmail.com'), $otpSvc->hashOtp($otp, 'TEST@GMAIL.COM')));
    }

    // =========================================================================
    // SECTION 4: AI LAB IMAGE ANALYZER (REJECT UNCLEAR vs ACCEPT STRUCTURED)
    // =========================================================================
    public function testAiLabImageAnalyzerRejectsDarkBlankAndAcceptsClearLayout(): void
    {
        $analyzer = new LabAiAnalyzerService();

        // 1. Create a pitch-dark image (should be rejected with visibility error)
        $darkPath = sys_get_temp_dir() . '/test_dark_lab.png';
        $darkImg  = imagecreatetruecolor(640, 480);
        imagefill($darkImg, 0, 0, imagecolorallocate($darkImg, 5, 5, 5));
        imagepng($darkImg, $darkPath);
        imagedestroy($darkImg);

        $resDark = $analyzer->analyzeLabImage($darkPath);
        @unlink($darkPath);
        $this->assertFalse($resDark['ok']);
        $this->assertNotEmpty($resDark['reason']);

        // 2. Create a clear structured lab blueprint image (should pass)
        $goodPath = sys_get_temp_dir() . '/test_good_lab.png';
        $goodImg  = imagecreatetruecolor(800, 600);
        imagefill($goodImg, 0, 0, imagecolorallocate($goodImg, 240, 244, 248));
        $deskColor = imagecolorallocate($goodImg, 30, 58, 138);
        for ($r = 0; $r < 4; $r++) {
            for ($c = 0; $c < 5; $c++) {
                imagefilledrectangle($goodImg, 60 + $c * 140, 80 + $r * 120, 150 + $c * 140, 140 + $r * 120, $deskColor);
            }
        }
        imagepng($goodImg, $goodPath);
        imagedestroy($goodImg);

        $resGood = $analyzer->analyzeLabImage($goodPath);
        @unlink($goodPath);
        $this->assertTrue($resGood['ok']);
        $this->assertGreaterThanOrEqual(4, $resGood['recommended_rows']);
        $this->assertGreaterThanOrEqual(4, $resGood['recommended_cols']);
    }

    // =========================================================================
    // SECTION 5: CLEAN DATABASE SCHEMA & ZERO SAMPLE USERS CHECK
    // =========================================================================
    public function testDatabaseCleanSchemaAndRolesWhenMysqlIsAvailable(): void
    {
        try {
            $db = Database::connect('default');
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable in test runner: ' . $e->getMessage());
            return;
        }

        $rolesCount = $db->table('roles')->countAllResults();
        $this->assertSame(6, $rolesCount);

        $catCount = $db->table('event_categories')->countAllResults();
        $this->assertGreaterThanOrEqual(3, $catCount);
    }

    // =========================================================================
    // SECTION 6: SEO, AEO, AUTHOR CREDITS & CODE CONCEALMENT
    // =========================================================================
    public function testSeoAeoAuthorCreditsAndConcealment(): void
    {
        $home = $this->get('/');
        $home->assertOK();
        $html = $home->getBody();

        $this->assertStringContainsString('AADITYA SANTOSH DEVGHARE', $html);
        $this->assertStringContainsString('SONAL KAMLESH TRIPATHI', $html);
        $this->assertStringContainsString('application/ld+json', $html);
        $this->assertStringContainsString('SoftwareApplication', $html);
        $this->assertStringContainsString('FAQPage', $html);
        $this->assertStringContainsString('rel="canonical"', $html);
        $this->assertStringNotContainsString('secretStaffTrigger', $html);
        $this->assertStringNotContainsString('secretSuperTrigger', $html);
        $this->assertStringNotContainsString('Hidden Portal Entry Triggers', $html);
        $this->assertStringNotContainsString('debugbar_loader', $html);
        $this->assertStringNotContainsString('<!-- SECTION', $html);

        $robots = $this->get('/robots.txt');
        $robots->assertOK();
        $this->assertStringContainsString('Disallow: /super-vault-login', $robots->getBody());
        $this->assertStringContainsString('Disallow: /staff-portal-login', $robots->getBody());
        $this->assertStringContainsString('Sitemap:', $robots->getBody());

        $sitemap = $this->get('/sitemap.xml');
        $sitemap->assertOK();
        $this->assertStringContainsString('<urlset', $sitemap->getBody());
        $this->assertStringContainsString('/verify-certificate', $sitemap->getBody());

        $llms = $this->get('/llms.txt');
        $llms->assertOK();
        $this->assertStringContainsString('AADITYA SANTOSH DEVGHARE', $llms->getBody());
        $this->assertStringContainsString('SONAL KAMLESH TRIPATHI', $llms->getBody());
    }

    // =========================================================================
    // SECTION 7: SUPER ADMIN PORTAL PERSISTENCE & SESSION STORAGE
    // =========================================================================
    public function testSuperAdminAccountPersistsAndAuthenticatesWithSessionsTable(): void
    {
        try {
            $db = Database::connect('default');
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable in test runner: ' . $e->getMessage());
            return;
        }

        $this->assertTrue($db->tableExists('ci_sessions'), 'ci_sessions table must exist for cross-container sessions');

        $role = $db->table('roles')->where('name', 'super_admin')->get()->getRowArray();
        $this->assertNotEmpty($role);

        $tmpEmail = 'tmp_super_' . time() . '@test.outplay.local';
        $tmpUser  = 'tmp_super_' . time();
        $now      = date('Y-m-d H:i:s');

        $db->table('users')->insert([
            'role_id'           => (int) $role['id'],
            'name'              => 'Test Super Admin',
            'email'             => $tmpEmail,
            'username'          => $tmpUser,
            'password_hash'     => password_hash('SecretPass123!', PASSWORD_BCRYPT),
            'is_active'         => 1,
            'email_verified_at' => $now,
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);
        $tmpId = (int) $db->insertID();

        try {
            $count = $db->table('users u')
                ->join('roles r', 'r.id = u.role_id')
                ->where('r.name', 'super_admin')
                ->where('u.is_active', 1)
                ->where('u.deleted_at IS NULL', null, false)
                ->countAllResults();
            $this->assertGreaterThanOrEqual(1, $count);

            $auth  = new \App\Services\AuthService($db);
            $byEmail = $auth->attemptLogin($tmpEmail, 'SecretPass123!');
            $this->assertTrue($byEmail['ok']);
            $this->assertSame(base_url('admin/dashboard'), $byEmail['redirect']);

            $auth->logout('Test cleanup logout');

            $byUsername = $auth->attemptLogin($tmpUser, 'SecretPass123!');
            $this->assertTrue($byUsername['ok']);
            $this->assertSame(base_url('admin/dashboard'), $byUsername['redirect']);

            $sessCount = $db->table('user_sessions')->where('user_id', $tmpId)->countAllResults();
            $this->assertGreaterThanOrEqual(2, $sessCount);
        } finally {
            $db->table('login_logs')->where('email_or_username', $tmpEmail)->orWhere('email_or_username', $tmpUser)->delete();
            $db->table('audit_logs')->where('user_id', $tmpId)->delete();
            $db->table('user_sessions')->where('user_id', $tmpId)->delete();
            $db->table('users')->where('id', $tmpId)->delete();
        }
    }
}

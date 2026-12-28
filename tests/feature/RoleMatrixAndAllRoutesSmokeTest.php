<?php

namespace Tests\Feature;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/**
 * Exhaustive Role-Based Access Control (RBAC), Security Header, Route Rendering,
 * and Invalid-ID Error Handling test across all 6 OUTPLAY user roles.
 */
class RoleMatrixAndAllRoutesSmokeTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    /** @var array<string, int> */
    private array $tempUsers = [];

    protected function setUp(): void
    {
        parent::setUp();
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
            // Handled gracefully per test
        }
    }

    protected function tearDown(): void
    {
        try {
            $db  = Database::connect();
            $ids = array_values($this->tempUsers);
            if ($ids !== []) {
                $db->table('audit_logs')->whereIn('user_id', $ids)->delete();
                $db->table('users')->whereIn('id', $ids)->delete();
            }
        } catch (\Throwable $e) {
            // Non-blocking cleanup
        }
        session()->destroy();
        parent::tearDown();
    }

    public function testAllSixRolesRenderAuthorizedRoutesAndBlockUnauthorizedPortals(): void
    {
        try {
            $db = Database::connect();
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        if (! $db->tableExists('users') || ! $db->tableExists('roles')) {
            $this->markTestSkipped('Test database tables not migrated yet.');
            return;
        }

        $collegeRow = $db->table('colleges')->where('deleted_at IS NULL', null, false)->limit(1)->get()->getRowArray();
        $collegeId  = $collegeRow ? (int) $collegeRow['id'] : null;

        $roleConfigs = [
            'super_admin' => [
                'allow' => [
                    '/admin/dashboard', '/admin/settings', '/admin/users', '/admin/colleges',
                    '/admin/expense-categories', '/admin/audit-logs', '/president/dashboard',
                    '/teacher/dashboard', '/teacher/workflow', '/teacher/events', '/teacher/events/create',
                    '/teacher/participants', '/teacher/submissions', '/teacher/rubrics', '/teacher/results',
                    '/laboratories', '/certificates', '/expenses', '/core', '/meetings', '/reports',
                    '/chatbot/manage', '/notifications', '/profile',
                ],
                'deny' => [],
            ],
            'college_president' => [
                'allow' => [
                    '/president/dashboard', '/teacher/dashboard', '/teacher/workflow',
                    '/teacher/events', '/teacher/submissions', '/core', '/meetings', '/reports',
                    '/notifications', '/profile',
                ],
                'deny' => ['/admin/dashboard', '/admin/settings', '/judge/evaluations'],
            ],
            'teacher' => [
                'allow' => [
                    '/teacher/dashboard', '/teacher/workflow', '/teacher/events', '/teacher/events/create',
                    '/teacher/participants', '/teacher/submissions', '/teacher/rubrics', '/teacher/results',
                    '/laboratories', '/certificates', '/expenses', '/core', '/meetings', '/reports',
                    '/notifications', '/profile',
                ],
                'deny' => ['/admin/dashboard', '/admin/settings', '/president/dashboard', '/judge/evaluations'],
            ],
            'judge' => [
                'allow' => ['/judge/dashboard', '/judge/evaluations', '/notifications', '/profile'],
                'deny'  => ['/admin/dashboard', '/admin/settings', '/teacher/events', '/expenses', '/core'],
            ],
            'student' => [
                'allow' => [
                    '/student/dashboard', '/student/events', '/student/teams', '/student/submissions',
                    '/student/passes', '/student/results', '/student/certificates', '/laboratories/viewer',
                    '/notifications', '/profile',
                ],
                'deny' => ['/admin/dashboard', '/admin/settings', '/teacher/events', '/judge/evaluations', '/expenses', '/core'],
            ],
            'verifier' => [
                'allow' => ['/passes/scanner', '/passes/checkins', '/notifications', '/profile'],
                'deny'  => ['/admin/dashboard', '/admin/settings', '/teacher/events', '/expenses'],
            ],
        ];

        $now    = date('Y-m-d H:i:s');
        $suffix = bin2hex(random_bytes(3));

        foreach ($roleConfigs as $roleName => $matrix) {
            $roleRow = $db->table('roles')->where('name', $roleName)->get()->getRowArray();
            $this->assertNotNull($roleRow, "Missing role: {$roleName}");

            $db->table('users')->insert([
                'role_id'           => (int) $roleRow['id'],
                'college_id'        => $roleName === 'super_admin' ? null : $collegeId,
                'name'              => 'QA ' . ucfirst($roleName),
                'username'          => 'qa_' . $roleName . '_' . $suffix,
                'email'             => "qa.{$roleName}.{$suffix}@gmail.com",
                'password_hash'     => password_hash('QaRole#2026!', PASSWORD_DEFAULT),
                'is_active'         => 1,
                'email_verified_at' => $now,
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
            $uid                        = (int) $db->insertID();
            $this->tempUsers[$roleName] = $uid;

            $sessData = [
                'auth_logged_in'     => true,
                'auth_user_id'       => $uid,
                'auth_name'          => 'QA ' . ucfirst($roleName),
                'auth_email'         => "qa.{$roleName}.{$suffix}@gmail.com",
                'auth_username'      => 'qa_' . $roleName . '_' . $suffix,
                'auth_role'          => $roleName,
                'auth_role_display'  => (string) $roleRow['display_name'],
                'auth_college_id'    => $roleName === 'super_admin' ? null : $collegeId,
                'auth_college_name'  => $collegeRow['name'] ?? '',
                'auth_permissions'   => [],
                'auth_last_activity' => time(),
            ];

            foreach ($matrix['allow'] as $route) {
                $res = $this->withSession($sessData)->get($route);
                $code = $res->response()->getStatusCode();
                $this->assertContains(
                    $code,
                    [200, 302],
                    "Role {$roleName} failed route {$route} with HTTP {$code}"
                );
                if ($code === 200) {
                    $body = (string) $res->response()->getBody();
                    $this->assertStringNotContainsString('Whoops!', $body, "Whoops rendered on {$route} for {$roleName}");
                }
            }

            foreach ($matrix['deny'] as $deniedRoute) {
                $res  = $this->withSession($sessData)->get($deniedRoute);
                $code = $res->response()->getStatusCode();
                $this->assertTrue(
                    in_array($code, [302, 403], true),
                    "Role {$roleName} unexpectedly accessed {$deniedRoute} with HTTP {$code}"
                );
            }
        }
    }

    public function testInvalidResourceIdsHandleGracefullyWithoutCrash(): void
    {
        try {
            $db = Database::connect();
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        if (! $db->tableExists('users') || ! $db->tableExists('roles')) {
            $this->markTestSkipped('Test database tables not migrated yet.');
            return;
        }

        $roleRow = $db->table('roles')->where('name', 'super_admin')->get()->getRowArray();
        $now     = date('Y-m-d H:i:s');
        $suffix  = bin2hex(random_bytes(3));
        $db->table('users')->insert([
            'role_id'           => (int) $roleRow['id'],
            'name'              => 'QA Admin Edges',
            'username'          => 'qa_edge_' . $suffix,
            'email'             => "qa.edge.{$suffix}@gmail.com",
            'password_hash'     => password_hash('QaEdge#2026!', PASSWORD_DEFAULT),
            'is_active'         => 1,
            'email_verified_at' => $now,
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);
        $uid                        = (int) $db->insertID();
        $this->tempUsers['edge_sa'] = $uid;

        $sess = [
            'auth_logged_in'     => true,
            'auth_user_id'       => $uid,
            'auth_name'          => 'QA Admin Edges',
            'auth_email'         => "qa.edge.{$suffix}@gmail.com",
            'auth_username'      => 'qa_edge_' . $suffix,
            'auth_role'          => 'super_admin',
            'auth_role_display'  => 'Super Admin',
            'auth_college_id'    => null,
            'auth_college_name'  => '',
            'auth_permissions'   => [],
            'auth_last_activity' => time(),
        ];

        $edgeRoutes = [
            '/teacher/events/manage/99999999',
            '/teacher/events/edit/99999999',
            '/teacher/submissions/file/99999999',
            '/teacher/kyc/file/99999999',
            '/certificates/download/99999999',
            '/passes/download/99999999',
            '/expenses/attachment/99999999',
            '/reports/media/download/99999999',
            '/meetings/room/MEET-NONEXISTENT-9999',
        ];

        foreach ($edgeRoutes as $route) {
            $res  = $this->withSession($sess)->get($route);
            $code = $res->response()->getStatusCode();
            $this->assertContains($code, [302, 404], "Invalid ID route {$route} returned unexpected HTTP {$code}");
        }
    }

    public function testSecurityHeadersPresentAndDeveloperCommentsStripped(): void
    {
        $res  = $this->get('/');
        $resp = $res->response();

        $res->assertOK();
        $this->assertSame('nosniff', $resp->getHeaderLine('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $resp->getHeaderLine('X-Frame-Options'));
        $this->assertStringContainsString('strict-origin', $resp->getHeaderLine('Referrer-Policy'));
        $this->assertStringNotContainsString('SECTION 4:', (string) $resp->getBody());
    }
}

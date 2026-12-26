<?php

namespace Tests\Feature;

use App\Filters\PermissionFilter;
use App\Models\RoleModel;
use App\Services\PermissionService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/**
 * Verifies:
 * 1. Granular split permissions (certificates.view / design / issue / revoke)
 * 2. Per-user individual Allow / Deny overrides across any non-super-admin role
 * 3. Fixed & Locked Super Admin access (immutable via RoleModel & PermissionService)
 * 4. PermissionFilter (`perm`) runtime enforcement
 */
class GranularRbacAndOverridesTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testGranularCertificatePermissionsAreSplit(): void
    {
        try {
            $db = Database::connect('default');
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $certPerms = array_column(
            $db->table('permissions')->select('name')->where('module', 'certificates')->get()->getResultArray(),
            'name'
        );

        $this->assertContains('certificates.view', $certPerms);
        $this->assertContains('certificates.template_view', $certPerms);
        $this->assertContains('certificates.design', $certPerms);
        $this->assertContains('certificates.preview', $certPerms);
        $this->assertContains('certificates.issue', $certPerms);
        $this->assertContains('certificates.download', $certPerms);
        $this->assertContains('certificates.revoke', $certPerms);
        $this->assertNotContains('certificates.manage', $certPerms);

        $collegePerms = array_column(
            $db->table('permissions')->select('name')->where('module', 'colleges')->get()->getResultArray(),
            'name'
        );
        $this->assertContains('colleges.view', $collegePerms);
        $this->assertContains('colleges.create', $collegePerms);
        $this->assertContains('colleges.edit', $collegePerms);
        $this->assertContains('colleges.toggle', $collegePerms);
        $this->assertContains('colleges.delete', $collegePerms);
        $this->assertContains('colleges.restore', $collegePerms);
        $this->assertNotContains('colleges.manage', $collegePerms);
    }

    public function testIndividualUserOverridesAndLockedSuperAdmin(): void
    {
        try {
            $db = Database::connect('default');
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $suffix   = (string) time() . '_' . random_int(100, 999);
        $now      = date('Y-m-d H:i:s');
        $roleModel = new RoleModel($db);
        $permSvc   = new PermissionService($db);

        $rolesByName = [];
        foreach ($db->table('roles')->get()->getResultArray() as $r) {
            $rolesByName[$r['name']] = (int) $r['id'];
        }
        $permsByName = array_column($db->table('permissions')->get()->getResultArray(), 'id', 'name');

        $teacherRoleId = $rolesByName['teacher'];
        $superRoleId   = $rolesByName['super_admin'];
        $verifierId    = $rolesByName['verifier'];

        // Snapshot teacher role permissions to restore cleanly afterwards
        $originalTeacherPermIds = array_map(
            static fn ($x) => (int) $x['permission_id'],
            $db->table('role_permissions')->where('role_id', $teacherRoleId)->get()->getResultArray()
        );

        $createdUsers = [];

        try {
            $insertUser = static function (int $roleId, string $tag) use ($db, $suffix, $now, &$createdUsers): int {
                $db->table('users')->insert([
                    'role_id'       => $roleId,
                    'name'          => "RBAC Test {$tag}",
                    'email'         => "rbac_{$tag}_{$suffix}@example.test",
                    'password_hash' => password_hash('SecretPass123!', PASSWORD_BCRYPT),
                    'is_active'     => 1,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);
                $id = (int) $db->insertID();
                $createdUsers[] = $id;
                return $id;
            };

            $superUserId = $insertUser($superRoleId, 'super');
            $teacherAId  = $insertUser($teacherRoleId, 'teachA');
            $teacherBId  = $insertUser($teacherRoleId, 'teachB');
            $verifierUId = $insertUser($verifierId, 'verifC');

            // 1) Super Admin Lock: RoleModel refuses removing permissions from super_admin
            $roleModel->replaceRolePermissions($superRoleId, []);
            $superPerms = $permSvc->getEffectivePermissionsForUser($superUserId, true);
            $this->assertCount(count($permsByName), $superPerms);

            // 2) Super Admin Lock: PermissionService refuses individual overrides on a super_admin user
            $ovSuperRes = $permSvc->replaceUserOverrides($superUserId, [$permsByName['certificates.revoke'] => 'deny']);
            $this->assertFalse($ovSuperRes['ok']);
            $this->assertStringContainsString('locked', strtolower((string) ($ovSuperRes['error'] ?? '')));
            $this->assertTrue($permSvc->userHasPermission($superUserId, 'certificates.revoke'));

            // 3) Remove `certificates.revoke` from Teacher role matrix (keep design + issue)
            $revokePid = (int) $permsByName['certificates.revoke'];
            $issuePid  = (int) $permsByName['certificates.issue'];
            $withoutRevoke = array_values(array_diff($originalTeacherPermIds, [$revokePid]));
            $roleModel->replaceRolePermissions($teacherRoleId, $withoutRevoke);
            PermissionService::clearCache();

            $this->assertFalse($permSvc->userHasPermission($teacherAId, 'certificates.revoke'));
            $this->assertFalse($permSvc->userHasPermission($teacherBId, 'certificates.revoke'));
            $this->assertTrue($permSvc->userHasPermission($teacherAId, 'certificates.issue'));
            $this->assertTrue($permSvc->userHasPermission($teacherBId, 'certificates.issue'));

            // 4) Grant `certificates.revoke` individually ONLY to Teacher A, and DENY `certificates.issue` for Teacher B
            $resA = $permSvc->replaceUserOverrides($teacherAId, [$revokePid => 'allow']);
            $resB = $permSvc->replaceUserOverrides($teacherBId, [$issuePid  => 'deny']);
            $this->assertTrue($resA['ok']);
            $this->assertTrue($resB['ok']);

            $this->assertTrue($permSvc->userHasPermission($teacherAId, 'certificates.revoke'));
            $this->assertFalse($permSvc->userHasPermission($teacherBId, 'certificates.revoke'));
            $this->assertTrue($permSvc->userHasPermission($teacherAId, 'certificates.issue'));
            $this->assertFalse($permSvc->userHasPermission($teacherBId, 'certificates.issue'));

            // 5) Grant extra individual `certificates.issue` ONLY to Verifier C (without editing Verifier role!)
            $this->assertFalse($permSvc->userHasPermission($verifierUId, 'certificates.issue'));
            $resC = $permSvc->replaceUserOverrides($verifierUId, [$issuePid => 'allow']);
            $this->assertTrue($resC['ok']);
            $this->assertTrue($permSvc->userHasPermission($verifierUId, 'certificates.issue'));

            // 6) PermissionFilter runtime HTTP 403 vs pass checks
            $filter = new PermissionFilter();

            session()->set([
                'auth_logged_in'     => true,
                'auth_user_id'       => $teacherBId,
                'auth_role'          => 'teacher',
                'auth_role_display'  => 'Teacher / Coordinator',
                'auth_last_activity' => time(),
            ]);
            $blocked = $filter->before(service('request'), ['certificates.revoke']);
            $this->assertNotNull($blocked);
            $this->assertSame(403, $blocked->getStatusCode());

            session()->set([
                'auth_logged_in'     => true,
                'auth_user_id'       => $teacherAId,
                'auth_role'          => 'teacher',
                'auth_role_display'  => 'Teacher / Coordinator',
                'auth_last_activity' => time(),
            ]);
            $allowed = $filter->before(service('request'), ['certificates.revoke']);
            $this->assertNull($allowed);
        } finally {
            // Restore exact original teacher role permissions and remove test users
            $roleModel->replaceRolePermissions($teacherRoleId, $originalTeacherPermIds);
            if ($createdUsers !== []) {
                $db->table('user_permissions')->whereIn('user_id', $createdUsers)->delete();
                $db->table('users')->whereIn('id', $createdUsers)->delete();
            }
            PermissionService::clearCache();
        }
    }

    public function testSettingsPageTopTabsAndLockedUiRenderForSuperAdmin(): void
    {
        try {
            $db = Database::connect('default');
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $super = $db->table('users u')
            ->select('u.*, r.name AS role_name, r.display_name AS role_display')
            ->join('roles r', 'r.id = u.role_id')
            ->where('r.name', 'super_admin')
            ->where('u.is_active', 1)
            ->where('u.deleted_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        if (! $super) {
            $this->markTestSkipped('No active Super Admin account found for Settings render test.');
            return;
        }

        $roleModel   = new RoleModel($db);
        $permSvc     = new PermissionService($db);
        $settings    = $db->table('system_settings')->orderBy('setting_key', 'ASC')->get()->getResultArray();
        $roles       = $roleModel->getAllOrdered();
        $permissions = $roleModel->getAllPermissionsOrdered();
        $rolePerms   = $roleModel->getRolePermissionMap();
        $users       = $db->table('users u')
            ->select('u.*, r.name AS role_name, r.display_name AS role_display, c.name AS college_name')
            ->join('roles r', 'r.id = u.role_id')
            ->join('colleges c', 'c.id = u.college_id', 'left')
            ->where('u.deleted_at IS NULL', null, false)
            ->get()
            ->getResultArray();

        $selectedUser = null;
        foreach ($users as $u) {
            if (($u['role_name'] ?? '') !== 'super_admin') {
                $selectedUser = $u;
                break;
            }
        }
        $selectedUid = (int) ($selectedUser['id'] ?? $super['id']);

        foreach (['matrix', 'users', 'config'] as $tab) {
            $html = view('admin/settings', [
                'settings'          => $settings,
                'roles'             => $roles,
                'permissions'       => $permissions,
                'rolePerms'         => $rolePerms,
                'users'             => $users,
                'overrideSummaries' => $permSvc->getAllOverrideSummaries(),
                'selectedUser'      => $selectedUser ?? $super,
                'selectedUserId'    => $selectedUid,
                'userOverrides'     => $permSvc->getUserOverrideMap($selectedUid),
                'activeTab'         => $tab,
            ]);
            $this->assertStringContainsString('Atomic Role Permission Matrix', $html);
            $this->assertStringContainsString('Individual Person Access', $html);
            $this->assertStringContainsString('Security, SMTP &amp; AI Config', $html);
            $this->assertStringContainsString('Super Admin Fixed &amp; Locked', $html);
            $this->assertStringNotContainsString('colleges.manage', $html);
            $this->assertStringNotContainsString('certificates.manage', $html);
        }
    }
}

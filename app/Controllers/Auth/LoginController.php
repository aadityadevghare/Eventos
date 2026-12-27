<?php

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Services\AuthService;

/**
 * LoginController
 * Enforces 3 separate login portals:
 *  1) Participant Login (/login) — strictly for 'student' role
 *  2) Core Members & Organizing Team Login (/staff-portal-login) — 'college_president', 'teacher', 'judge', 'verifier'
 *  3) Super Admin Vault Login (/super-vault-login) — strictly 'super_admin' (plus first-time bootstrap if 0 admins exist)
 */
class LoginController extends BaseController
{
    // =========================================================================
    // SECTION 1: PAGE 1 — PARTICIPANT SIGN-IN PORTAL (/login)
    // =========================================================================
    public function index()
    {
        return view('layouts/public', [
            'pageTitle'   => 'Participant Sign In',
            'pageContent' => view('auth/login', [
                'googleClientId' => trim((string) env('app.googleClientId', '')),
            ]),
        ]);
    }

    public function authenticate()
    {
        return $this->handlePortalLogin(['student'], 'login', 'This portal is for Participants only.');
    }

    // =========================================================================
    // SECTION 2: PAGE 2 — CORE MEMBERS & ORGANIZING TEAM PORTAL (/staff-portal-login)
    // =========================================================================
    public function staffPortal(): string
    {
        return view('layouts/public', [
            'pageTitle'   => 'Organizing Team & Core Members Portal',
            'pageContent' => view('auth/staff_login'),
        ]);
    }

    public function authenticateStaff()
    {
        return $this->handlePortalLogin(
            ['college_president', 'teacher', 'judge', 'verifier'],
            'staff-portal-login',
            'Access restricted to Organizing Team, Teachers, Judges, College Heads, and Core Members.'
        );
    }

    // =========================================================================
    // SECTION 3: PAGE 3 — SUPER ADMIN VAULT PORTAL (/super-vault-login)
    // =========================================================================
    public function superAdminPortal(): string
    {
        $hasSuperAdmin = false;
        try {
            $hasSuperAdmin = $this->db->table('users u')
                ->join('roles r', 'r.id = u.role_id')
                ->where('r.name', 'super_admin')
                ->where('u.is_active', 1)
                ->where('u.deleted_at IS NULL', null, false)
                ->countAllResults() > 0;
        } catch (\Throwable $e) {
        }

        $ephemeralFlag = (string) (getenv('OUTPLAY_EPHEMERAL_DB') ?: ($_ENV['OUTPLAY_EPHEMERAL_DB'] ?? $_SERVER['OUTPLAY_EPHEMERAL_DB'] ?? ''));

        return view('layouts/public', [
            'pageTitle'   => 'Super Admin Portal',
            'pageContent' => view('auth/super_login', [
                'hasSuperAdmin' => $hasSuperAdmin,
                'isEphemeralDb' => $ephemeralFlag === '1',
            ]),
        ]);
    }

    public function authenticateSuperAdmin()
    {
        return $this->handlePortalLogin(
            ['super_admin'],
            'super-vault-login',
            'Access restricted to authorized Super Admin only.'
        );
    }

    public function bootstrapSuperAdmin()
    {
        $hasSuperAdmin = $this->db->table('users u')
            ->join('roles r', 'r.id = u.role_id')
            ->where('r.name', 'super_admin')
            ->where('u.is_active', 1)
            ->where('u.deleted_at IS NULL', null, false)
            ->countAllResults() > 0;

        if ($hasSuperAdmin) {
            return redirect()->to(base_url('super-vault-login'))->with('error', 'Super Admin account already exists.');
        }

        // Ensure core RBAC roles exist (handles fresh external MySQL databases seamlessly)
        $role = $this->db->table('roles')->where('name', 'super_admin')->get()->getRowArray();
        if (! $role) {
            try {
                \Config\Database::seeder()->call('CoreRBACSeeder');
                $role = $this->db->table('roles')->where('name', 'super_admin')->get()->getRowArray();
            } catch (\Throwable $e) {
                log_message('error', 'CoreRBACSeeder auto-run failed: ' . $e->getMessage());
            }
        }
        if (! $role) {
            return redirect()->back()->withInput()->with('error', 'System roles table is not initialized yet. Please verify database connection and migrations.');
        }

        // Remove any unverified/incomplete super_admin draft so the owner can set their exact email/username cleanly
        $this->db->table('users')->where(['role_id' => (int) $role['id'], 'is_active' => 0])->delete();

        $rules = [
            'name'             => 'required|min_length[2]|max_length[150]',
            'email'            => 'required|valid_email|is_unique[users.email]',
            'username'         => 'required|alpha_dash|min_length[3]|max_length[60]|is_unique[users.username]',
            'password'         => 'required|min_length[8]|max_length[100]',
            'password_confirm' => 'required|matches[password]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $now   = date('Y-m-d H:i:s');
        $email = strtolower(trim((string) $this->request->getPost('email')));

        $this->db->transStart();
        $this->db->table('users')->insert([
            'college_id'        => null,
            'role_id'           => (int) $role['id'],
            'name'              => trim((string) $this->request->getPost('name')),
            'email'             => $email,
            'username'          => trim((string) $this->request->getPost('username')),
            'phone'             => trim((string) $this->request->getPost('phone')),
            'password_hash'     => password_hash((string) $this->request->getPost('password'), PASSWORD_BCRYPT),
            'department'        => 'Platform Governance',
            'is_active'         => 1,
            'email_verified_at' => $now,
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);
        $adminId = (int) $this->db->insertID();
        if ($adminId > 0) {
            $this->db->table('user_roles')->insert(['user_id' => $adminId, 'role_id' => (int) $role['id'], 'created_at' => $now]);
        }
        $this->db->transComplete();

        if ($this->db->transStatus() === false || $adminId <= 0) {
            return redirect()->back()->withInput()->with('error', 'Could not save the Super Admin account to the database. Please try again.');
        }

        $user = $this->db->table('users u')
            ->select('u.*, r.name AS role_name, r.display_name AS role_display_name')
            ->join('roles r', 'r.id = u.role_id')
            ->where('u.id', $adminId)
            ->get()
            ->getRowArray();

        if (! $user) {
            return redirect()->back()->withInput()->with('error', 'Super Admin record could not be loaded after creation.');
        }

        $auth = new AuthService($this->db);
        $auth->establishSession($user);
        $this->audit->log('super_admin.bootstrap', 'auth', 'Created primary Super Admin account: ' . $email, 'users', $adminId);

        return redirect()->to($auth->roleHomeUrl('super_admin'))->with('success', 'Super Admin account created! You can now create Core Member, Teacher, Judge & President accounts.');
    }

    // =========================================================================
    // SECTION 4: SHARED PORTAL AUTHENTICATION HELPER
    // =========================================================================
    protected function handlePortalLogin(array $allowedRoles, string $portalRoute, string $roleDeniedMsg)
    {
        $rules = [
            'identifier' => 'required|min_length[3]|max_length[150]',
            'password'   => 'required|min_length[4]|max_length[100]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $identifier = (string) $this->request->getPost('identifier');
        $password   = (string) $this->request->getPost('password');

        try {
            $auth   = new AuthService($this->db);
            $result = $auth->attemptLogin($identifier, $password);
        } catch (\Throwable $e) {
            return redirect()->to(base_url('setup'))->with(
                'error',
                'Database is not ready yet (' . $e->getMessage() . ').'
            );
        }

        if (! $result['ok']) {
            if (! empty($result['unverified']) && in_array('student', $allowedRoles, true)) {
                return redirect()->to(base_url('verify-email'))->with('warning', $result['message']);
            }
            return redirect()->to(base_url($portalRoute))->withInput()->with('error', $result['message']);
        }

        $userRole = $result['user']['role_name'] ?? '';
        if (! in_array($userRole, $allowedRoles, true)) {
            $auth->logout('Portal role mismatch on /' . $portalRoute);
            return redirect()->to(base_url($portalRoute))->with('error', $roleDeniedMsg);
        }

        return redirect()->to($result['redirect'])->with('success', 'Welcome back, ' . $result['user']['name'] . '!');
    }

    // =========================================================================
    // SECTION 5: LOGOUT & PROFILE MANAGEMENT
    // =========================================================================
    public function logout()
    {
        $role = $this->currentRole();
        (new AuthService($this->db))->logout('User signed out');

        $target = match ($role) {
            'super_admin' => 'super-vault-login',
            'college_president', 'teacher', 'judge', 'verifier' => 'staff-portal-login',
            default => 'login',
        };

        return redirect()->to(base_url($target))->with('success', 'You have been signed out securely.');
    }

    public function profile(): string
    {
        $userId = $this->currentUserId();
        $user   = $this->db->table('users u')
            ->select('u.*, r.display_name AS role_display_name, c.name AS college_name')
            ->join('roles r', 'r.id = u.role_id')
            ->join('colleges c', 'c.id = u.college_id', 'left')
            ->where('u.id', $userId)
            ->get()
            ->getRowArray();

        $profile = $this->db->table('participant_profiles')->where('user_id', $userId)->get()->getRowArray();

        return $this->render('auth/profile', [
            'pageTitle'    => 'My Profile & Security',
            'pageSubtitle' => 'Manage account details and update your password',
            'user'         => $user,
            'profile'      => $profile,
        ]);
    }

    public function updateProfile()
    {
        $userId = $this->currentUserId();
        $rules  = [
            'name'          => 'required|min_length[2]|max_length[150]',
            'phone'         => 'permit_empty|max_length[30]',
            'department'    => 'permit_empty|max_length[120]',
            'academic_year' => 'permit_empty|max_length[40]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('users')->where('id', $userId)->update([
            'name'          => trim((string) $this->request->getPost('name')),
            'phone'         => trim((string) $this->request->getPost('phone')),
            'department'    => trim((string) $this->request->getPost('department')),
            'academic_year' => trim((string) $this->request->getPost('academic_year')),
            'updated_at'    => $now,
        ]);

        $this->session->set('auth_name', trim((string) $this->request->getPost('name')));
        $this->audit->log('profile.update', 'auth', 'Updated profile details', 'users', $userId);

        return redirect()->to(base_url('profile'))->with('success', 'Profile updated successfully.');
    }

    public function changePassword()
    {
        $userId = $this->currentUserId();
        $rules  = [
            'current_password' => 'required',
            'new_password'     => 'required|min_length[8]|max_length[100]',
            'confirm_password' => 'required|matches[new_password]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $user = $this->db->table('users')->where('id', $userId)->get()->getRowArray();
        if (! $user || ! password_verify((string) $this->request->getPost('current_password'), $user['password_hash'])) {
            return redirect()->back()->with('error', 'Current password is incorrect.');
        }

        $this->db->table('users')->where('id', $userId)->update([
            'password_hash'        => password_hash((string) $this->request->getPost('new_password'), PASSWORD_BCRYPT),
            'must_change_password' => 0,
            'updated_at'           => date('Y-m-d H:i:s'),
        ]);

        $this->audit->log('profile.password_change', 'auth', 'Password changed by user', 'users', $userId);

        return redirect()->to(base_url('profile'))->with('success', 'Password changed successfully.');
    }
}

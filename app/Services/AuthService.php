<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class AuthService
{
    protected BaseConnection $db;
    protected AuditService $audit;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db    = $db ?? Database::connect();
        try {
            $this->db->query("SET time_zone = '+05:30'");
        } catch (\Throwable $e) {
        }
        $this->audit = new AuditService($this->db);
    }

    public function getSettingInt(string $key, int $default): int
    {
        try {
            $row = $this->db->table('system_settings')->where('setting_key', $key)->get()->getRowArray();
            return $row ? (int) $row['setting_value'] : $default;
        } catch (\Throwable $e) {
            return $default;
        }
    }

    public function attemptLogin(string $identifier, string $password): array
    {
        $identifier = trim($identifier);
        $request    = service('request');
        $ip         = $request->getIPAddress();
        $ua         = substr((string) $request->getUserAgent()->getAgentString(), 0, 255);
        $now        = date('Y-m-d H:i:s');

        // Rate limit check (failed attempts in last 15 minutes)
        $maxAttempts = $this->getSettingInt('max_login_attempts', 5);
        $windowStart = date('Y-m-d H:i:s', strtotime('-15 minutes'));
        $recentFails = $this->db->table('login_logs')
            ->where('email_or_username', $identifier)
            ->where('status', 'failed')
            ->where('created_at >=', $windowStart)
            ->countAllResults();

        if ($recentFails >= $maxAttempts) {
            $this->db->table('login_logs')->insert([
                'user_id'           => null,
                'email_or_username' => $identifier,
                'ip_address'        => $ip,
                'user_agent'        => $ua,
                'status'            => 'locked',
                'failure_reason'    => 'Rate limit exceeded (too many failed attempts)',
                'created_at'        => $now,
            ]);
            return ['ok' => false, 'message' => 'Too many failed login attempts. Please wait 15 minutes or reset your password.'];
        }

        $user = $this->db->table('users u')
            ->select('u.*, r.name AS role_name, r.display_name AS role_display_name, c.name AS college_name')
            ->join('roles r', 'r.id = u.role_id')
            ->join('colleges c', 'c.id = u.college_id', 'left')
            ->groupStart()
                ->where('u.email', $identifier)
                ->orWhere('u.username', $identifier)
            ->groupEnd()
            ->where('u.deleted_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        if (! $user || ! password_verify($password, $user['password_hash'])) {
            $this->db->table('login_logs')->insert([
                'user_id'           => $user['id'] ?? null,
                'email_or_username' => $identifier,
                'ip_address'        => $ip,
                'user_agent'        => $ua,
                'status'            => 'failed',
                'failure_reason'    => 'Invalid credentials',
                'created_at'        => $now,
            ]);
            return ['ok' => false, 'message' => 'Invalid email/username or password.'];
        }

        if ((int) $user['is_active'] !== 1) {
            if (empty($user['email_verified_at'])) {
                if (defined('ENVIRONMENT') && ENVIRONMENT === 'development') {
                    $this->db->table('users')->where('id', (int) $user['id'])->update([
                        'is_active'            => 1,
                        'email_verified_at'    => $now,
                        'email_otp_hash'       => null,
                        'email_otp_expires_at' => null,
                        'updated_at'           => $now,
                    ]);
                    $user['is_active']         = 1;
                    $user['email_verified_at'] = $now;
                } else {
                    session()->set('pending_verify_email', $user['email']);
                    return ['ok' => false, 'unverified' => true, 'message' => 'Your Gmail address is not verified yet. Please verify your 6-digit OTP first.'];
                }
            }
            if ((int) $user['is_active'] !== 1) {
                $this->db->table('login_logs')->insert([
                    'user_id'           => $user['id'],
                    'email_or_username' => $identifier,
                    'ip_address'        => $ip,
                    'user_agent'        => $ua,
                    'status'            => 'failed',
                    'failure_reason'    => 'Account deactivated',
                    'created_at'        => $now,
                ]);
                return ['ok' => false, 'message' => 'Your account is currently deactivated. Contact an administrator.'];
            }
        }

        $this->establishSession($user);

        $this->db->table('login_logs')->insert([
            'user_id'           => $user['id'],
            'email_or_username' => $identifier,
            'ip_address'        => $ip,
            'user_agent'        => $ua,
            'status'            => 'success',
            'created_at'        => $now,
        ]);

        $this->audit->log(
            'user.login',
            'auth',
            'User signed in successfully: ' . $user['email'],
            'users',
            (int) $user['id'],
            null,
            ['role' => $user['role_name']],
            (int) $user['id'],
            $user['role_name']
        );

        return [
            'ok'       => true,
            'user'     => $user,
            'redirect' => $this->roleHomeUrl($user['role_name']),
        ];
    }

    public function establishSession(array $user): void
    {
        $session = session();
        $session->regenerate(true);

        $timeoutMin = $this->getSettingInt('inactivity_timeout_minutes', 30);
        $now        = date('Y-m-d H:i:s');
        $expiresAt  = date('Y-m-d H:i:s', time() + ($timeoutMin * 60));

        // Fetch effective permissions (Role Defaults + Individual User Overrides; Super Admin always full)
        $permList = (new PermissionService($this->db))->getEffectivePermissionsForUser((int) $user['id'], true);

        $session->set([
            'auth_logged_in'     => true,
            'auth_user_id'       => (int) $user['id'],
            'auth_name'          => $user['name'],
            'auth_email'         => $user['email'],
            'auth_username'      => $user['username'],
            'auth_role'          => $user['role_name'],
            'auth_role_display'  => $user['role_display_name'] ?? ucfirst($user['role_name']),
            'auth_college_id'    => $user['college_id'] ? (int) $user['college_id'] : null,
            'auth_college_name'  => $user['college_name'] ?? 'Platform Global',
            'auth_permissions'   => $permList,
            'auth_last_activity' => time(),
            'auth_session_token' => bin2hex(random_bytes(24)),
        ]);

        $token   = $session->get('auth_session_token');
        $request = service('request');

        $this->db->table('users')->where('id', $user['id'])->update([
            'last_login_at'    => $now,
            'last_activity_at' => $now,
        ]);

        $this->db->table('user_sessions')->insert([
            'user_id'          => $user['id'],
            'session_id'       => $token,
            'ip_address'       => $request->getIPAddress(),
            'user_agent'       => substr((string) $request->getUserAgent()->getAgentString(), 0, 255),
            'last_activity_at' => $now,
            'expires_at'       => $expiresAt,
            'is_revoked'       => 0,
            'created_at'       => $now,
        ]);
    }

    public function validateActiveSession(): array
    {
        $session = session();
        if (! $session->get('auth_logged_in') || ! $session->get('auth_user_id')) {
            return ['valid' => false, 'reason' => 'unauthenticated'];
        }

        $timeoutMin  = max(5, $this->getSettingInt('inactivity_timeout_minutes', 30));
        $lastActive  = (int) ($session->get('auth_last_activity') ?? 0);
        if ((time() - $lastActive) > ($timeoutMin * 60)) {
            $this->logout('Session expired due to inactivity');
            return ['valid' => false, 'reason' => 'timeout'];
        }

        $userId = (int) $session->get('auth_user_id');
        $user   = $this->db->table('users u')
            ->select('u.id, u.is_active, u.deleted_at, u.name, u.email, u.college_id, r.name AS role_name, r.display_name AS role_display_name')
            ->join('roles r', 'r.id = u.role_id')
            ->where('u.id', $userId)
            ->get()
            ->getRowArray();

        if (! $user || (int) $user['is_active'] !== 1 || $user['deleted_at'] !== null) {
            $this->logout('Account inactive or removed');
            return ['valid' => false, 'reason' => 'inactive'];
        }

        $token = $session->get('auth_session_token');
        if ($token) {
            $sessRow = $this->db->table('user_sessions')->where('session_id', $token)->get()->getRowArray();
            if ($sessRow && (int) $sessRow['is_revoked'] === 1) {
                $this->logout('Session revoked');
                return ['valid' => false, 'reason' => 'revoked'];
            }
            if ($sessRow) {
                $this->db->table('user_sessions')->where('id', $sessRow['id'])->update([
                    'last_activity_at' => date('Y-m-d H:i:s'),
                    'expires_at'       => date('Y-m-d H:i:s', time() + ($timeoutMin * 60)),
                ]);
            }
        }

        $session->set('auth_last_activity', time());
        $this->db->table('users')->where('id', $userId)->update(['last_activity_at' => date('Y-m-d H:i:s')]);

        return ['valid' => true, 'user' => $user];
    }

    public function logout(string $reason = 'User signed out'): void
    {
        $session = session();
        $userId  = $session->get('auth_user_id');
        $role    = $session->get('auth_role');
        $token   = $session->get('auth_session_token');

        if ($token) {
            try {
                $this->db->table('user_sessions')->where('session_id', $token)->update(['is_revoked' => 1]);
            } catch (\Throwable $e) {
            }
        }

        if ($userId) {
            $this->audit->log('user.logout', 'auth', $reason, 'users', (int) $userId, null, null, (int) $userId, $role);
        }

        $session->remove([
            'auth_logged_in', 'auth_user_id', 'auth_name', 'auth_email', 'auth_username',
            'auth_role', 'auth_role_display', 'auth_college_id', 'auth_college_name',
            'auth_permissions', 'auth_last_activity', 'auth_session_token',
        ]);
        $session->destroy();
    }

    public function roleHomeUrl(string $roleName): string
    {
        return match ($roleName) {
            'super_admin'       => base_url('admin/dashboard'),
            'college_president' => base_url('president/dashboard'),
            'teacher'           => base_url('teacher/dashboard'),
            'judge'             => base_url('judge/dashboard'),
            'student'           => base_url('student/dashboard'),
            'verifier'          => base_url('passes/scanner'),
            default             => base_url('login'),
        };
    }
}

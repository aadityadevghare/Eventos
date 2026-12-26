<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * PermissionService
 * Central RBAC resolver combining Role Default Permissions (`role_permissions`)
 * with Individual User Overrides (`user_permissions`: allow / deny).
 *
 * Security Invariant:
 * - The `super_admin` role ALWAYS retains complete, locked platform access and
 *   cannot be restricted or overridden via role matrix OR per-user overrides.
 */
class PermissionService
{
    /** @var array<int, list<string>> */
    private static array $effectiveCache = [];

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public static function clearCache(?int $userId = null): void
    {
        if ($userId === null) {
            self::$effectiveCache = [];
            return;
        }
        unset(self::$effectiveCache[$userId]);
    }

    public function isSuperAdminRole(?string $roleName): bool
    {
        return strtolower(trim((string) $roleName)) === 'super_admin';
    }

    /**
     * Resolve effective permissions for any user ID:
     * Role Defaults + Individual Allow Overrides - Individual Deny Overrides.
     * Super Admin always receives every permission in `permissions`.
     *
     * @return list<string>
     */
    public function getEffectivePermissionsForUser(int $userId, bool $forceRefresh = false): array
    {
        if ($userId <= 0) {
            return [];
        }

        if (! $forceRefresh && isset(self::$effectiveCache[$userId])) {
            return self::$effectiveCache[$userId];
        }

        try {
            $user = $this->db->table('users u')
                ->select('u.id, u.role_id, r.name AS role_name')
                ->join('roles r', 'r.id = u.role_id')
                ->where('u.id', $userId)
                ->where('u.deleted_at IS NULL', null, false)
                ->get()
                ->getRowArray();

            if (! $user) {
                return [];
            }

            if ($this->isSuperAdminRole($user['role_name'] ?? '')) {
                $all = array_column(
                    $this->db->table('permissions')->select('name')->get()->getResultArray(),
                    'name'
                );
                sort($all);
                self::$effectiveCache[$userId] = $all;
                return $all;
            }

            $roleRows = $this->db->table('role_permissions rp')
                ->select('p.name')
                ->join('permissions p', 'p.id = rp.permission_id')
                ->where('rp.role_id', (int) $user['role_id'])
                ->get()
                ->getResultArray();

            $effective = [];
            foreach ($roleRows as $row) {
                $effective[(string) $row['name']] = true;
            }

            if ($this->db->tableExists('user_permissions')) {
                $overrideRows = $this->db->table('user_permissions up')
                    ->select('p.name, up.effect')
                    ->join('permissions p', 'p.id = up.permission_id')
                    ->where('up.user_id', $userId)
                    ->get()
                    ->getResultArray();

                foreach ($overrideRows as $ov) {
                    $permName = (string) $ov['name'];
                    if (($ov['effect'] ?? '') === 'allow') {
                        $effective[$permName] = true;
                    } elseif (($ov['effect'] ?? '') === 'deny') {
                        unset($effective[$permName]);
                    }
                }
            }

            $list = array_keys($effective);
            sort($list);
            self::$effectiveCache[$userId] = $list;

            return $list;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Check whether the given user has a specific permission.
     */
    public function userHasPermission(int $userId, string $permission): bool
    {
        return in_array($permission, $this->getEffectivePermissionsForUser($userId), true);
    }

    /**
     * Check whether the given user has ANY of the specified permissions.
     *
     * @param list<string> $permissions
     */
    public function userHasAnyPermission(int $userId, array $permissions): bool
    {
        if ($permissions === []) {
            return false;
        }
        $effective = $this->getEffectivePermissionsForUser($userId);
        foreach ($permissions as $perm) {
            if (in_array($perm, $effective, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Returns [permission_id => 'allow'|'deny'] for a user's explicit overrides.
     *
     * @return array<int, string>
     */
    public function getUserOverrideMap(int $userId): array
    {
        if ($userId <= 0 || ! $this->db->tableExists('user_permissions')) {
            return [];
        }

        $rows = $this->db->table('user_permissions')
            ->select('permission_id, effect')
            ->where('user_id', $userId)
            ->get()
            ->getResultArray();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['permission_id']] = (string) $row['effect'];
        }
        return $map;
    }

    /**
     * Returns [user_id => ['allow' => int, 'deny' => int, 'total' => int]] for UI badges.
     *
     * @return array<int, array{allow: int, deny: int, total: int}>
     */
    public function getAllOverrideSummaries(): array
    {
        if (! $this->db->tableExists('user_permissions')) {
            return [];
        }

        $rows = $this->db->table('user_permissions')
            ->select("user_id, SUM(CASE WHEN effect = 'allow' THEN 1 ELSE 0 END) AS allow_cnt, SUM(CASE WHEN effect = 'deny' THEN 1 ELSE 0 END) AS deny_cnt", false)
            ->groupBy('user_id')
            ->get()
            ->getResultArray();

        $summary = [];
        foreach ($rows as $row) {
            $a = (int) $row['allow_cnt'];
            $d = (int) $row['deny_cnt'];
            $summary[(int) $row['user_id']] = [
                'allow' => $a,
                'deny'  => $d,
                'total' => $a + $d,
            ];
        }
        return $summary;
    }

    /**
     * Save tri-state per-user permission overrides ('inherit' | 'allow' | 'deny').
     * Strictly rejects modifying Super Admin users.
     *
     * @param array<int|string, string> $permEffects Map of permission_id => 'inherit'|'allow'|'deny'
     * @return array{ok: bool, allow_count?: int, deny_count?: int, user?: array, error?: string}
     */
    public function replaceUserOverrides(int $userId, array $permEffects, ?int $actorUserId = null): array
    {
        $user = $this->db->table('users u')
            ->select('u.id, u.name, u.email, u.role_id, r.name AS role_name, r.display_name AS role_display')
            ->join('roles r', 'r.id = u.role_id')
            ->where('u.id', $userId)
            ->where('u.deleted_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        if (! $user) {
            return ['ok' => false, 'error' => 'Selected user account was not found.'];
        }

        if ($this->isSuperAdminRole($user['role_name'] ?? '')) {
            return [
                'ok'    => false,
                'user'  => $user,
                'error' => 'Super Admin access is permanently fixed and locked. Individual overrides cannot modify Super Admin permissions.',
            ];
        }

        $validPermIds = array_map(
            'intval',
            array_column($this->db->table('permissions')->select('id')->get()->getResultArray(), 'id')
        );
        $validSet = array_flip($validPermIds);

        $now        = date('Y-m-d H:i:s');
        $allowCount = 0;
        $denyCount  = 0;
        $rowsToSave = [];

        foreach ($permEffects as $rawPid => $rawEffect) {
            $pid    = (int) $rawPid;
            $effect = strtolower(trim((string) $rawEffect));
            if ($pid <= 0 || ! isset($validSet[$pid])) {
                continue;
            }
            if ($effect !== 'allow' && $effect !== 'deny') {
                continue; // 'inherit' removes any explicit override
            }
            if ($effect === 'allow') {
                $allowCount++;
            } else {
                $denyCount++;
            }
            $rowsToSave[] = [
                'user_id'       => $userId,
                'permission_id' => $pid,
                'effect'        => $effect,
                'updated_by'    => $actorUserId,
                'created_at'    => $now,
                'updated_at'    => $now,
            ];
        }

        $this->db->transStart();
        $this->db->table('user_permissions')->where('user_id', $userId)->delete();
        if ($rowsToSave !== []) {
            $this->db->table('user_permissions')->insertBatch($rowsToSave);
        }
        $this->db->transComplete();

        self::clearCache($userId);

        return [
            'ok'          => true,
            'user'        => $user,
            'allow_count' => $allowCount,
            'deny_count'  => $denyCount,
        ];
    }
}

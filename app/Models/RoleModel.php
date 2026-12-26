<?php

namespace App\Models;

use CodeIgniter\Model;

class RoleModel extends Model
{
    protected $table            = 'roles';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'name',
        'display_name',
        'description',
        'created_at',
        'updated_at',
    ];

    public function getAllOrdered(): array
    {
        return $this->db->table($this->table)->orderBy('id', 'ASC')->get()->getResultArray();
    }

    public function findByName(string $name): ?array
    {
        $row = $this->db->table($this->table)->where('name', $name)->get()->getRowArray();
        return $row ?: null;
    }

    public function getUserCountsByRole(): array
    {
        return $this->db->table($this->table . ' r')
            ->select('r.display_name, COUNT(u.id) AS total')
            ->join('users u', 'u.role_id = r.id AND u.deleted_at IS NULL', 'left')
            ->groupBy('r.id, r.display_name')
            ->get()
            ->getResultArray();
    }

    public function getAllPermissionsOrdered(): array
    {
        return $this->db->table('permissions')
            ->orderBy('module', 'ASC')
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getRolePermissionMap(): array
    {
        $rows = $this->db->table('role_permissions')->get()->getResultArray();
        $map  = [];
        foreach ($rows as $rp) {
            $map[(int) $rp['role_id']][] = (int) $rp['permission_id'];
        }
        return $map;
    }

    public function isSuperAdminRoleId(int $roleId): bool
    {
        $row = $this->db->table($this->table)->select('name')->where('id', $roleId)->get()->getRowArray();
        return $row && ($row['name'] ?? '') === 'super_admin';
    }

    public function replaceRolePermissions(int $roleId, array $permIds, bool $useTransaction = true): void
    {
        // Security invariant: Super Admin permissions are permanently fixed and locked.
        if ($this->isSuperAdminRoleId($roleId)) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        if ($useTransaction) {
            $this->db->transStart();
        }
        $this->db->table('role_permissions')->where('role_id', $roleId)->delete();
        foreach (array_values(array_unique($permIds)) as $pid) {
            if ($pid > 0) {
                $this->db->table('role_permissions')->insert([
                    'role_id'       => $roleId,
                    'permission_id' => $pid,
                    'created_at'    => $now,
                ]);
            }
        }
        if ($useTransaction) {
            $this->db->transComplete();
        }
        \App\Services\PermissionService::clearCache();
    }
}

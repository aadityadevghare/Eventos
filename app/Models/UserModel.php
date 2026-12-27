<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table            = 'users';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'college_id',
        'role_id',
        'name',
        'email',
        'username',
        'google_id',
        'phone',
        'password_hash',
        'avatar_path',
        'department',
        'academic_year',
        'is_active',
        'must_change_password',
        'email_verified_at',
        'email_otp_hash',
        'email_otp_expires_at',
        'email_otp_attempts',
        'last_login_at',
        'last_activity_at',
        'password_reset_token',
        'password_reset_expires_at',
        'created_by',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    public function getUsersWithRoleAndCollege(string $roleFilter = ''): array
    {
        $builder = $this->db->table($this->table . ' u')
            ->select('u.*, r.name AS role_name, r.display_name AS role_display, c.name AS college_name')
            ->join('roles r', 'r.id = u.role_id')
            ->join('colleges c', 'c.id = u.college_id', 'left')
            ->where('u.deleted_at IS NULL', null, false);

        if ($roleFilter !== '') {
            $builder->where('r.name', $roleFilter);
        }

        return $builder->orderBy('u.created_at', 'DESC')->get()->getResultArray();
    }

    public function findActiveById(int $id): ?array
    {
        $row = $this->db->table($this->table)
            ->where('id', $id)
            ->where('deleted_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function countActiveUsers(): int
    {
        return (int) $this->db->table($this->table)
            ->where('deleted_at IS NULL', null, false)
            ->countAllResults();
    }

    public function countByRoleName(string $roleName): int
    {
        return (int) $this->db->table($this->table . ' u')
            ->join('roles r', 'r.id = u.role_id')
            ->where('r.name', $roleName)
            ->where('u.deleted_at IS NULL', null, false)
            ->countAllResults();
    }

    public function getActiveJudgesIds(): array
    {
        return $this->db->table($this->table . ' u')
            ->select('u.id')
            ->join('roles r', 'r.id = u.role_id')
            ->where(['r.name' => 'judge', 'u.is_active' => 1])
            ->where('u.deleted_at IS NULL', null, false)
            ->get()
            ->getResultArray();
    }

    public function getJudgesWithWorkload(): array
    {
        return $this->db->table($this->table . ' u')
            ->select('u.*, jp.organization, jp.designation, jp.expertise_area, (SELECT COUNT(*) FROM judge_assignments ja WHERE ja.judge_user_id = u.id) AS total_assigned, (SELECT COUNT(*) FROM judge_assignments ja WHERE ja.judge_user_id = u.id AND ja.assignment_status = "submitted") AS total_done')
            ->join('roles r', 'r.id = u.role_id')
            ->join('judge_profiles jp', 'jp.user_id = u.id', 'left')
            ->where('r.name', 'judge')
            ->where('u.deleted_at IS NULL', null, false)
            ->orderBy('u.created_at', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function createUserWithRole(array $userData, ?int $assignedBy = null): int
    {
        $now = date('Y-m-d H:i:s');
        $userData['created_at'] = $userData['created_at'] ?? $now;
        $userData['updated_at'] = $userData['updated_at'] ?? $now;

        $this->db->transStart();
        $this->db->table($this->table)->insert($userData);
        $newId = (int) $this->db->insertID();
        $this->db->table('user_roles')->insert([
            'user_id'     => $newId,
            'role_id'     => (int) $userData['role_id'],
            'assigned_by' => $assignedBy,
            'created_at'  => $now,
        ]);
        $this->db->transComplete();

        return $newId;
    }

    public function updateUserAndRole(int $id, array $updateData): bool
    {
        $updateData['updated_at'] = $updateData['updated_at'] ?? date('Y-m-d H:i:s');

        $this->db->transStart();
        $this->db->table($this->table)->where('id', $id)->update($updateData);
        if (isset($updateData['role_id'])) {
            $this->db->table('user_roles')->where('user_id', $id)->delete();
            $this->db->table('user_roles')->insert([
                'user_id'    => $id,
                'role_id'    => (int) $updateData['role_id'],
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        $this->db->transComplete();

        return $this->db->transStatus();
    }

    public function findActiveStudentByEmail(string $email): ?array
    {
        $row = $this->db->table($this->table . ' u')
            ->select('u.*, r.name AS role_name')
            ->join('roles r', 'r.id = u.role_id')
            ->where('u.email', $email)
            ->where('u.is_active', 1)
            ->where('u.deleted_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function revokeUserSessions(int $userId): bool
    {
        return $this->db->table('user_sessions')->where('user_id', $userId)->update(['is_revoked' => 1]);
    }

    /**
     * Returns active College Presidents (matching college or platform-wide) and event creator IDs
     * so KYC uploads, project submissions, and judge evaluations trigger live oversight alerts.
     *
     * @return list<int>
     */
    public function getEventOversightRecipients(int $eventId): array
    {
        $event = $this->db->table('events')
            ->select('created_by, college_id')
            ->where('id', $eventId)
            ->get()
            ->getRowArray();

        $ids = [];
        if ($event && ! empty($event['created_by'])) {
            $ids[] = (int) $event['created_by'];
        }

        $b = $this->db->table($this->table . ' u')
            ->select('u.id')
            ->join('roles r', 'r.id = u.role_id')
            ->where('r.name', 'college_president')
            ->where('u.is_active', 1)
            ->where('u.deleted_at IS NULL', null, false);

        if ($event && ! empty($event['college_id'])) {
            $colId = (int) $event['college_id'];
            $b->groupStart()
                ->where('u.college_id', $colId)
                ->orWhere('u.college_id IS NULL', null, false)
              ->groupEnd();
        }

        foreach ($b->get()->getResultArray() as $row) {
            $ids[] = (int) $row['id'];
        }

        return array_values(array_unique(array_filter($ids)));
    }
}

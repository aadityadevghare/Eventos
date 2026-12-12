<?php

namespace App\Models;

use CodeIgniter\Model;

class AuditLogModel extends Model
{
    protected $table            = 'audit_logs';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'user_id',
        'role_name',
        'action',
        'module',
        'entity_type',
        'entity_id',
        'description',
        'old_values_json',
        'new_values_json',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    public function getRecentWithActor(int $limit = 10): array
    {
        return $this->db->table($this->table . ' a')
            ->select('a.*, u.name AS actor_name')
            ->join('users u', 'u.id = a.user_id', 'left')
            ->orderBy('a.created_at', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    public function getResultChangesByEvent(int $eventId): array
    {
        return $this->db->table('result_change_logs rcl')
            ->select('rcl.*, u.name AS actor_name')
            ->join('users u', 'u.id = rcl.changed_by')
            ->where('rcl.event_id', $eventId)
            ->orderBy('rcl.created_at', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function getRecentLoginLogs(int $limit = 50): array
    {
        return $this->db->table('login_logs l')
            ->select('l.*, u.name AS user_name')
            ->join('users u', 'u.id = l.user_id', 'left')
            ->orderBy('l.created_at', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    public function getLogsFiltered(string $module = '', int $limit = 150): array
    {
        $b = $this->db->table($this->table . ' a')
            ->select('a.*, u.name AS actor_name, u.email AS actor_email')
            ->join('users u', 'u.id = a.user_id', 'left');
        if ($module !== '') {
            $b->where('a.module', $module);
        }
        return $b->orderBy('a.created_at', 'DESC')->limit($limit)->get()->getResultArray();
    }

    public function getDistinctModules(): array
    {
        $rows = $this->db->table($this->table)->select('module')->distinct()->orderBy('module', 'ASC')->get()->getResultArray();
        return array_column($rows, 'module');
    }
}

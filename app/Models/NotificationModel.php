<?php

namespace App\Models;

use CodeIgniter\Model;

class NotificationModel extends Model
{
    protected $table            = 'notifications';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'user_id',
        'event_id',
        'type',
        'title',
        'message',
        'action_url',
        'is_read',
        'read_at',
        'created_at',
    ];

    public function getForUser(int $userId, int $limit = 100): array
    {
        return $this->db->table($this->table)
            ->where('user_id', $userId)
            ->orderBy('created_at', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    public function markReadForUser(int $id, int $userId): bool
    {
        return $this->db->table($this->table)
            ->where(['id' => $id, 'user_id' => $userId])
            ->update(['is_read' => 1, 'read_at' => date('Y-m-d H:i:s')]);
    }

    public function markAllReadForUser(int $userId): bool
    {
        return $this->db->table($this->table)
            ->where(['user_id' => $userId, 'is_read' => 0])
            ->update(['is_read' => 1, 'read_at' => date('Y-m-d H:i:s')]);
    }
}

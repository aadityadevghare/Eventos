<?php

namespace App\Models;

use CodeIgniter\Model;

class CollegeModel extends Model
{
    protected $table            = 'colleges';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'name',
        'code',
        'city',
        'state',
        'address',
        'contact_email',
        'contact_phone',
        'website',
        'logo_path',
        'is_active',
        'created_at',
        'updated_at',
    ];

    public function getAllWithCounts(): array
    {
        return $this->db->table($this->table . ' c')
            ->select('c.*, (SELECT COUNT(*) FROM events e WHERE e.college_id = c.id AND e.deleted_at IS NULL) AS event_count, (SELECT COUNT(*) FROM users u WHERE u.college_id = c.id AND u.deleted_at IS NULL) AS user_count')
            ->orderBy('c.name', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getActiveList(): array
    {
        return $this->db->table($this->table)
            ->where('is_active', 1)
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function countActive(): int
    {
        return (int) $this->db->table($this->table)
            ->where('is_active', 1)
            ->countAllResults();
    }
}

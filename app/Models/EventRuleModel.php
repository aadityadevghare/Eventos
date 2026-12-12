<?php

namespace App\Models;

use CodeIgniter\Model;

class EventRuleModel extends Model
{
    protected $table            = 'event_rules';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'event_id',
        'rule_title',
        'rule_description',
        'sort_order',
        'created_at',
        'updated_at',
    ];

    public function getByEvent(int $eventId): array
    {
        return $this->db->table($this->table)
            ->where('event_id', $eventId)
            ->orderBy('sort_order', 'ASC')
            ->get()
            ->getResultArray();
    }
}

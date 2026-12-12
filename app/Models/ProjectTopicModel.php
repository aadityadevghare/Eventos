<?php

namespace App\Models;

use CodeIgniter\Model;

class ProjectTopicModel extends Model
{
    protected $table            = 'project_topics';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'event_id',
        'title',
        'domain',
        'difficulty',
        'description',
        'suggested_tech_stack',
        'is_assigned',
        'created_by',
        'created_at',
        'updated_at',
    ];

    public function getByEvent(int $eventId): array
    {
        return $this->db->table($this->table)
            ->where('event_id', $eventId)
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function getAvailableForEvent(int $eventId): array
    {
        return $this->db->table($this->table)
            ->where('event_id', $eventId)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();
    }
}

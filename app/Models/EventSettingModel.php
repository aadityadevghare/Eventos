<?php

namespace App\Models;

use CodeIgniter\Model;

class EventSettingModel extends Model
{
    protected $table            = 'event_settings';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'event_id',
        'auto_approve_registration',
        'require_kyc',
        'auto_generate_pass',
        'anonymous_evaluation',
        'score_aggregation_method',
        'tie_breaker_rule',
        'allow_late_submission',
        'generate_group_credentials',
        'updated_at',
    ];

    public function getByEvent(int $eventId): ?array
    {
        $row = $this->db->table($this->table)->where('event_id', $eventId)->get()->getRowArray();
        return $row ?: null;
    }

    public function updateByEvent(int $eventId, array $data): bool
    {
        return $this->db->table($this->table)->where('event_id', $eventId)->update($data);
    }
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class EventRoundModel extends Model
{
    protected $table            = 'event_rounds';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'event_id',
        'round_number',
        'round_name',
        'description',
        'start_date',
        'end_date',
        'submission_deadline',
        'max_marks',
        'weightage',
        'judges_required',
        'qualification_type',
        'qualification_value',
        'is_final_round',
        'rubric_id',
        'status',
        'created_at',
        'updated_at',
    ];

    public function getByEvent(int $eventId): array
    {
        return $this->db->table($this->table)
            ->where('event_id', $eventId)
            ->orderBy('round_number', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getAllWithEventTitle(): array
    {
        return $this->db->table($this->table . ' r')
            ->select('r.*, e.title AS event_title')
            ->join('events e', 'e.id = r.event_id')
            ->orderBy('e.id', 'DESC')
            ->orderBy('r.round_number', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getUpcomingDeadlines(array $eventIds, int $limit = 5): array
    {
        if ($eventIds === []) {
            return [];
        }

        return $this->db->table($this->table . ' r')
            ->select('r.*, e.title AS event_title')
            ->join('events e', 'e.id = r.event_id')
            ->whereIn('r.event_id', $eventIds)
            ->where('r.submission_deadline >=', date('Y-m-d H:i:s'))
            ->orderBy('r.submission_deadline', 'ASC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    public function getNextRoundNumber(int $eventId): int
    {
        $max = $this->db->table($this->table)->selectMax('round_number')->where('event_id', $eventId)->get()->getRowArray();
        return (int) ($max['round_number'] ?? 0) + 1;
    }

    public function clearFinalFlag(int $eventId): bool
    {
        return $this->db->table($this->table)->where('event_id', $eventId)->update(['is_final_round' => 0]);
    }

    public function getByEventWithRubricTitle(int $eventId): array
    {
        return $this->db->table($this->table . ' r')
            ->select('r.*, er.title AS rubric_title')
            ->join('evaluation_rubrics er', 'er.id = r.rubric_id', 'left')
            ->where('r.event_id', $eventId)
            ->orderBy('r.round_number', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getRoundsByEventIds(array $eventIds): array
    {
        if ($eventIds === []) {
            return [];
        }

        return $this->db->table($this->table . ' r')
            ->select('r.*, e.title AS event_title')
            ->join('events e', 'e.id = r.event_id')
            ->whereIn('r.event_id', $eventIds)
            ->orderBy('r.event_id', 'ASC')
            ->orderBy('r.round_number', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function findByEventAndId(int $eventId, int $roundId): ?array
    {
        $row = $this->db->table($this->table)->where(['id' => $roundId, 'event_id' => $eventId])->get()->getRowArray();
        return $row ?: null;
    }
}

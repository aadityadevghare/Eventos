<?php

namespace App\Models;

use CodeIgniter\Model;

class LaboratoryAllocationModel extends Model
{
    protected $table            = 'laboratory_allocations';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'event_id',
        'laboratory_id',
        'seat_id',
        'assignee_type',
        'user_id',
        'team_id',
        'allocated_by',
        'allocation_mode',
        'status',
        'allocated_at',
    ];

    public function findStudentLabId(int $eventId, int $userId): int
    {
        $row = $this->db->table($this->table)->where(['event_id' => $eventId, 'user_id' => $userId])->get()->getRowArray();
        return $row ? (int) $row['laboratory_id'] : 0;
    }

    public function getLabAllocationsForEvent(int $eventId, int $labId): array
    {
        return $this->db->table($this->table . ' la')
            ->select('la.*, u.name AS assignee_name, r.display_name AS role_display, t.team_name, t.team_code')
            ->join('users u', 'u.id = la.user_id', 'left')
            ->join('roles r', 'r.id = u.role_id', 'left')
            ->join('teams t', 't.id = la.team_id', 'left')
            ->where(['la.event_id' => $eventId, 'la.laboratory_id' => $labId])
            ->get()
            ->getResultArray();
    }

    public function getCountsByAssigneeType(int $eventId, int $labId): array
    {
        return $this->db->table($this->table)
            ->select('assignee_type, COUNT(*) AS cnt')
            ->where(['event_id' => $eventId, 'laboratory_id' => $labId])
            ->groupBy('assignee_type')
            ->get()
            ->getResultArray();
    }

    public function getAllForEventWithDetails(int $eventId): array
    {
        return $this->db->table($this->table . ' la')
            ->select('la.*, l.name AS lab_name, l.room_code, ls.seat_label, ls.system_code, ls.facing, u.name AS assignee_name, r.display_name AS role_display, t.team_name, t.team_code')
            ->join('laboratories l', 'l.id = la.laboratory_id')
            ->join('laboratory_seats ls', 'ls.id = la.seat_id')
            ->join('users u', 'u.id = la.user_id', 'left')
            ->join('roles r', 'r.id = u.role_id', 'left')
            ->join('teams t', 't.id = la.team_id', 'left')
            ->where('la.event_id', $eventId)
            ->orderBy('l.id', 'ASC')
            ->orderBy('ls.col_num', 'ASC')
            ->orderBy('ls.row_num', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getAllocatedUserIds(int $eventId): array
    {
        $rows = $this->db->table($this->table)
            ->select('user_id')
            ->where('event_id', $eventId)
            ->where('user_id IS NOT NULL', null, false)
            ->get()
            ->getResultArray();

        return array_map('intval', array_column($rows, 'user_id'));
    }

    public function getOccupiedSeatIds(int $eventId): array
    {
        $rows = $this->db->table($this->table)->select('seat_id')->where('event_id', $eventId)->get()->getResultArray();
        return array_map('intval', array_column($rows, 'seat_id'));
    }

    public function getLabAssignedCountsByEvent(int $eventId): array
    {
        return $this->db->table($this->table)
            ->select('laboratory_id, COUNT(*) AS cnt')
            ->where('event_id', $eventId)
            ->groupBy('laboratory_id')
            ->get()
            ->getResultArray();
    }

    public function deleteByLab(int $labId): bool
    {
        return $this->db->table($this->table)->where('laboratory_id', $labId)->delete();
    }

    public function deleteByEvent(int $eventId): bool
    {
        return $this->db->table($this->table)->where('event_id', $eventId)->delete();
    }

    public function findByEventAndSeat(int $eventId, int $seatId): ?array
    {
        $row = $this->db->table($this->table)->where(['event_id' => $eventId, 'seat_id' => $seatId])->get()->getRowArray();
        return $row ?: null;
    }

    public function deleteByEventAndSeat(int $eventId, int $seatId): bool
    {
        return $this->db->table($this->table)->where(['event_id' => $eventId, 'seat_id' => $seatId])->delete();
    }

    public function deleteByEventAndUser(int $eventId, int $userId): bool
    {
        return $this->db->table($this->table)->where(['event_id' => $eventId, 'user_id' => $userId])->delete();
    }

    public function logHistory(array $data): void
    {
        $this->db->table('allocation_history')->insert($data);
    }
}

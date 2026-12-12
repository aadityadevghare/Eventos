<?php

namespace App\Models;

use CodeIgniter\Model;

class LaboratorySeatModel extends Model
{
    protected $table            = 'laboratory_seats';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'laboratory_id',
        'seat_label',
        'row_num',
        'col_num',
        'facing',
        'pos_x',
        'pos_z',
        'system_code',
        'seat_type',
        'is_available',
    ];

    public function getByLabOrdered(int $labId): array
    {
        return $this->db->table($this->table)
            ->where('laboratory_id', $labId)
            ->orderBy('row_num', 'ASC')
            ->orderBy('col_num', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function countTotalInLab(int $labId): int
    {
        return (int) $this->db->table($this->table)->where('laboratory_id', $labId)->countAllResults();
    }

    public function countAvailableInLab(int $labId): int
    {
        return (int) $this->db->table($this->table)->where(['laboratory_id' => $labId, 'is_available' => 1])->countAllResults();
    }

    public function deleteByLab(int $labId): bool
    {
        return $this->db->table($this->table)->where('laboratory_id', $labId)->delete();
    }

    public function getAvailableSeatsForLabs(array $selectedLabIds = []): array
    {
        $b = $this->db->table($this->table . ' ls')
            ->select('ls.*, l.name AS lab_name')
            ->join('laboratories l', 'l.id = ls.laboratory_id')
            ->where(['l.is_active' => 1, 'ls.is_available' => 1, 'ls.seat_type !=' => 'disabled']);

        if ($selectedLabIds !== []) {
            $b->whereIn('ls.laboratory_id', $selectedLabIds);
        }

        return $b->orderBy('ls.laboratory_id', 'ASC')
            ->orderBy('ls.col_num', 'ASC')
            ->orderBy('ls.row_num', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function findAvailableById(int $seatId): ?array
    {
        $row = $this->db->table($this->table)->where(['id' => $seatId, 'is_available' => 1])->get()->getRowArray();
        return $row ?: null;
    }

    public function getMaxRowNum(int $labId): int
    {
        $row = $this->db->table($this->table)->selectMax('row_num')->where('laboratory_id', $labId)->get()->getRowArray();
        return (int) ($row['row_num'] ?? 1);
    }
}

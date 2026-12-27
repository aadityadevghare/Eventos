<?php

namespace App\Models;

use CodeIgniter\Model;

class EvaluationRubricModel extends Model
{
    protected $table            = 'evaluation_rubrics';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'event_id',
        'title',
        'description',
        'is_template',
        'total_max_marks',
        'created_by',
        'created_at',
        'updated_at',
    ];

    public function getAllWithEvent(): array
    {
        return $this->db->table($this->table . ' er')
            ->select('er.*, e.title AS event_title')
            ->join('events e', 'e.id = er.event_id', 'left')
            ->orderBy('er.is_template', 'DESC')
            ->orderBy('er.id', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function getCriteria(int $rubricId): array
    {
        return $this->db->table('rubric_criteria')
            ->where('rubric_id', $rubricId)
            ->orderBy('sort_order', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function addCriterionRecord(int $rubricId, array $data): int
    {
        $now   = date('Y-m-d H:i:s');
        $count = $this->db->table('rubric_criteria')->where('rubric_id', $rubricId)->countAllResults();

        $data['rubric_id']  = $rubricId;
        $data['sort_order'] = $data['sort_order'] ?? ($count + 1);
        $data['created_at'] = $data['created_at'] ?? $now;
        $data['updated_at'] = $data['updated_at'] ?? $now;

        $this->db->table('rubric_criteria')->insert($data);
        $id = (int) $this->db->insertID();
        $this->recalculateTotalMaxMarks($rubricId);

        return $id;
    }

    public function deleteCriterionRecord(int $criterionId): bool
    {
        $row = $this->db->table('rubric_criteria')->where('id', $criterionId)->get()->getRowArray();
        if (! $row) {
            return false;
        }
        $this->db->table('rubric_criteria')->where('id', $criterionId)->delete();
        $this->recalculateTotalMaxMarks((int) $row['rubric_id']);
        return true;
    }

    public function recalculateTotalMaxMarks(int $rubricId): void
    {
        $sum = $this->db->table('rubric_criteria')->selectSum('max_marks')->where('rubric_id', $rubricId)->get()->getRowArray();
        $this->db->table($this->table)->where('id', $rubricId)->update([
            'total_max_marks' => (float) ($sum['max_marks'] ?? 0),
            'updated_at'      => date('Y-m-d H:i:s'),
        ]);
    }

    public function findCriterion(int $criterionId): ?array
    {
        $row = $this->db->table('rubric_criteria')->where('id', $criterionId)->get()->getRowArray();
        return $row ?: null;
    }

    public function isCriterionUsed(int $criterionId): bool
    {
        return $this->db->table('evaluation_scores')->where('criterion_id', $criterionId)->countAllResults() > 0;
    }

    public function getDefaultTemplateId(): ?int
    {
        $row = $this->db->table($this->table)
            ->orderBy('is_template', 'DESC')
            ->orderBy('id', 'ASC')
            ->get()
            ->getRowArray();

        if (isset($row['id'])) {
            return (int) $row['id'];
        }

        // Auto-create standard template if no rubrics exist yet so judges are never blocked
        $firstUser = $this->db->table('users')->select('id')->orderBy('id', 'ASC')->limit(1)->get()->getRowArray();
        if (! $firstUser) {
            return null;
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table($this->table)->insert([
            'event_id'        => null,
            'title'           => 'Standard Hackathon & Innovation Evaluation Rubric',
            'description'     => 'Default 100-point rubric balancing innovation, technical execution, usability, feasibility, and pitch clarity.',
            'is_template'     => 1,
            'total_max_marks' => 100.00,
            'created_by'      => (int) $firstUser['id'],
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);
        $rubricId = (int) $this->db->insertID();

        foreach ([
            ['Innovation & Originality',      25.00, 1],
            ['Technical Architecture & Code', 25.00, 2],
            ['Problem Solving & Feasibility', 20.00, 3],
            ['UI / UX & Usability',           15.00, 4],
            ['Presentation & Demo Clarity',   15.00, 5],
        ] as [$cName, $cMax, $sort]) {
            $this->db->table('rubric_criteria')->insert([
                'rubric_id'         => $rubricId,
                'criterion_name'    => $cName,
                'description'       => $cName . ' evaluation benchmark',
                'scoring_guideline' => 'Score up to ' . (int) $cMax . ' marks based on verified demonstration.',
                'max_marks'         => $cMax,
                'weightage'         => $cMax,
                'sort_order'        => $sort,
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
        }

        return $rubricId;
    }

    public function getAllOrderedForSelect(): array
    {
        return $this->db->table($this->table)
            ->orderBy('is_template', 'DESC')
            ->orderBy('title', 'ASC')
            ->get()
            ->getResultArray();
    }
}

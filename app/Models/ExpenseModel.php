<?php

namespace App\Models;

use CodeIgniter\Model;

class ExpenseModel extends Model
{
    protected $table            = 'event_expenses';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'event_id',
        'category_id',
        'title',
        'description',
        'amount',
        'expense_date',
        'vendor_name',
        'payment_mode',
        'created_by',
        'updated_by',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    public function getActiveCategories(): array
    {
        return $this->db->table('expense_categories')
            ->where('is_active', 1)
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getCategoriesWithUsage(): array
    {
        return $this->db->table('expense_categories ec')
            ->select('ec.*, (SELECT COUNT(*) FROM event_expenses ee WHERE ee.category_id = ec.id AND ee.deleted_at IS NULL) AS usage_count')
            ->orderBy('ec.name', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getByEvent(int $eventId): array
    {
        return $this->db->table($this->table . ' ee')
            ->select('ee.*, ec.name AS category_name, u.name AS creator_name, ea.id AS attachment_id, ea.original_filename')
            ->join('expense_categories ec', 'ec.id = ee.category_id')
            ->join('users u', 'u.id = ee.created_by')
            ->join('expense_attachments ea', 'ea.expense_id = ee.id', 'left')
            ->where('ee.event_id', $eventId)
            ->where('ee.deleted_at IS NULL', null, false)
            ->orderBy('ee.expense_date', 'DESC')
            ->orderBy('ee.id', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function getCategorySummaryByEvent(int $eventId): array
    {
        return $this->db->table($this->table . ' ee')
            ->select('ec.name AS category_name, SUM(ee.amount) AS total_amount, COUNT(ee.id) AS entry_count')
            ->join('expense_categories ec', 'ec.id = ee.category_id')
            ->where('ee.event_id', $eventId)
            ->where('ee.deleted_at IS NULL', null, false)
            ->groupBy('ee.category_id, ec.name')
            ->get()
            ->getResultArray();
    }

    public function findActiveById(int $id): ?array
    {
        $row = $this->db->table($this->table)
            ->where('id', $id)
            ->where('deleted_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function insertAttachment(array $data): int
    {
        $this->db->table('expense_attachments')->insert($data);
        return (int) $this->db->insertID();
    }

    public function findAttachmentById(int $attachmentId): ?array
    {
        $row = $this->db->table('expense_attachments')->where('id', $attachmentId)->get()->getRowArray();
        return $row ?: null;
    }

    public function findCategoryById(int $id): ?array
    {
        $row = $this->db->table('expense_categories')->where('id', $id)->get()->getRowArray();
        return $row ?: null;
    }

    public function categorySlugExists(string $slug, int $ignoreId = 0): bool
    {
        $b = $this->db->table('expense_categories')->where('slug', $slug);
        if ($ignoreId > 0) {
            $b->where('id !=', $ignoreId);
        }

        return $b->countAllResults() > 0;
    }

    public function insertCategory(array $data): int
    {
        $this->db->table('expense_categories')->insert($data);
        return (int) $this->db->insertID();
    }

    public function updateCategory(int $id, array $data): bool
    {
        return $this->db->table('expense_categories')->where('id', $id)->update($data);
    }
}

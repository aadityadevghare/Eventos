<?php

namespace App\Models;

use CodeIgniter\Model;

class ChatbotFaqModel extends Model
{
    protected $table            = 'chatbot_faqs';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'category',
        'role_scope',
        'question',
        'keywords',
        'answer',
        'sort_order',
        'is_active',
        'created_by',
        'created_at',
        'updated_at',
    ];

    public function getAllOrdered(): array
    {
        return $this->db->table($this->table)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();
    }
}

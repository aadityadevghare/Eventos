<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Manages individual turn messages stored in the existing chatbot_conversations table.
 */
class ChatMessageModel extends Model
{
    protected $table            = 'chatbot_conversations';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'thread_id',
        'user_id',
        'session_token',
        'user_role',
        'user_message',
        'bot_reply',
        'response_type',
        'report_title',
        'report_html',
        'meta_json',
        'matched_faq_id',
        'created_at',
    ];

    public function recordTurn(array $payload): int
    {
        $payload['created_at'] = $payload['created_at'] ?? date('Y-m-d H:i:s');

        return (int) $this->insert($payload, true);
    }

    public function getThreadMessages(int $threadId, int $limit = 30): array
    {
        $rows = $this->db->table($this->table)
            ->select('id, thread_id, user_message, bot_reply, response_type, report_title, report_html, meta_json, created_at')
            ->where('thread_id', $threadId)
            ->orderBy('id', 'DESC')
            ->limit(max(1, min(100, $limit)))
            ->get()
            ->getResultArray();

        return array_reverse($rows);
    }

    public function getRecentContextTurns(int $threadId, int $limit = 8): array
    {
        $rows = $this->db->table($this->table)
            ->select('user_message, bot_reply, response_type, report_title, meta_json, created_at')
            ->where('thread_id', $threadId)
            ->orderBy('id', 'DESC')
            ->limit(max(1, min(20, $limit)))
            ->get()
            ->getResultArray();

        return array_reverse($rows);
    }

    public function findOwnedReportMessage(int $messageId, ?int $userId, string $sessionToken): ?array
    {
        $builder = $this->db->table($this->table)
            ->select('id, thread_id, user_id, session_token, report_title, report_html, created_at')
            ->where('id', $messageId)
            ->where('report_html IS NOT NULL', null, false);

        if ($userId && $userId > 0) {
            $builder->where('user_id', $userId);
        } else {
            $builder->where('user_id IS NULL', null, false)
                ->where('session_token', $sessionToken !== '' ? $sessionToken : 'guest');
        }

        $row = $builder->get()->getRowArray();

        return $row ?: null;
    }

    public function countAllMessages(): int
    {
        return (int) $this->db->table($this->table)->countAllResults();
    }

    public function countGeneratedReports(): int
    {
        return (int) $this->db->table($this->table)
            ->where('report_html IS NOT NULL', null, false)
            ->countAllResults();
    }

    public function getRecentReportsForUser(int $userId, int $limit = 8): array
    {
        return $this->db->table($this->table)
            ->select('id, user_message, report_title, created_at')
            ->where('user_id', $userId)
            ->where('report_html IS NOT NULL', null, false)
            ->orderBy('id', 'DESC')
            ->limit(max(1, min(20, $limit)))
            ->get()
            ->getResultArray();
    }
}

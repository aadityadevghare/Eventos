<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Manages conversation threads stored in chatbot_threads, strictly scoped
 * to the authenticated user (or guest session token).
 */
class ChatConversationModel extends Model
{
    protected $table            = 'chatbot_threads';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'thread_uid',
        'user_id',
        'session_token',
        'user_role',
        'title',
        'last_message_at',
        'created_at',
        'updated_at',
    ];

    public function createThread(?int $userId, string $sessionToken, string $role, string $title = 'New Conversation'): array
    {
        $now = date('Y-m-d H:i:s');
        $uid = 'CHT-' . bin2hex(random_bytes(8));
        $data = [
            'thread_uid'      => $uid,
            'user_id'         => $userId ?: null,
            'session_token'   => $sessionToken !== '' ? $sessionToken : 'guest',
            'user_role'       => $role !== '' ? $role : 'guest',
            'title'           => mb_strimwidth(trim($title) ?: 'New Conversation', 0, 150, '...'),
            'last_message_at' => $now,
            'created_at'      => $now,
            'updated_at'      => $now,
        ];

        $id = $this->insert($data, true);
        $data['id'] = (int) $id;

        return $data;
    }

    public function findOwnedThread(string $threadUid, ?int $userId, string $sessionToken): ?array
    {
        if ($threadUid === '') {
            return null;
        }

        $builder = $this->db->table($this->table)->where('thread_uid', $threadUid);
        $this->applyOwnershipFilter($builder, $userId, $sessionToken);

        $row = $builder->get()->getRowArray();

        return $row ?: null;
    }

    public function listThreadsForActor(?int $userId, string $sessionToken, int $limit = 20): array
    {
        $builder = $this->db->table($this->table);
        $this->applyOwnershipFilter($builder, $userId, $sessionToken);

        return $builder
            ->orderBy('last_message_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit(max(1, min(50, $limit)))
            ->get()
            ->getResultArray();
    }

    public function touchThread(int $threadId, ?string $newTitleIfDefault = null): void
    {
        $now    = date('Y-m-d H:i:s');
        $update = [
            'last_message_at' => $now,
            'updated_at'      => $now,
        ];

        if ($newTitleIfDefault !== null && trim($newTitleIfDefault) !== '') {
            $existing = $this->find($threadId);
            if ($existing && ($existing['title'] === 'New Conversation' || trim((string) $existing['title']) === '')) {
                $update['title'] = mb_strimwidth(trim($newTitleIfDefault), 0, 72, '...');
            }
        }

        $this->update($threadId, $update);
    }

    private function applyOwnershipFilter($builder, ?int $userId, string $sessionToken): void
    {
        if ($userId && $userId > 0) {
            $builder->where('user_id', $userId);
        } else {
            $builder->where('user_id IS NULL', null, false)
                ->where('session_token', $sessionToken !== '' ? $sessionToken : 'guest');
        }
    }

    public function countAllThreads(): int
    {
        return (int) $this->db->table($this->table)->countAllResults();
    }

    public function deleteOwnedThread(string $threadUid, ?int $userId, string $sessionToken): bool
    {
        $owned = $this->findOwnedThread($threadUid, $userId, $sessionToken);
        if (! $owned) {
            return false;
        }

        $threadId = (int) $owned['id'];
        $this->db->transStart();
        $this->db->table('chatbot_conversations')->where('thread_id', $threadId)->delete();
        $this->db->table($this->table)->where('id', $threadId)->delete();
        $this->db->transComplete();

        return $this->db->transStatus();
    }
}

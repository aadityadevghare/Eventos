<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Manages Built-in Online Meetings (Core Committee & All-Participant Sessions),
 * Live Roster / Attendance, In-Room Chat, and WebRTC Signaling.
 */
class MeetingModel
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function getVisibleMeetings(?int $eventId, bool $isStaffOrCore): array
    {
        $b = $this->db->table('meetings m')
            ->select('m.*, e.title AS event_title, u.name AS host_name, (SELECT COUNT(*) FROM meeting_participants mp WHERE mp.meeting_id = m.id) AS attendee_count, (SELECT COUNT(*) FROM meeting_participants mp2 WHERE mp2.meeting_id = m.id AND mp2.left_at IS NULL AND mp2.last_seen_at >= DATE_SUB(NOW(), INTERVAL 45 SECOND)) AS live_now')
            ->join('events e', 'e.id = m.event_id', 'left')
            ->join('users u', 'u.id = m.created_by', 'left');

        if ($eventId !== null && $eventId > 0) {
            $b->groupStart()
                ->where('m.event_id', $eventId)
                ->orWhere('m.event_id IS NULL', null, false)
              ->groupEnd();
        }

        if (! $isStaffOrCore) {
            $b->whereIn('m.audience', ['participants', 'all']);
        }

        return $b->orderBy("FIELD(m.status, 'live', 'scheduled', 'ended')", '', false)
            ->orderBy('m.scheduled_at', 'DESC')
            ->orderBy('m.id', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function findByCode(string $roomCode): ?array
    {
        $row = $this->db->table('meetings m')
            ->select('m.*, e.title AS event_title, e.delivery_mode AS event_mode, u.name AS host_name')
            ->join('events e', 'e.id = m.event_id', 'left')
            ->join('users u', 'u.id = m.created_by', 'left')
            ->where('m.room_code', strtoupper(trim($roomCode)))
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function createMeeting(array $data): int
    {
        $this->db->table('meetings')->insert($data);
        return (int) $this->db->insertID();
    }

    public function updateMeeting(int $meetingId, array $data): bool
    {
        return (bool) $this->db->table('meetings')->where('id', $meetingId)->update($data);
    }

    public function upsertParticipantPresence(int $meetingId, array $user, array $state = []): void
    {
        $now    = date('Y-m-d H:i:s');
        $userId = (int) $user['id'];
        $exist  = $this->db->table('meeting_participants')->where(['meeting_id' => $meetingId, 'user_id' => $userId])->get()->getRowArray();

        if ($exist) {
            $upd = [
                'last_seen_at' => $now,
                'left_at'      => null,
            ];
            foreach (['cam_on', 'mic_on', 'hand_raised'] as $k) {
                if (array_key_exists($k, $state)) {
                    $upd[$k] = (int) ((bool) $state[$k]);
                }
            }
            $this->db->table('meeting_participants')->where('id', (int) $exist['id'])->update($upd);
            return;
        }

        $this->db->table('meeting_participants')->insert([
            'meeting_id'   => $meetingId,
            'user_id'      => $userId,
            'display_name' => (string) ($user['name'] ?? 'Participant'),
            'role_label'   => (string) ($user['role_display'] ?? $user['role'] ?? 'Member'),
            'cam_on'       => (int) ((bool) ($state['cam_on'] ?? false)),
            'mic_on'       => (int) ((bool) ($state['mic_on'] ?? false)),
            'hand_raised'  => (int) ((bool) ($state['hand_raised'] ?? false)),
            'joined_at'    => $now,
            'last_seen_at' => $now,
            'left_at'      => null,
        ]);
    }

    public function markLeft(int $meetingId, int $userId): void
    {
        $this->db->table('meeting_participants')
            ->where(['meeting_id' => $meetingId, 'user_id' => $userId])
            ->update(['left_at' => date('Y-m-d H:i:s'), 'cam_on' => 0, 'mic_on' => 0]);
    }

    public function getActiveParticipants(int $meetingId): array
    {
        $cutoff = date('Y-m-d H:i:s', time() - 35);
        return $this->db->table('meeting_participants')
            ->where('meeting_id', $meetingId)
            ->where('left_at IS NULL', null, false)
            ->where('last_seen_at >=', $cutoff)
            ->orderBy('joined_at', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getAttendanceLog(int $meetingId): array
    {
        return $this->db->table('meeting_participants')
            ->where('meeting_id', $meetingId)
            ->orderBy('joined_at', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function addMessage(int $meetingId, array $user, string $message, string $type = 'chat'): int
    {
        $this->db->table('meeting_messages')->insert([
            'meeting_id'  => $meetingId,
            'user_id'     => ! empty($user['id']) ? (int) $user['id'] : null,
            'sender_name' => (string) ($user['name'] ?? 'OUTPLAY'),
            'sender_role' => (string) ($user['role_display'] ?? $user['role'] ?? ''),
            'message'     => $message,
            'msg_type'    => $type,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
        return (int) $this->db->insertID();
    }

    public function getMessagesAfter(int $meetingId, int $afterId = 0): array
    {
        return $this->db->table('meeting_messages')
            ->where('meeting_id', $meetingId)
            ->where('id >', $afterId)
            ->orderBy('id', 'ASC')
            ->limit(150)
            ->get()
            ->getResultArray();
    }

    public function pushSignal(int $meetingId, int $fromUserId, int $toUserId, string $signalType, string $payload): int
    {
        // Prune stale WebRTC signals older than 2 minutes
        $this->db->table('meeting_signals')
            ->where('meeting_id', $meetingId)
            ->where('created_at <', date('Y-m-d H:i:s', time() - 120))
            ->delete();

        $this->db->table('meeting_signals')->insert([
            'meeting_id'   => $meetingId,
            'from_user_id' => $fromUserId,
            'to_user_id'   => $toUserId,
            'signal_type'  => $signalType,
            'payload'      => $payload,
            'created_at'   => date('Y-m-d H:i:s'),
        ]);
        return (int) $this->db->insertID();
    }

    public function pullSignalsForUser(int $meetingId, int $userId, int $afterId = 0): array
    {
        return $this->db->table('meeting_signals')
            ->where('meeting_id', $meetingId)
            ->where('to_user_id', $userId)
            ->where('id >', $afterId)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getMeetingsSummaryForEvent(int $eventId): array
    {
        return $this->db->table('meetings m')
            ->select('m.*, u.name AS host_name, (SELECT COUNT(*) FROM meeting_participants mp WHERE mp.meeting_id = m.id) AS attendee_count')
            ->join('users u', 'u.id = m.created_by', 'left')
            ->where('m.event_id', $eventId)
            ->orderBy('m.scheduled_at', 'ASC')
            ->get()
            ->getResultArray();
    }
}

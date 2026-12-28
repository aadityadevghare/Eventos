<?php

namespace App\Models;

use CodeIgniter\Model;

class EventPassModel extends Model
{
    protected $table            = 'event_passes';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'pass_uid',
        'qr_token',
        'event_id',
        'registration_id',
        'user_id',
        'team_id',
        'holder_name',
        'college_name',
        'team_name',
        'venue',
        'event_date_label',
        'qr_code_path',
        'pdf_path',
        'status',
        'generated_at',
        'created_at',
        'updated_at',
    ];

    public function getForUser(int $userId): array
    {
        return $this->db->table($this->table . ' ep')
            ->select('ep.*, e.title AS event_title, e.status AS event_status')
            ->join('events e', 'e.id = ep.event_id')
            ->where('ep.user_id', $userId)
            ->orderBy('ep.generated_at', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function findWithEvent(int $passId): ?array
    {
        $row = $this->db->table($this->table . ' ep')
            ->select('ep.*, e.title AS event_title, r.approval_status AS registration_approval_status')
            ->join('events e', 'e.id = ep.event_id')
            ->join('registrations r', 'r.id = ep.registration_id', 'left')
            ->where('ep.id', $passId)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function getRecentCheckins(int $limit = 25): array
    {
        return $this->db->table('event_checkins ec')
            ->select('ec.*, ep.pass_uid, ep.holder_name, ep.college_name, ep.team_name, u.name AS verifier_name')
            ->join('event_passes ep', 'ep.id = ec.pass_id')
            ->join('users u', 'u.id = ec.verified_by')
            ->orderBy('ec.checked_in_at', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    public function getCheckins(int $eventId = 0): array
    {
        $b = $this->db->table('event_checkins ec')
            ->select('ec.*, ep.pass_uid, ep.holder_name, ep.college_name, ep.team_name, e.title AS event_title, u.name AS verifier_name')
            ->join('event_passes ep', 'ep.id = ec.pass_id')
            ->join('events e', 'e.id = ec.event_id')
            ->join('users u', 'u.id = ec.verified_by');

        if ($eventId > 0) {
            $b->where('ec.event_id', $eventId);
        }

        return $b->orderBy('ec.checked_in_at', 'DESC')->get()->getResultArray();
    }

    public function getCheckinRowsForReport(int $eventId): array
    {
        return $this->db->table('event_checkins ec')
            ->select('ec.checked_in_at, ec.verification_method, ep.pass_uid, ep.holder_name, ep.college_name, ep.team_name')
            ->join('event_passes ep', 'ep.id = ec.pass_id')
            ->where('ec.event_id', $eventId)
            ->orderBy('ec.checked_in_at', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function getStatsByEvent(int $eventId): array
    {
        return $this->db->table($this->table)
            ->select('status, COUNT(id) AS total')
            ->where('event_id', $eventId)
            ->groupBy('status')
            ->get()
            ->getResultArray();
    }

    public function countActivePasses(): int
    {
        return (int) $this->db->table($this->table)->where('status !=', 'cancelled')->countAllResults();
    }

    public function isVerifierAllowedForEvent(int $verifierId, int $eventId): bool
    {
        $permCount = $this->db->table('verification_staff_permissions')
            ->where(['user_id' => $verifierId, 'is_active' => 1])
            ->countAllResults();
        if ($permCount === 0) {
            return true;
        }

        return $this->db->table('verification_staff_permissions')
            ->where(['event_id' => $eventId, 'user_id' => $verifierId, 'is_active' => 1])
            ->countAllResults() > 0;
    }

    public function findWithRegistrationAndEventByCode(string $passUid, string $qrToken): ?array
    {
        $row = $this->db->table($this->table . ' ep')
            ->select('ep.*, r.approval_status, e.title AS event_title')
            ->join('registrations r', 'r.id = ep.registration_id')
            ->join('events e', 'e.id = ep.event_id')
            ->groupStart()
                ->where('ep.pass_uid', $passUid)
                ->orWhere('ep.qr_token', $qrToken)
            ->groupEnd()
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function getCheckinByPassId(int $passId): ?array
    {
        $row = $this->db->table('event_checkins')->where('pass_id', $passId)->get()->getRowArray();
        return $row ?: null;
    }

    public function recordCheckin(array $pass, int $verifierId, string $method, string $ipAddress, string $now): void
    {
        $this->db->transStart();
        $this->db->table('event_checkins')->insert([
            'pass_id'             => (int) $pass['id'],
            'event_id'            => (int) $pass['event_id'],
            'user_id'             => (int) $pass['user_id'],
            'verified_by'         => $verifierId,
            'verification_method' => $method === 'manual' ? 'manual' : 'qr_scan',
            'checkin_status'      => 'checked_in',
            'checked_in_at'       => $now,
        ]);
        $this->db->table($this->table)->where('id', $pass['id'])->update(['status' => 'checked_in', 'updated_at' => $now]);
        $this->logPassScan((int) $pass['id'], $pass['pass_uid'], (int) $pass['event_id'], $verifierId, $method, 'valid', $ipAddress, $now);
        $this->db->transComplete();
    }

    public function logPassScan(?int $passId, string $uid, ?int $eventId, int $verifierId, string $method, string $resultStatus, string $ipAddress, string $now): void
    {
        $this->db->table('pass_verification_logs')->insert([
            'pass_id'             => $passId,
            'queried_pass_uid'    => substr($uid, 0, 80),
            'event_id'            => $eventId,
            'verified_by'         => $verifierId,
            'verification_method' => $method === 'manual' ? 'manual' : 'qr_scan',
            'result_status'       => $resultStatus,
            'ip_address'          => $ipAddress,
            'verified_at'         => $now,
        ]);
    }
}

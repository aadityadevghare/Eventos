<?php

namespace App\Models;

use CodeIgniter\Model;

class CertificateModel extends Model
{
    protected $table            = 'certificates';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'certificate_uid',
        'verification_token',
        'event_id',
        'template_id',
        'user_id',
        'team_id',
        'category',
        'holder_name',
        'team_name',
        'college_name',
        'event_name',
        'achievement_title',
        'qr_code_path',
        'pdf_path',
        'status',
        'issued_by',
        'issued_at',
        'created_at',
        'updated_at',
    ];

    public function getForUser(int $userId): array
    {
        return $this->db->table($this->table)
            ->where('user_id', $userId)
            ->orderBy('issued_at', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function getByEvent(int $eventId = 0): array
    {
        $b = $this->db->table($this->table)->orderBy('issued_at', 'DESC');
        if ($eventId > 0) {
            $b->where('event_id', $eventId);
        }
        return $b->get()->getResultArray();
    }

    public function findByUidOrToken(string $uid): ?array
    {
        $row = $this->db->table($this->table)
            ->groupStart()
                ->where('certificate_uid', $uid)
                ->orWhere('verification_token', $uid)
            ->groupEnd()
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function getLatestRevocation(int $certificateId): ?array
    {
        $row = $this->db->table('certificate_revocations')
            ->where('certificate_id', $certificateId)
            ->orderBy('id', 'DESC')
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function logVerification(array $data): void
    {
        $this->db->table('certificate_verification_logs')->insert($data);
    }

    public function getTemplatesOrdered(): array
    {
        return $this->db->table('certificate_templates')->orderBy('id', 'DESC')->get()->getResultArray();
    }

    public function insertTemplate(array $data): int
    {
        $this->db->table('certificate_templates')->insert($data);
        return (int) $this->db->insertID();
    }

    public function getStatsByEvent(int $eventId): array
    {
        return $this->db->table($this->table)
            ->select('category, status, COUNT(id) AS total')
            ->where('event_id', $eventId)
            ->groupBy('category, status')
            ->get()
            ->getResultArray();
    }

    public function countValid(): int
    {
        return (int) $this->db->table($this->table)->where('status', 'valid')->countAllResults();
    }

    public function countValidByEvents(array $eventIds): int
    {
        if ($eventIds === []) {
            return 0;
        }
        return (int) $this->db->table($this->table)->whereIn('event_id', $eventIds)->where('status', 'valid')->countAllResults();
    }

    public function findTemplate(int $templateId): ?array
    {
        $row = $this->db->table('certificate_templates')->where('id', $templateId)->get()->getRowArray();
        return $row ?: null;
    }

    public function getDefaultTemplate(): ?array
    {
        $row = $this->db->table('certificate_templates')->orderBy('is_default', 'DESC')->get()->getRowArray();
        return $row ?: null;
    }

    public function certificateExists(int $eventId, int $userId, string $category): bool
    {
        return $this->db->table($this->table)
            ->where(['event_id' => $eventId, 'user_id' => $userId, 'category' => $category])
            ->countAllResults() > 0;
    }

    public function revokeCertificate(int $certId, int $revokedBy, string $reason, string $now): void
    {
        $this->db->transStart();
        $this->db->table($this->table)->where('id', $certId)->update(['status' => 'revoked', 'updated_at' => $now]);
        $this->db->table('certificate_revocations')->insert([
            'certificate_id' => $certId,
            'revoked_by'     => $revokedBy,
            'reason'         => $reason,
            'revoked_at'     => $now,
        ]);
        $this->db->transComplete();
    }
}

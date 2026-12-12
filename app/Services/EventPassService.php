<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class EventPassService
{
    protected BaseConnection $db;
    protected QrAndPdfService $qrPdf;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db    = $db ?? Database::connect();
        $this->qrPdf = new QrAndPdfService();
    }

    public function generateForRegistration(int $registrationId): ?array
    {
        $existing = $this->db->table('event_passes')->where('registration_id', $registrationId)->get()->getRowArray();
        if ($existing) {
            return $existing;
        }

        $reg = $this->db->table('registrations r')
            ->select('r.*, e.title AS event_title, e.venue, e.start_date, e.end_date, u.name AS holder_name, c.name AS college_name, t.team_name')
            ->join('events e', 'e.id = r.event_id')
            ->join('users u', 'u.id = r.user_id')
            ->join('colleges c', 'c.id = r.college_id', 'left')
            ->join('teams t', 't.id = r.team_id', 'left')
            ->where('r.id', $registrationId)
            ->get()
            ->getRowArray();

        if (! $reg || $reg['approval_status'] !== 'approved') {
            return null;
        }

        $passUid  = 'PASS-E' . $reg['event_id'] . '-' . str_pad((string) $reg['id'], 4, '0', STR_PAD_LEFT) . '-' . strtoupper(bin2hex(random_bytes(2)));
        $qrToken  = hash('sha256', $passUid . '|' . $reg['user_id'] . '|' . random_bytes(8));
        $now      = date('Y-m-d H:i:s');
        $dateLbl  = date('d M Y', strtotime($reg['start_date'])) . ' - ' . date('d M Y', strtotime($reg['end_date']));

        $qrRelPath = null;
        try {
            $payload   = json_encode(['pass_uid' => $passUid, 'token' => $qrToken, 'event_id' => (int) $reg['event_id']]);
            $qrRelPath = $this->qrPdf->saveQrPng($payload, 'uploads/passes/' . $passUid . '.png');
        } catch (\Throwable $e) {
            log_message('warning', 'QR PNG generation failed: ' . $e->getMessage());
        }

        $data = [
            'pass_uid'         => $passUid,
            'qr_token'         => $qrToken,
            'event_id'         => (int) $reg['event_id'],
            'registration_id'  => (int) $reg['id'],
            'user_id'          => (int) $reg['user_id'],
            'team_id'          => $reg['team_id'] ? (int) $reg['team_id'] : null,
            'holder_name'      => $reg['holder_name'],
            'college_name'     => $reg['college_name'] ?? 'Institution',
            'team_name'        => $reg['team_name'],
            'venue'            => $reg['venue'],
            'event_date_label' => $dateLbl,
            'qr_code_path'     => $qrRelPath,
            'status'           => 'active',
            'generated_at'     => $now,
            'created_at'       => $now,
            'updated_at'       => $now,
        ];

        $this->db->table('event_passes')->insert($data);
        $data['id'] = (int) $this->db->insertID();

        return $data;
    }
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class KycDocumentModel extends Model
{
    protected $table            = 'kyc_documents';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'registration_id',
        'user_id',
        'full_name_on_id',
        'college_id_number',
        'document_type',
        'file_path',
        'original_filename',
        'file_hash',
        'verification_status',
        'verified_by',
        'verified_at',
        'remarks',
        'created_at',
        'updated_at',
    ];

    public function approveRegistrationAndKyc(int $registrationId, ?int $teamId, int $actorId, string $now): void
    {
        $this->db->transStart();
        $this->db->table('registrations')->where('id', $registrationId)->update([
            'kyc_status'      => 'verified',
            'approval_status' => 'approved',
            'approved_by'     => $actorId,
            'approved_at'     => $now,
            'updated_at'      => $now,
        ]);

        $this->db->table($this->table)->where('registration_id', $registrationId)->update([
            'verification_status' => 'approved',
            'verified_by'         => $actorId,
            'verified_at'         => $now,
            'updated_at'          => $now,
        ]);

        if (! empty($teamId)) {
            $this->db->table('teams')->where('id', $teamId)->update([
                'status'     => 'approved',
                'updated_at' => $now,
            ]);
        }
        $this->db->transComplete();
    }

    public function rejectRegistrationAndKyc(int $registrationId, int $actorId, string $reason, string $now): void
    {
        $this->db->transStart();
        $this->db->table('registrations')->where('id', $registrationId)->update([
            'kyc_status'       => 'rejected',
            'approval_status'  => 'rejected',
            'rejection_reason' => $reason,
            'updated_at'       => $now,
        ]);

        $this->db->table($this->table)->where('registration_id', $registrationId)->update([
            'verification_status' => 'rejected',
            'verified_by'         => $actorId,
            'verified_at'         => $now,
            'remarks'             => $reason,
            'updated_at'          => $now,
        ]);

        // Cancel any previously active event pass when a registration is rejected
        $this->db->table('event_passes')->where('registration_id', $registrationId)->update([
            'status'     => 'cancelled',
            'updated_at' => $now,
        ]);
        $this->db->transComplete();
    }

    public function findByRegistration(int $registrationId): ?array
    {
        $row = $this->db->table($this->table)->where('registration_id', $registrationId)->get()->getRowArray();
        return $row ?: null;
    }

    public function submitKycDocument(int $registrationId, ?array $existing, array $payload, string $now): void
    {
        if ($existing) {
            $this->db->table($this->table)->where('id', $existing['id'])->update($payload);
        } else {
            $payload['created_at'] = $now;
            $this->db->table($this->table)->insert($payload);
        }

        $this->db->table('registrations')->where('id', $registrationId)->update([
            'kyc_status' => 'pending',
            'updated_at' => $now,
        ]);
    }
}

<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;
use App\Services\EventPassService;

class ParticipantController extends BaseController
{
    public function index(): string
    {
        $eventId = (int) ($this->request->getGet('event_id') ?: 0);

        $events = $this->db->table('events')->where('deleted_at IS NULL', null, false)->orderBy('created_at', 'DESC')->get()->getResultArray();
        $b = $this->db->table('registrations r')
            ->select('r.*, e.title AS event_title, u.name AS student_name, u.email AS student_email, u.department, c.name AS college_name, t.team_name, t.team_code, k.id AS kyc_id, k.full_name_on_id, k.college_id_number, k.original_filename, k.verification_status AS doc_status')
            ->join('events e', 'e.id = r.event_id')
            ->join('users u', 'u.id = r.user_id')
            ->join('colleges c', 'c.id = r.college_id', 'left')
            ->join('teams t', 't.id = r.team_id', 'left')
            ->join('kyc_documents k', 'k.registration_id = r.id', 'left');

        if ($eventId > 0) {
            $b->where('r.event_id', $eventId);
        }

        $registrations = $b->orderBy('r.created_at', 'DESC')->get()->getResultArray();

        return $this->render('teacher/participants', [
            'pageTitle'     => 'Participant Registrations & KYC Review',
            'pageSubtitle'  => 'Verify student College ID cards, approve registrations, and issue QR Event Passes',
            'events'        => $events,
            'registrations' => $registrations,
            'activeEventId' => $eventId,
        ]);
    }

    public function approve(int $registrationId)
    {
        $reg = $this->db->table('registrations')->where('id', $registrationId)->get()->getRowArray();
        if (! $reg) {
            return redirect()->back()->with('error', 'Registration not found.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transStart();
        $this->db->table('registrations')->where('id', $registrationId)->update([
            'kyc_status'      => 'verified',
            'approval_status' => 'approved',
            'approved_by'     => $this->currentUserId(),
            'approved_at'     => $now,
            'updated_at'      => $now,
        ]);

        $this->db->table('kyc_documents')->where('registration_id', $registrationId)->update([
            'verification_status' => 'approved',
            'verified_by'         => $this->currentUserId(),
            'verified_at'         => $now,
            'updated_at'          => $now,
        ]);

        if (! empty($reg['team_id'])) {
            $this->db->table('teams')->where('id', $reg['team_id'])->update(['status' => 'approved', 'updated_at' => $now]);
        }
        $this->db->transComplete();

        $pass = (new EventPassService($this->db))->generateForRegistration($registrationId);
        $this->audit->log('registration.approve', 'registrations', 'Approved registration #' . $registrationId, 'registrations', $registrationId);
        $this->notifier->send(
            (int) $reg['user_id'],
            'Registration & KYC Approved',
            'Your registration ' . $reg['registration_code'] . ' is approved.' . ($pass ? ' Event Pass ' . $pass['pass_uid'] . ' is ready.' : ''),
            'success',
            (int) $reg['event_id'],
            '/student/passes'
        );

        return redirect()->back()->with('success', 'Registration approved and QR Event Pass generated.');
    }

    public function reject(int $registrationId)
    {
        $reg = $this->db->table('registrations')->where('id', $registrationId)->get()->getRowArray();
        if (! $reg) {
            return redirect()->back()->with('error', 'Registration not found.');
        }

        $reason = trim((string) $this->request->getPost('reason')) ?: 'KYC verification rejected by coordinator';
        $now    = date('Y-m-d H:i:s');

        $this->db->table('registrations')->where('id', $registrationId)->update([
            'kyc_status'       => 'rejected',
            'approval_status'  => 'rejected',
            'rejection_reason' => $reason,
            'updated_at'       => $now,
        ]);
        $this->db->table('kyc_documents')->where('registration_id', $registrationId)->update([
            'verification_status' => 'rejected',
            'verified_by'         => $this->currentUserId(),
            'verified_at'         => $now,
            'remarks'             => $reason,
            'updated_at'          => $now,
        ]);

        $this->audit->log('registration.reject', 'registrations', 'Rejected registration #' . $registrationId . ': ' . $reason, 'registrations', $registrationId);
        $this->notifier->send((int) $reg['user_id'], 'Registration / KYC Rejected', 'Reason: ' . $reason, 'warning', (int) $reg['event_id'], '/student/teams');

        return redirect()->back()->with('success', 'Registration rejected.');
    }

    public function viewKycFile(int $kycId)
    {
        $kyc = $this->db->table('kyc_documents')->where('id', $kycId)->get()->getRowArray();
        if (! $kyc) {
            return $this->response->setStatusCode(404)->setBody('KYC file not found.');
        }

        $fullPath = WRITEPATH . 'uploads/' . ltrim($kyc['file_path'], '/');
        if (! is_file($fullPath)) {
            return $this->response->setStatusCode(404)->setBody('Sample or missing KYC file on disk (' . esc($kyc['original_filename']) . ').');
        }

        $mime = mime_content_type($fullPath) ?: 'application/octet-stream';
        return $this->response
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'inline; filename="' . basename($kyc['original_filename']) . '"')
            ->setBody((string) file_get_contents($fullPath));
    }
}

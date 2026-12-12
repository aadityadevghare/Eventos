<?php

namespace App\Controllers;

use App\Services\QrAndPdfService;

class EventPassController extends BaseController
{
    public function studentPasses(): string
    {
        $userId = $this->currentUserId();
        $passes = $this->db->table('event_passes ep')
            ->select('ep.*, e.title AS event_title, e.status AS event_status')
            ->join('events e', 'e.id = ep.event_id')
            ->where('ep.user_id', $userId)
            ->orderBy('ep.generated_at', 'DESC')
            ->get()
            ->getResultArray();

        $qrSvc     = new QrAndPdfService();
        $qrMap     = [];
        foreach ($passes as $p) {
            $payload = json_encode(['pass_uid' => $p['pass_uid'], 'token' => $p['qr_token'], 'event_id' => (int) $p['event_id']]);
            $qrMap[(int) $p['id']] = $qrSvc->generateQrDataUri($payload);
        }

        return $this->render('student/passes', [
            'pageTitle'    => 'My Digital Event Passes',
            'pageSubtitle' => 'Present your QR Event Pass at the venue check-in desk',
            'passes'       => $passes,
            'qrMap'        => $qrMap,
        ]);
    }

    public function downloadPdf(int $passId)
    {
        $pass = $this->db->table('event_passes ep')
            ->select('ep.*, e.title AS event_title')
            ->join('events e', 'e.id = ep.event_id')
            ->where('ep.id', $passId)
            ->get()
            ->getRowArray();

        if (! $pass) {
            return redirect()->back()->with('error', 'Event pass not found.');
        }

        if (has_role('student') && (int) $pass['user_id'] !== $this->currentUserId()) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        $qrSvc     = new QrAndPdfService();
        $payload   = json_encode(['pass_uid' => $pass['pass_uid'], 'token' => $pass['qr_token'], 'event_id' => (int) $pass['event_id']]);
        $qrDataUri = $qrSvc->generateQrDataUri($payload);

        $html = view('passes/pdf_template', [
            'pass'      => $pass,
            'qrDataUri' => $qrDataUri,
        ]);

        return $qrSvc->streamPdf($html, $pass['pass_uid'] . '.pdf', 'A5', 'portrait', true);
    }

    public function scanner(): string
    {
        $events  = $this->db->table('events')->where('deleted_at IS NULL', null, false)->orderBy('start_date', 'DESC')->get()->getResultArray();
        $eventId = (int) ($this->request->getGet('event_id') ?: ($events[0]['id'] ?? 0));

        $recentCheckins = $this->db->table('event_checkins ec')
            ->select('ec.*, ep.pass_uid, ep.holder_name, ep.college_name, ep.team_name, u.name AS verifier_name')
            ->join('event_passes ep', 'ep.id = ec.pass_id')
            ->join('users u', 'u.id = ec.verified_by')
            ->orderBy('ec.checked_in_at', 'DESC')
            ->limit(25)
            ->get()
            ->getResultArray();

        return $this->render('passes/scanner', [
            'pageTitle'      => 'Event-Day Pass Scanner & Verification',
            'pageSubtitle'   => 'Scan QR passes via camera or verify Pass ID manually with duplicate-entry protection',
            'events'         => $events,
            'activeEventId'  => $eventId,
            'recentCheckins' => $recentCheckins,
        ]);
    }

    public function checkins(): string
    {
        $eventId = (int) ($this->request->getGet('event_id') ?: 0);
        $events  = $this->db->table('events')->where('deleted_at IS NULL', null, false)->get()->getResultArray();

        $b = $this->db->table('event_checkins ec')
            ->select('ec.*, ep.pass_uid, ep.holder_name, ep.college_name, ep.team_name, e.title AS event_title, u.name AS verifier_name')
            ->join('event_passes ep', 'ep.id = ec.pass_id')
            ->join('events e', 'e.id = ec.event_id')
            ->join('users u', 'u.id = ec.verified_by');
        if ($eventId > 0) {
            $b->where('ec.event_id', $eventId);
        }

        return $this->render('passes/checkins', [
            'pageTitle'     => 'Event Check-In Attendance Log',
            'pageSubtitle'  => 'Verified venue check-ins and duplicate prevention audit',
            'events'        => $events,
            'activeEventId' => $eventId,
            'checkins'      => $b->orderBy('ec.checked_in_at', 'DESC')->get()->getResultArray(),
        ]);
    }

    public function verifyAjax()
    {
        $rawCode        = trim((string) $this->request->getPost('code'));
        $selectedEvent  = (int) $this->request->getPost('event_id');
        $method         = (string) ($this->request->getPost('method') ?: 'qr_scan');
        $doCheckIn      = (bool) $this->request->getPost('confirm_checkin');
        $verifierId     = $this->currentUserId();

        // Restrict verifier role to authorized event_id if configured
        if (has_role('verifier') && $selectedEvent > 0) {
            $permCount = $this->db->table('verification_staff_permissions')
                ->where(['user_id' => $verifierId, 'is_active' => 1])
                ->countAllResults();
            if ($permCount > 0) {
                $allowed = $this->db->table('verification_staff_permissions')
                    ->where(['event_id' => $selectedEvent, 'user_id' => $verifierId, 'is_active' => 1])
                    ->countAllResults();
                if ($allowed === 0) {
                    return $this->jsonOk([
                        'status_code' => 'wrong_event',
                        'label'       => 'Unauthorized Event',
                        'message'     => 'You are not assigned as verification staff for this selected event.',
                    ]);
                }
            }
        }

        $passUid = $rawCode;
        $qrToken = $rawCode;
        if (str_starts_with($rawCode, '{')) {
            $decoded = json_decode($rawCode, true);
            if (is_array($decoded)) {
                $passUid = (string) ($decoded['pass_uid'] ?? $rawCode);
                $qrToken = (string) ($decoded['token'] ?? $rawCode);
            }
        }

        $pass = $this->db->table('event_passes ep')
            ->select('ep.*, r.approval_status, e.title AS event_title')
            ->join('registrations r', 'r.id = ep.registration_id')
            ->join('events e', 'e.id = ep.event_id')
            ->groupStart()
                ->where('ep.pass_uid', $passUid)
                ->orWhere('ep.qr_token', $qrToken)
            ->groupEnd()
            ->get()
            ->getRowArray();

        $now = date('Y-m-d H:i:s');

        if (! $pass) {
            $this->logPassScan(null, $passUid, $selectedEvent ?: null, $verifierId, $method, 'invalid', $now);
            return $this->jsonOk(['status_code' => 'invalid', 'label' => 'Invalid Pass', 'message' => 'No matching Event Pass found for code: ' . $passUid]);
        }

        if ($selectedEvent > 0 && (int) $pass['event_id'] !== $selectedEvent) {
            $this->logPassScan((int) $pass['id'], $pass['pass_uid'], (int) $pass['event_id'], $verifierId, $method, 'wrong_event', $now);
            return $this->jsonOk([
                'status_code' => 'wrong_event',
                'label'       => 'Wrong Event',
                'message'     => 'This pass belongs to "' . $pass['event_title'] . '", not the selected event.',
                'pass'        => $pass,
            ]);
        }

        if ($pass['status'] === 'cancelled' || $pass['approval_status'] !== 'approved') {
            $this->logPassScan((int) $pass['id'], $pass['pass_uid'], (int) $pass['event_id'], $verifierId, $method, 'cancelled_registration', $now);
            return $this->jsonOk([
                'status_code' => 'cancelled_registration',
                'label'       => 'Cancelled Registration',
                'message'     => 'Registration or pass has been cancelled/rejected.',
                'pass'        => $pass,
            ]);
        }

        $existingCheckin = $this->db->table('event_checkins')->where('pass_id', $pass['id'])->get()->getRowArray();
        if ($existingCheckin || $pass['status'] === 'checked_in') {
            $this->logPassScan((int) $pass['id'], $pass['pass_uid'], (int) $pass['event_id'], $verifierId, $method, 'already_checked_in', $now);
            return $this->jsonOk([
                'status_code' => 'already_checked_in',
                'label'       => 'Already Checked In',
                'message'     => 'Duplicate entry blocked! Checked in at ' . ($existingCheckin['checked_in_at'] ?? $now),
                'pass'        => $pass,
            ]);
        }

        if ($doCheckIn) {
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
            $this->db->table('event_passes')->where('id', $pass['id'])->update(['status' => 'checked_in', 'updated_at' => $now]);
            $this->logPassScan((int) $pass['id'], $pass['pass_uid'], (int) $pass['event_id'], $verifierId, $method, 'valid', $now);
            $this->db->transComplete();

            $this->audit->log('pass.checkin', 'passes', "Checked in {$pass['pass_uid']} ({$pass['holder_name']})", 'event_passes', (int) $pass['id']);

            return $this->jsonOk([
                'status_code' => 'checked_in_now',
                'label'       => 'Valid Pass — Checked In!',
                'message'     => $pass['holder_name'] . ' checked in successfully at ' . $now,
                'pass'        => $pass,
            ]);
        }

        $this->logPassScan((int) $pass['id'], $pass['pass_uid'], (int) $pass['event_id'], $verifierId, $method, 'valid', $now);
        return $this->jsonOk([
            'status_code' => 'valid',
            'label'       => 'Valid Pass',
            'message'     => 'Pass verified. Ready for check-in.',
            'pass'        => $pass,
        ]);
    }

    protected function logPassScan(?int $passId, string $uid, ?int $eventId, int $verifierId, string $method, string $resultStatus, string $now): void
    {
        $this->db->table('pass_verification_logs')->insert([
            'pass_id'             => $passId,
            'queried_pass_uid'    => substr($uid, 0, 80),
            'event_id'            => $eventId,
            'verified_by'         => $verifierId,
            'verification_method' => $method === 'manual' ? 'manual' : 'qr_scan',
            'result_status'       => $resultStatus,
            'ip_address'          => $this->request->getIPAddress(),
            'verified_at'         => $now,
        ]);
    }
}

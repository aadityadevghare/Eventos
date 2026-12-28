<?php

namespace App\Controllers;

use App\Models\EventModel;
use App\Models\EventPassModel;
use App\Services\QrAndPdfService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class EventPassController extends BaseController
{
    protected EventPassModel $eventPassModel;
    protected EventModel $eventModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->eventPassModel = new EventPassModel($this->db);
        $this->eventModel     = new EventModel($this->db);
    }

    public function studentPasses(): string
    {
        $passes = $this->eventPassModel->getForUser($this->currentUserId());
        $qrSvc  = new QrAndPdfService();
        $qrMap  = [];
        foreach ($passes as $p) {
            $payload = json_encode(['pass_uid' => $p['pass_uid'], 'token' => $p['qr_token'], 'event_id' => (int) $p['event_id']]);
            $qrMap[(int) $p['id']] = $qrSvc->generateQrDataUri($payload);
        }

        return $this->appTemplate('student/passes', [
            'pageTitle'    => 'My Digital Event Passes',
            'pageSubtitle' => 'Present your QR Event Pass at the venue check-in desk',
            'passes'       => $passes,
            'qrMap'        => $qrMap,
        ]);
    }

    public function downloadPdf(int $passId)
    {
        $pass = $this->eventPassModel->findWithEvent($passId);
        if (! $pass) {
            return redirect()->back()->with('error', 'Event pass not found.');
        }

        if (has_role('student') && (int) $pass['user_id'] !== $this->currentUserId()) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        $isPassStaff = has_any_permission(['passes.manage', 'passes.scan']);
        if (! $isPassStaff && (($pass['status'] ?? '') === 'cancelled' || ($pass['registration_approval_status'] ?? 'approved') !== 'approved')) {
            return $this->response->setStatusCode(403)->setBody('Forbidden: Pass has been cancelled or registration is no longer approved.');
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
        $events         = $this->eventModel->getAllActiveEvents();
        $eventId        = (int) ($this->request->getGet('event_id') ?: ($events[0]['id'] ?? 0));
        $recentCheckins = $this->eventPassModel->getRecentCheckins(25);

        return $this->appTemplate('passes/scanner', [
            'pageTitle'      => 'Event-Day Pass Scanner & Verification',
            'pageSubtitle'   => 'Scan QR passes via camera or verify Pass ID manually with duplicate-entry protection',
            'events'         => $events,
            'activeEventId'  => $eventId,
            'recentCheckins' => $recentCheckins,
        ]);
    }

    public function checkins(): string
    {
        $eventId  = (int) ($this->request->getGet('event_id') ?: 0);
        $events   = $this->eventModel->getAllActiveEvents();
        $checkins = $this->eventPassModel->getCheckins($eventId);

        return $this->appTemplate('passes/checkins', [
            'pageTitle'     => 'Event Check-In Attendance Log',
            'pageSubtitle'  => 'Verified venue check-ins and duplicate prevention audit',
            'events'        => $events,
            'activeEventId' => $eventId,
            'checkins'      => $checkins,
        ]);
    }

    public function verifyAjax()
    {
        $rawCode       = trim((string) $this->request->getPost('code'));
        $selectedEvent = (int) $this->request->getPost('event_id');
        $method        = (string) ($this->request->getPost('method') ?: 'qr_scan');
        $doCheckIn     = (bool) $this->request->getPost('confirm_checkin');
        $verifierId    = $this->currentUserId();

        // Restrict verifier role to authorized event_id if configured
        if (has_role('verifier') && $selectedEvent > 0 && ! $this->eventPassModel->isVerifierAllowedForEvent($verifierId, $selectedEvent)) {
            return $this->jsonOk([
                'status_code' => 'wrong_event',
                'label'       => 'Unauthorized Event',
                'message'     => 'You are not assigned as verification staff for this selected event.',
            ]);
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

        $pass = $this->eventPassModel->findWithRegistrationAndEventByCode($passUid, $qrToken);
        $now  = date('Y-m-d H:i:s');
        $ip   = $this->request->getIPAddress();

        if (! $pass) {
            $this->eventPassModel->logPassScan(null, $passUid, $selectedEvent ?: null, $verifierId, $method, 'invalid', $ip, $now);
            return $this->jsonOk(['status_code' => 'invalid', 'label' => 'Invalid Pass', 'message' => 'No matching Event Pass found for code: ' . $passUid]);
        }

        if ($selectedEvent > 0 && (int) $pass['event_id'] !== $selectedEvent) {
            $this->eventPassModel->logPassScan((int) $pass['id'], $pass['pass_uid'], (int) $pass['event_id'], $verifierId, $method, 'wrong_event', $ip, $now);
            return $this->jsonOk([
                'status_code' => 'wrong_event',
                'label'       => 'Wrong Event',
                'message'     => 'This pass belongs to "' . $pass['event_title'] . '", not the selected event.',
                'pass'        => $pass,
            ]);
        }

        if ($pass['status'] === 'cancelled' || $pass['approval_status'] !== 'approved') {
            $this->eventPassModel->logPassScan((int) $pass['id'], $pass['pass_uid'], (int) $pass['event_id'], $verifierId, $method, 'cancelled_registration', $ip, $now);
            return $this->jsonOk([
                'status_code' => 'cancelled_registration',
                'label'       => 'Cancelled Registration',
                'message'     => 'Registration or pass has been cancelled/rejected.',
                'pass'        => $pass,
            ]);
        }

        $existingCheckin = $this->eventPassModel->getCheckinByPassId((int) $pass['id']);
        if ($existingCheckin || $pass['status'] === 'checked_in') {
            $this->eventPassModel->logPassScan((int) $pass['id'], $pass['pass_uid'], (int) $pass['event_id'], $verifierId, $method, 'already_checked_in', $ip, $now);
            return $this->jsonOk([
                'status_code' => 'already_checked_in',
                'label'       => 'Already Checked In',
                'message'     => 'Duplicate entry blocked! Checked in at ' . ($existingCheckin['checked_in_at'] ?? $now),
                'pass'        => $pass,
            ]);
        }

        if ($doCheckIn) {
            $this->eventPassModel->recordCheckin($pass, $verifierId, $method, $ip, $now);
            $this->audit->log('pass.checkin', 'passes', "Checked in {$pass['pass_uid']} ({$pass['holder_name']})", 'event_passes', (int) $pass['id']);

            return $this->jsonOk([
                'status_code' => 'checked_in_now',
                'label'       => 'Valid Pass — Checked In!',
                'message'     => $pass['holder_name'] . ' checked in successfully at ' . $now,
                'pass'        => $pass,
            ]);
        }

        $this->eventPassModel->logPassScan((int) $pass['id'], $pass['pass_uid'], (int) $pass['event_id'], $verifierId, $method, 'valid', $ip, $now);
        return $this->jsonOk([
            'status_code' => 'valid',
            'label'       => 'Valid Pass',
            'message'     => 'Pass verified. Ready for check-in.',
            'pass'        => $pass,
        ]);
    }
}

<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;
use App\Models\EventModel;
use App\Models\KycDocumentModel;
use App\Models\RegistrationModel;
use App\Services\EventPassService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class ParticipantController extends BaseController
{
    protected EventModel $eventModel;
    protected RegistrationModel $registrationModel;
    protected KycDocumentModel $kycDocumentModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->eventModel        = new EventModel($this->db);
        $this->registrationModel = new RegistrationModel($this->db);
        $this->kycDocumentModel  = new KycDocumentModel($this->db);
    }

    public function index(): string
    {
        $eventId       = (int) ($this->request->getGet('event_id') ?: 0);
        $events        = $this->eventModel->getAllActiveEvents();
        $registrations = $this->registrationModel->getForParticipantReview($eventId);

        return $this->appTemplate('teacher/participants', [
            'pageTitle'     => 'Participant Registrations & KYC Review',
            'pageSubtitle'  => 'Verify student College ID cards, approve registrations, and issue QR Event Passes',
            'events'        => $events,
            'registrations' => $registrations,
            'activeEventId' => $eventId,
        ]);
    }

    public function approve(int $registrationId)
    {
        $reg = $this->registrationModel->find($registrationId);
        if (! $reg) {
            return redirect()->back()->with('error', 'Registration not found.');
        }

        $now = date('Y-m-d H:i:s');
        $this->kycDocumentModel->approveRegistrationAndKyc(
            $registrationId,
            ! empty($reg['team_id']) ? (int) $reg['team_id'] : null,
            $this->currentUserId(),
            $now
        );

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

        return redirect()->to($this->safeRedirectUrl(base_url('teacher/participants?event_id=' . (int) $reg['event_id'])))
            ->with('success', 'Registration approved and QR Event Pass generated.');
    }

    public function reject(int $registrationId)
    {
        $reg = $this->registrationModel->find($registrationId);
        if (! $reg) {
            return redirect()->back()->with('error', 'Registration not found.');
        }

        $reason = trim((string) $this->request->getPost('reason')) ?: 'KYC verification rejected by coordinator';
        $now    = date('Y-m-d H:i:s');

        $this->kycDocumentModel->rejectRegistrationAndKyc($registrationId, $this->currentUserId(), $reason, $now);

        $this->audit->log('registration.reject', 'registrations', 'Rejected registration #' . $registrationId . ': ' . $reason, 'registrations', $registrationId);
        $this->notifier->send((int) $reg['user_id'], 'Registration / KYC Rejected', 'Reason: ' . $reason, 'warning', (int) $reg['event_id'], '/student/teams');

        return redirect()->to($this->safeRedirectUrl(base_url('teacher/participants?event_id=' . (int) $reg['event_id'])))
            ->with('success', 'Registration rejected.');
    }

    public function viewKycFile(int $kycId)
    {
        $kyc = $this->kycDocumentModel->find($kycId);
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

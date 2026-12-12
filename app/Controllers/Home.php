<?php

namespace App\Controllers;

use App\Models\CertificateModel;
use App\Models\CollegeModel;
use App\Models\EventModel;
use App\Models\RegistrationModel;
use App\Services\AuthService;
use App\Services\EmailValidationService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * Home Controller
 * Renders the public landing page with live events and handles role-based dashboard redirects.
 */
class Home extends BaseController
{
    protected EventModel $eventModel;
    protected CollegeModel $collegeModel;
    protected RegistrationModel $registrationModel;
    protected CertificateModel $certificateModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->eventModel        = new EventModel($this->db);
        $this->collegeModel      = new CollegeModel($this->db);
        $this->registrationModel = new RegistrationModel($this->db);
        $this->certificateModel  = new CertificateModel($this->db);
    }

    // =========================================================================
    // SECTION 1: PUBLIC LANDING PAGE
    // =========================================================================
    public function index(): string
    {
        $events     = [];
        $stats      = ['events' => 0, 'colleges' => 0, 'participants' => 0, 'certificates' => 0];
        $needsSetup = false;

        try {
            $events                = $this->eventModel->getPublicFeatured(6);
            $stats['events']       = $this->eventModel->countTotal();
            $stats['colleges']     = $this->collegeModel->countActive();
            $stats['participants'] = $this->registrationModel->countApproved();
            $stats['certificates'] = $this->certificateModel->countValid();
        } catch (\Throwable $e) {
            $needsSetup = true;
        }

        return $this->publicTemplate('public/home', [
            'pageTitle'  => 'Drishya EventOS — Hackathon & Event Management Platform',
            'events'     => $events,
            'stats'      => $stats,
            'needsSetup' => $needsSetup,
        ]);
    }

    // =========================================================================
    // SECTION 2: AUTHENTICATED ROLE DASHBOARD REDIRECT
    // =========================================================================
    public function dashboardRedirect()
    {
        $role = $this->currentRole();
        if (! $role) {
            return redirect()->to(base_url('login'));
        }

        return redirect()->to((new AuthService())->roleHomeUrl($role));
    }

    // =========================================================================
    // SECTION 3: LIVE REAL-EMAIL VALIDATION ENDPOINT
    // =========================================================================
    public function validateEmail()
    {
        $email  = (string) ($this->request->getPost('email') ?? $this->request->getGet('email') ?? '');
        $result = (new EmailValidationService())->validate($email, ENVIRONMENT !== 'testing');

        return $this->jsonOk([
            'valid'      => (bool) $result['ok'],
            'email'      => $result['email'],
            'message'    => $result['ok'] ? 'Valid email domain verified (MX record active).' : ($result['error'] ?? 'Invalid email.'),
            'suggestion' => $result['suggestion'] ?? null,
        ]);
    }
}

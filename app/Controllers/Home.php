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

        $homeUrl = rtrim(base_url('/'), '/') . '/';
        $eventSchemas = [];
        foreach ($events as $ev) {
            if (empty($ev['title'])) {
                continue;
            }
            $eventSchemas[] = [
                '@type'               => 'Event',
                'name'                => (string) $ev['title'],
                'description'         => trim(strip_tags((string) ($ev['description'] ?? 'Technical competition hosted on OUTPLAY.'))) ?: 'Technical competition hosted on OUTPLAY.',
                'startDate'           => ! empty($ev['start_date']) ? date('c', strtotime((string) $ev['start_date'])) : date('c'),
                'endDate'             => ! empty($ev['end_date']) ? date('c', strtotime((string) $ev['end_date'])) : date('c'),
                'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
                'eventStatus'         => 'https://schema.org/EventScheduled',
                'location'            => [
                    '@type' => 'Place',
                    'name'  => trim((string) ($ev['venue'] ?? '')) ?: 'Campus Competition Arena',
                ],
                'organizer' => [
                    '@type' => 'Organization',
                    'name'  => 'OUTPLAY',
                    'url'   => $homeUrl,
                ],
            ];
        }

        $structuredData = [
            '@context' => 'https://schema.org',
            '@graph'   => array_merge([
                [
                    '@type' => 'Organization',
                    '@id'   => $homeUrl . '#organization',
                    'name'  => 'OUTPLAY',
                    'url'   => $homeUrl,
                    'logo'  => base_url('assets/img/outplay/outplay-mark.svg'),
                    'founder' => [
                        ['@type' => 'Person', 'name' => 'AADITYA SANTOSH DEVGHARE'],
                        ['@type' => 'Person', 'name' => 'SONAL KAMLESH TRIPATHI'],
                    ],
                ],
                [
                    '@type'       => 'WebSite',
                    '@id'         => $homeUrl . '#website',
                    'name'        => 'OUTPLAY',
                    'url'         => $homeUrl,
                    'description' => 'Event Management, Hackathon Evaluation & Automation Platform',
                    'author'      => [
                        ['@type' => 'Person', 'name' => 'AADITYA SANTOSH DEVGHARE'],
                        ['@type' => 'Person', 'name' => 'SONAL KAMLESH TRIPATHI'],
                    ],
                ],
                [
                    '@type'               => 'SoftwareApplication',
                    'name'                => 'OUTPLAY',
                    'applicationCategory' => 'EducationalApplication',
                    'operatingSystem'     => 'Web',
                    'url'                 => $homeUrl,
                    'description'         => 'Centralized competition and hackathon platform featuring anonymous blind evaluation, 3D laboratory seat allocation, automated weighted ranking, QR event passes, and verifiable certificates.',
                    'author'              => [
                        ['@type' => 'Person', 'name' => 'AADITYA SANTOSH DEVGHARE'],
                        ['@type' => 'Person', 'name' => 'SONAL KAMLESH TRIPATHI'],
                    ],
                    'featureList' => [
                        'Anonymous blind project judging with masked team and college identities',
                        'Automated multi-round weighted rubric scoring and immutable audit trail',
                        'Interactive 3D laboratory seating layout and workstation allocation',
                        'QR-verified event gate passes and public certificate authenticity lookup',
                    ],
                ],
                [
                    '@type'      => 'FAQPage',
                    'mainEntity' => [
                        [
                            '@type' => 'Question',
                            'name'  => 'What is OUTPLAY?',
                            'acceptedAnswer' => [
                                '@type' => 'Answer',
                                'text'  => 'OUTPLAY is a centralized event management, hackathon evaluation, and automation platform engineered by AADITYA SANTOSH DEVGHARE and SONAL KAMLESH TRIPATHI for registrations, team builds, anonymous judging, 3D lab seat allocation, QR event passes, and verifiable digital certificates.',
                            ],
                        ],
                        [
                            '@type' => 'Question',
                            'name'  => 'How does OUTPLAY prevent judging bias during hackathons?',
                            'acceptedAnswer' => [
                                '@type' => 'Answer',
                                'text'  => 'Judges receive anonymized project identifiers with participant names, team names, and colleges hidden during evaluation, and submitted scores are locked with an immutable audit log.',
                            ],
                        ],
                        [
                            '@type' => 'Question',
                            'name'  => 'How can anyone verify an OUTPLAY certificate?',
                            'acceptedAnswer' => [
                                '@type' => 'Answer',
                                'text'  => 'Every certificate includes a unique verification ID and QR code that can be checked publicly on the Verify Certificate page to confirm whether the credential is valid or revoked.',
                            ],
                        ],
                        [
                            '@type' => 'Question',
                            'name'  => 'Who are the authors of OUTPLAY?',
                            'acceptedAnswer' => [
                                '@type' => 'Answer',
                                'text'  => 'OUTPLAY was authored and engineered by AADITYA SANTOSH DEVGHARE and SONAL KAMLESH TRIPATHI.',
                            ],
                        ],
                    ],
                ],
            ], $eventSchemas),
        ];

        return $this->publicTemplate('public/home', [
            'pageTitle'       => 'OUTPLAY — Competitions, Hackathons & Events Platform',
            'metaDescription' => 'OUTPLAY by AADITYA SANTOSH DEVGHARE & SONAL KAMLESH TRIPATHI — hackathon evaluation, blind judging, 3D lab allocation, QR event passes, and verifiable certificates.',
            'metaKeywords'    => 'OUTPLAY, hackathon evaluation platform, campus competition management, anonymous blind judging, 3D laboratory seat allocation, QR certificate verification',
            'canonicalUrl'    => $homeUrl,
            'metaRobots'      => 'index, follow, max-image-preview:large, max-snippet:-1',
            'ogImage'         => base_url('assets/img/outplay/hero-code-sprint.jpg'),
            'structuredData'  => $structuredData,
            'events'          => $events,
            'stats'           => $stats,
            'needsSetup'      => $needsSetup,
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

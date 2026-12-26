<?php

namespace App\Controllers;

use App\Models\CertificateModel;
use App\Models\EventModel;
use App\Models\RegistrationModel;
use App\Models\ResultModel;
use App\Services\FileUploadService;
use App\Services\QrAndPdfService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class CertificateController extends BaseController
{
    protected CertificateModel $certificateModel;
    protected EventModel $eventModel;
    protected RegistrationModel $registrationModel;
    protected ResultModel $resultModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->certificateModel  = new CertificateModel($this->db);
        $this->eventModel        = new EventModel($this->db);
        $this->registrationModel = new RegistrationModel($this->db);
        $this->resultModel       = new ResultModel($this->db);
    }

    public function index(): string
    {
        $events       = $this->eventModel->getAllActiveEvents();
        $eventId      = (int) ($this->request->getGet('event_id') ?: ($events[0]['id'] ?? 0));
        $templates    = $this->certificateModel->getTemplatesOrdered();
        $certificates = $this->certificateModel->getByEvent($eventId);

        return $this->appTemplate('certificates/index', [
            'pageTitle'     => 'Certificate Design & Issuance',
            'pageSubtitle'  => 'Design certificate templates, auto-generate winner/participation PDFs, and manage revocations',
            'events'        => $events,
            'activeEventId' => $eventId,
            'templates'     => $templates,
            'certificates'  => $certificates,
        ]);
    }

    public function storeTemplate()
    {
        $title = trim((string) $this->request->getPost('title'));
        if ($title === '') {
            return redirect()->back()->with('error', 'Template title is required.');
        }

        $uploadSvc = new FileUploadService($this->db);
        $bgPath = $logoPath = $sigPath = null;

        foreach (['background' => 'bgPath', 'logo' => 'logoPath', 'signature' => 'sigPath'] as $field => $var) {
            $f = $this->request->getFile($field);
            if ($f && $f->isValid() && ! $f->hasMoved()) {
                $up = $uploadSvc->storePublic($f, 'templates', ['png', 'jpg', 'jpeg', 'webp'], 4096);
                if ($up['ok']) {
                    $$var = $up['relative_path'];
                }
            }
        }

        $now = date('Y-m-d H:i:s');
        $this->certificateModel->insertTemplate([
            'event_id'        => $this->request->getPost('event_id') ? (int) $this->request->getPost('event_id') : null,
            'title'           => $title,
            'category'        => (string) ($this->request->getPost('category') ?: 'participation'),
            'background_path' => $bgPath,
            'logo_path'       => $logoPath,
            'signature_path'  => $sigPath,
            'signatory_name'  => trim((string) ($this->request->getPost('signatory_name') ?: 'Event Convener')),
            'signatory_title' => trim((string) ($this->request->getPost('signatory_title') ?: 'College President')),
            'header_text'     => trim((string) ($this->request->getPost('header_text') ?: 'CERTIFICATE OF ACHIEVEMENT')),
            'body_template'   => trim((string) ($this->request->getPost('body_template') ?: 'This is to proudly certify that {{holder_name}} representing {{college_name}} participated in {{event_name}} and achieved {{achievement_title}}.')),
            'primary_color'   => trim((string) ($this->request->getPost('primary_color') ?: '#0f172a')),
            'accent_color'    => trim((string) ($this->request->getPost('accent_color') ?: '#2563eb')),
            'is_default'      => 1,
            'created_by'      => $this->currentUserId(),
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);

        $this->audit->log('certificate_template.create', 'certificates', 'Created certificate template: ' . $title);
        return redirect()->to(base_url('certificates'))->with('success', 'Certificate template saved.');
    }

    public function generateForEvent(int $eventId)
    {
        $event = $this->eventModel->find($eventId);
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }

        $templateId = $this->request->getPost('template_id') ? (int) $this->request->getPost('template_id') : null;
        if (! $templateId) {
            $tpl        = $this->certificateModel->getDefaultTemplate();
            $templateId = $tpl['id'] ?? null;
        }

        $regs      = $this->registrationModel->getApprovedForCertificateGeneration($eventId);
        $published = $this->resultModel->getRawPublishedByEvent($eventId);
        $awardByTeam = [];
        $awardByUser = [];
        foreach ($published as $pr) {
            if (! empty($pr['team_id'])) {
                $awardByTeam[(int) $pr['team_id']] = $pr['award_category'];
            }
            $awardByUser[(int) $pr['user_id']] = $pr['award_category'];
        }

        $now     = date('Y-m-d H:i:s');
        $created = 0;

        foreach ($regs as $r) {
            $uid      = (int) $r['user_id'];
            $tid      = $r['team_id'] ? (int) $r['team_id'] : null;
            $category = ($tid && isset($awardByTeam[$tid])) ? $awardByTeam[$tid] : ($awardByUser[$uid] ?? 'participation');
            if (! in_array($category, ['first', 'second', 'third', 'special'], true)) {
                $certCategory = 'participation';
                $achTitle     = 'Active Event Participation';
            } else {
                $certCategory = match ($category) {
                    'first'   => 'first_place',
                    'second'  => 'second_place',
                    'third'   => 'third_place',
                    'special' => 'special',
                };
                $achTitle = match ($category) {
                    'first'   => 'First Place Winner (1st Rank)',
                    'second'  => 'Second Place Winner (2nd Rank)',
                    'third'   => 'Third Place Winner (3rd Rank)',
                    'special' => 'Special Jury Recognition',
                };
            }

            if ($this->certificateModel->certificateExists($eventId, $uid, $certCategory)) {
                continue;
            }

            $certUid  = 'CERT-E' . $eventId . '-' . strtoupper(bin2hex(random_bytes(3)));
            $verToken = hash('sha256', $certUid . '|' . $uid . '|' . random_bytes(6));

            $this->certificateModel->insert([
                'certificate_uid'    => $certUid,
                'verification_token' => $verToken,
                'event_id'           => $eventId,
                'template_id'        => $templateId,
                'user_id'            => $uid,
                'team_id'            => $tid,
                'category'           => $certCategory,
                'holder_name'        => $r['holder_name'],
                'team_name'          => $r['team_name'],
                'college_name'       => $r['college_name'] ?? 'Institution',
                'event_name'         => $event['title'],
                'achievement_title'  => $achTitle,
                'status'             => 'valid',
                'issued_by'          => $this->currentUserId(),
                'issued_at'          => $now,
                'created_at'         => $now,
                'updated_at'         => $now,
            ]);
            $created++;

            $this->notifier->send($uid, 'Certificate Issued: ' . $event['title'], "Your {$achTitle} certificate ({$certUid}) is ready for download.", 'certificate', $eventId, '/student/certificates');
        }

        $this->audit->log('certificates.generate', 'certificates', "Generated {$created} certificates for event #{$eventId}");
        return redirect()->to(base_url('certificates?event_id=' . $eventId))->with('success', "Generated {$created} digital certificates with QR verification IDs.");
    }

    public function revoke(int $certId)
    {
        $cert = $this->certificateModel->find($certId);
        if (! $cert) {
            return redirect()->back()->with('error', 'Certificate not found.');
        }

        $reason = trim((string) $this->request->getPost('reason')) ?: 'Revoked by authorized administrator';
        $now    = date('Y-m-d H:i:s');

        $this->certificateModel->revokeCertificate($certId, $this->currentUserId(), $reason, $now);

        $this->audit->log('certificate.revoke', 'certificates', "Revoked certificate {$cert['certificate_uid']}: {$reason}", 'certificates', $certId);
        return redirect()->back()->with('success', "Certificate {$cert['certificate_uid']} revoked.");
    }

    public function studentList(): string
    {
        $certs = $this->certificateModel->getForUser($this->currentUserId());

        return $this->appTemplate('student/certificates', [
            'pageTitle'    => 'My Certificates',
            'pageSubtitle' => 'Download verified PDF certificates with embedded QR codes',
            'certificates' => $certs,
        ]);
    }

    public function downloadPdf(int $certId)
    {
        $cert = $this->certificateModel->find($certId);
        if (! $cert) {
            return redirect()->back()->with('error', 'Certificate not found.');
        }

        if ((int) $cert['user_id'] !== $this->currentUserId() && ! has_any_permission(['certificates.download', 'certificates.view', 'certificates.issue', 'certificates.revoke'])) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        $template = null;
        if (! empty($cert['template_id'])) {
            $template = $this->certificateModel->findTemplate((int) $cert['template_id']);
        }
        if (! $template) {
            $template = $this->certificateModel->getDefaultTemplate() ?? [];
        }

        $qrSvc     = new QrAndPdfService();
        $verifyUrl = base_url('verify-certificate?uid=' . urlencode($cert['certificate_uid']));
        $qrDataUri = $qrSvc->generateQrDataUri($verifyUrl);

        $html = view('certificates/pdf_template', [
            'cert'      => $cert,
            'template'  => $template,
            'qrDataUri' => $qrDataUri,
            'verifyUrl' => $verifyUrl,
        ]);

        return $qrSvc->streamPdf($html, $cert['certificate_uid'] . '.pdf', 'A4', 'landscape', true);
    }

    public function previewTemplate(int $templateId): string
    {
        $template = $this->certificateModel->findTemplate($templateId);
        if (! $template) {
            return 'Template not found.';
        }

        $qrDataUri = (new QrAndPdfService())->generateQrDataUri(base_url('verify-certificate'));
        return view('certificates/pdf_template', [
            'cert' => [
                'certificate_uid'   => 'CERT-PREVIEW-2026',
                'holder_name'       => 'Sample Participant Name',
                'team_name'         => 'Sample Innovation Team',
                'college_name'      => 'OUTPLAY Institute of Technology',
                'event_name'        => 'OUTPLAY National Hackathon 2026',
                'achievement_title' => 'First Place Winner',
                'category'          => $template['category'],
                'status'            => 'valid',
                'issued_at'         => date('Y-m-d H:i:s'),
            ],
            'template'  => $template,
            'qrDataUri' => $qrDataUri,
            'verifyUrl' => base_url('verify-certificate'),
        ]);
    }
}

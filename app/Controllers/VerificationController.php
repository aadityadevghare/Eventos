<?php

namespace App\Controllers;

use App\Models\CertificateModel;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class VerificationController extends BaseController
{
    protected CertificateModel $certificateModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->certificateModel = new CertificateModel($this->db);
    }

    public function index(?string $uidParam = null): string
    {
        $uid        = trim((string) ($uidParam ?? $this->request->getGet('uid') ?? ''));
        $cert       = null;
        $revocation = null;
        $status     = null;

        if ($uid !== '') {
            try {
                $cert = $this->certificateModel->findByUidOrToken($uid);

                if (! $cert) {
                    $status = 'invalid';
                } elseif ($cert['status'] === 'revoked') {
                    $status     = 'revoked';
                    $revocation = $this->certificateModel->getLatestRevocation((int) $cert['id']);
                } else {
                    $status = 'valid';
                }

                $this->certificateModel->logVerification([
                    'certificate_id'      => $cert['id'] ?? null,
                    'queried_uid'         => substr($uid, 0, 80),
                    'verification_method' => $this->request->getGet('method') === 'qr' ? 'qr_scan' : 'id_lookup',
                    'result_status'       => $status,
                    'ip_address'          => $this->request->getIPAddress(),
                    'user_agent'          => substr((string) $this->request->getUserAgent()->getAgentString(), 0, 255),
                    'verified_at'         => date('Y-m-d H:i:s'),
                ]);
            } catch (\Throwable $e) {
                $status = 'invalid';
            }
        }

        return $this->publicTemplate('certificates/verify', [
            'pageTitle'  => 'Public Certificate Verification',
            'queriedUid' => $uid,
            'cert'       => $cert,
            'revocation' => $revocation,
            'status'     => $status,
        ]);
    }
}

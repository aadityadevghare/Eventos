<?php

namespace App\Controllers;

class VerificationController extends BaseController
{
    public function index(?string $uidParam = null): string
    {
        $uid = trim((string) ($uidParam ?? $this->request->getGet('uid') ?? ''));
        $cert       = null;
        $revocation = null;
        $status     = null;

        if ($uid !== '') {
            try {
                $cert = $this->db->table('certificates')
                    ->groupStart()
                        ->where('certificate_uid', $uid)
                        ->orWhere('verification_token', $uid)
                    ->groupEnd()
                    ->get()
                    ->getRowArray();

                if (! $cert) {
                    $status = 'invalid';
                } elseif ($cert['status'] === 'revoked') {
                    $status     = 'revoked';
                    $revocation = $this->db->table('certificate_revocations')->where('certificate_id', $cert['id'])->orderBy('id', 'DESC')->get()->getRowArray();
                } else {
                    $status = 'valid';
                }

                $this->db->table('certificate_verification_logs')->insert([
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

        return view('layouts/public', [
            'pageTitle'   => 'Public Certificate Verification',
            'pageContent' => view('certificates/verify', [
                'queriedUid' => $uid,
                'cert'       => $cert,
                'revocation' => $revocation,
                'status'     => $status,
            ]),
        ]);
    }
}

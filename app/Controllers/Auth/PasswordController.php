<?php

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Services\GmailOtpService;

/**
 * PasswordController
 * Handles Forgot Password via 6-digit Gmail OTP and OTP-verified password reset.
 */
class PasswordController extends BaseController
{
    // =========================================================================
    // SECTION 1: FORGOT PASSWORD PAGE
    // =========================================================================
    public function forgot(): string
    {
        return view('layouts/public', [
            'pageTitle'   => 'Forgot Password — Gmail OTP',
            'pageContent' => view('auth/forgot_password'),
        ]);
    }

    // =========================================================================
    // SECTION 2: GENERATE & SEND 6-DIGIT OTP TO GMAIL
    // =========================================================================
    public function sendReset()
    {
        $rules = ['email' => 'required|valid_email'];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', 'Please enter your registered Gmail / email address.');
        }

        $email = strtolower(trim((string) $this->request->getPost('email')));
        $user  = $this->db->table('users')
            ->where('email', $email)
            ->where('deleted_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        if (! $user) {
            return redirect()->back()->with('error', 'No account found with that email address.');
        }

        $otpSvc    = new GmailOtpService();
        $otp       = $otpSvc->generateOtp();
        $otpHash   = $otpSvc->hashOtp($otp, $email);
        $expiresAt = date('Y-m-d H:i:s', strtotime('+10 minutes'));

        $this->db->table('users')->where('id', $user['id'])->update([
            'password_reset_token'      => $otpHash,
            'password_reset_expires_at' => $expiresAt,
            'updated_at'                => date('Y-m-d H:i:s'),
        ]);

        $mailRes = $otpSvc->sendOtp($email, $user['name'], $otp, 'Password Reset');
        $this->audit->log('password.otp_sent', 'auth', 'Password reset Gmail OTP generated for ' . $email, 'users', (int) $user['id']);

        $this->session->set('reset_otp_email', $email);
        if (! empty($mailRes['dev_otp'])) {
            $this->session->setFlashdata('dev_otp_code', $mailRes['dev_otp']);
            $this->session->setFlashdata('dev_otp_notice', 'Developer Mode: Email verification skipped. Use OTP: ' . $mailRes['dev_otp']);
        }

        return redirect()->to(base_url('reset-password'))->with('success', $mailRes['sent']
            ? $mailRes['message']
            : '6-digit reset OTP generated. Enter it below to reset your password.');
    }

    // =========================================================================
    // SECTION 3: OTP PASSWORD RESET FORM & UPDATE
    // =========================================================================
    public function resetForm(?string $token = null)
    {
        $email = (string) ($this->session->get('reset_otp_email') ?: $this->request->getGet('email') ?: '');

        return view('layouts/public', [
            'pageTitle'   => 'Reset Password with Gmail OTP',
            'pageContent' => view('auth/reset_password', ['email' => $email]),
        ]);
    }

    public function updatePassword()
    {
        $rules = [
            'email'            => 'required|valid_email',
            'otp'              => 'required|min_length[6]|max_length[6]',
            'password'         => 'required|min_length[8]|max_length[100]',
            'password_confirm' => 'required|matches[password]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $email  = strtolower(trim((string) $this->request->getPost('email')));
        $otp    = trim((string) $this->request->getPost('otp'));
        $otpSvc = new GmailOtpService();
        $hash   = $otpSvc->hashOtp($otp, $email);

        $user = $this->db->table('users')
            ->where('email', $email)
            ->where('password_reset_token', $hash)
            ->where('password_reset_expires_at >=', date('Y-m-d H:i:s'))
            ->where('deleted_at IS NULL', null, false)
            ->get()
            ->getRowArray();

        if (! $user) {
            return redirect()->back()->withInput()->with('error', 'Invalid or expired 6-digit Gmail OTP.');
        }

        $this->db->table('users')->where('id', $user['id'])->update([
            'password_hash'             => password_hash((string) $this->request->getPost('password'), PASSWORD_BCRYPT),
            'password_reset_token'      => null,
            'password_reset_expires_at' => null,
            'is_active'                 => 1,
            'email_verified_at'         => $user['email_verified_at'] ?: date('Y-m-d H:i:s'),
            'updated_at'                => date('Y-m-d H:i:s'),
        ]);

        $this->session->remove('reset_otp_email');
        $this->audit->log('password.reset_completed', 'auth', 'Password reset completed via Gmail OTP for ' . $email, 'users', (int) $user['id']);

        return redirect()->to(base_url('login'))->with('success', 'Your password has been reset. You can now sign in.');
    }
}

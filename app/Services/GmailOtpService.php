<?php

namespace App\Services;

use Config\Database;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * GmailOtpService
 * Handles 6-digit OTP generation, Gmail SMTP delivery via PHPMailer
 * (reading credentials from system_settings DB or .env),
 * and Google Identity OAuth token verification.
 */
class GmailOtpService
{
    // =========================================================================
    // SECTION 1: OTP GENERATION & HASHING
    // =========================================================================
    public function generateOtp(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    public function hashOtp(string $otp, string $email): string
    {
        return hash('sha256', strtolower(trim($email)) . '|' . trim($otp));
    }

    // =========================================================================
    // SECTION 2: LOAD GMAIL SMTP CONFIG (DB SETTINGS OR .ENV FALLBACK)
    // =========================================================================
    protected function loadSmtpConfig(): array
    {
        $cfg = [
            'host'       => trim((string) env('email.SMTPHost', 'smtp.gmail.com')) ?: 'smtp.gmail.com',
            'port'       => (int) (env('email.SMTPPort', 587) ?: 587),
            'crypto'     => trim((string) env('email.SMTPCrypto', 'tls')) ?: 'tls',
            'user'       => trim((string) env('email.SMTPUser', '')),
            'pass'       => trim((string) env('email.SMTPPass', '')),
            'from_email' => trim((string) env('email.fromEmail', '')),
            'from_name'  => trim((string) env('email.fromName', 'Drishya EventOS')) ?: 'Drishya EventOS',
        ];

        try {
            $db   = Database::connect();
            $rows = $db->table('system_settings')
                ->whereIn('setting_key', ['smtp_host', 'smtp_port', 'smtp_user', 'smtp_pass'])
                ->get()
                ->getResultArray();
            $map = array_column($rows, 'setting_value', 'setting_key');
            if (! empty($map['smtp_user']) && ! empty($map['smtp_pass'])) {
                $cfg['host'] = trim((string) ($map['smtp_host'] ?: 'smtp.gmail.com'));
                $cfg['port'] = (int) ($map['smtp_port'] ?: 587);
                $cfg['user'] = trim((string) $map['smtp_user']);
                $cfg['pass'] = trim((string) $map['smtp_pass']);
            }
        } catch (\Throwable $e) {
        }

        if ($cfg['from_email'] === '') {
            $cfg['from_email'] = $cfg['user'] ?: 'noreply@drishyaevents.local';
        }

        return $cfg;
    }

    // =========================================================================
    // SECTION 3: DISPATCH 6-DIGIT OTP TO GMAIL INBOX (PHPMailer)
    // =========================================================================
    public function sendOtp(string $toEmail, string $recipientName, string $otp, string $purpose = 'Account Verification'): array
    {
        $smtp = $this->loadSmtpConfig();

        if ($smtp['user'] === '' || $smtp['pass'] === '') {
            log_message('notice', "[GmailOtpService] Gmail SMTP not configured. OTP for {$toEmail} ({$purpose}): {$otp}");
            return [
                'sent'    => false,
                'dev_otp' => ENVIRONMENT === 'development' ? $otp : null,
                'message' => 'Gmail SMTP credentials are not configured yet (set in Super Admin -> Platform Settings or .env).',
            ];
        }

        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = $smtp['host'];
            $mail->SMTPAuth   = true;
            $mail->Username   = $smtp['user'];
            $mail->Password   = $smtp['pass'];
            $mail->SMTPSecure = $smtp['crypto'];
            $mail->Port       = $smtp['port'];
            $mail->setFrom($smtp['from_email'], $smtp['from_name']);
            $mail->addAddress($toEmail, $recipientName);
            $mail->isHTML(true);
            $mail->Subject = "Drishya EventOS — Your {$purpose} OTP: {$otp}";
            $mail->Body    = "
                <div style='font-family:Arial,sans-serif;max-width:520px;margin:auto;padding:24px;border:1px solid #e2e8f0;border-radius:12px;'>
                    <h2 style='color:#0f172a;margin-top:0;'>Drishya EventOS</h2>
                    <p>Hello <strong>" . esc($recipientName) . "</strong>,</p>
                    <p>Your 6-digit OTP for <strong>" . esc($purpose) . "</strong> is:</p>
                    <div style='font-size:32px;font-weight:bold;letter-spacing:8px;color:#2563eb;background:#f1f5f9;padding:14px 20px;border-radius:8px;text-align:center;margin:18px 0;'>{$otp}</div>
                    <p style='color:#64748b;font-size:13px;'>This OTP expires in 10 minutes. Never share it with anyone.</p>
                </div>";
            $mail->AltBody = "Drishya EventOS {$purpose} OTP: {$otp} (valid for 10 minutes).";
            $mail->send();

            return ['sent' => true, 'dev_otp' => null, 'message' => 'A 6-digit OTP has been sent to your Gmail inbox (' . $toEmail . ').'];
        } catch (\Throwable $e) {
            log_message('error', 'Gmail SMTP sendOtp error: ' . $e->getMessage());
            return [
                'sent'    => false,
                'dev_otp' => ENVIRONMENT === 'development' ? $otp : null,
                'message' => 'Gmail SMTP error: ' . $e->getMessage(),
            ];
        }
    }

    // =========================================================================
    // SECTION 4: GOOGLE IDENTITY OAUTH VERIFICATION
    // =========================================================================
    public function verifyGoogleIdToken(string $idToken): array
    {
        $clientId = trim((string) env('app.googleClientId', ''));
        if ($clientId === '') {
            return ['ok' => false, 'error' => 'Google Sign-In Client ID (app.googleClientId) is not configured in .env.'];
        }

        $url = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken);
        $raw = @file_get_contents($url);
        if ($raw === false) {
            return ['ok' => false, 'error' => 'Unable to reach Google OAuth verification servers.'];
        }

        $payload = json_decode($raw, true);
        if (! is_array($payload) || empty($payload['email']) || ($payload['aud'] ?? '') !== $clientId) {
            return ['ok' => false, 'error' => 'Invalid or mismatched Google ID token.'];
        }

        if (($payload['email_verified'] ?? '') !== 'true' && ($payload['email_verified'] ?? false) !== true) {
            return ['ok' => false, 'error' => 'Your Google account email is not verified.'];
        }

        return [
            'ok'        => true,
            'google_id' => (string) $payload['sub'],
            'email'     => strtolower((string) $payload['email']),
            'name'      => (string) ($payload['name'] ?? explode('@', $payload['email'])[0]),
        ];
    }
}

<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use PHPMailer\PHPMailer\PHPMailer;

class NotificationService
{
    /** @var callable|null */
    public static $testEmailTransport = null;

    protected BaseConnection $db;
    protected SmsNotificationService $smsService;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db         = $db ?? Database::connect();
        $this->smsService = new SmsNotificationService($this->db);
    }

    public function send(
        int $userId,
        string $title,
        string $message,
        string $type = 'info',
        ?int $eventId = null,
        ?string $actionUrl = null,
        ?bool $attemptEmail = null,
        ?bool $attemptPhone = null
    ): void {
        try {
            $now = date('Y-m-d H:i:s');
            $this->db->table('notifications')->insert([
                'user_id'    => $userId,
                'event_id'   => $eventId,
                'type'       => $type,
                'title'      => substr($title, 0, 200),
                'message'    => $message,
                'action_url' => $actionUrl,
                'is_read'    => 0,
                'created_at' => $now,
            ]);
            $notifId = (int) $this->db->insertID();

            $emailCfg = $this->getEmailConfig();
            $doEmail  = $attemptEmail ?? $emailCfg['enabled'];
            if ($doEmail) {
                $this->tryDispatchEmail($userId, $title, $message, $notifId);
            }

            $phoneCfg = $this->smsService->getConfig();
            $doPhone  = $attemptPhone ?? $phoneCfg['enabled'];
            if ($doPhone) {
                $this->tryDispatchPhone($userId, $title . ': ' . $message, $title, $notifId);
            }
        } catch (\Throwable $e) {
            log_message('error', 'NotificationService::send error: ' . $e->getMessage());
        }
    }

    public function sendBulk(
        array $userIds,
        string $title,
        string $message,
        string $type = 'info',
        ?int $eventId = null,
        ?string $actionUrl = null,
        ?bool $attemptEmail = null,
        ?bool $attemptPhone = null
    ): array {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if ($userIds === []) {
            return ['in_app' => 0, 'email_sent' => 0, 'email_failed' => 0, 'phone_sent' => 0, 'phone_failed' => 0];
        }

        $now   = date('Y-m-d H:i:s');
        $batch = [];
        foreach ($userIds as $uid) {
            $batch[] = [
                'user_id'    => $uid,
                'event_id'   => $eventId,
                'type'       => $type,
                'title'      => substr($title, 0, 200),
                'message'    => $message,
                'action_url' => $actionUrl,
                'is_read'    => 0,
                'created_at' => $now,
            ];
        }
        $this->db->table('notifications')->insertBatch($batch);

        $emailCfg = $this->getEmailConfig();
        $phoneCfg = $this->smsService->getConfig();
        $doEmail  = $attemptEmail ?? $emailCfg['enabled'];
        $doPhone  = $attemptPhone ?? $phoneCfg['enabled'];

        $stats = [
            'in_app'       => count($batch),
            'email_sent'   => 0,
            'email_failed' => 0,
            'phone_sent'   => 0,
            'phone_failed' => 0,
        ];

        foreach ($userIds as $uid) {
            if ($doEmail) {
                $ok = $this->tryDispatchEmail($uid, $title, $message, null);
                $stats[$ok ? 'email_sent' : 'email_failed']++;
            }
            if ($doPhone) {
                $ok = $this->tryDispatchPhone($uid, $title . ': ' . $message, $title, null);
                $stats[$ok ? 'phone_sent' : 'phone_failed']++;
            }
        }

        return $stats;
    }

    public function unreadCount(int $userId): int
    {
        return (int) $this->db->table('notifications')
            ->where('user_id', $userId)
            ->where('is_read', 0)
            ->countAllResults();
    }

    public function recent(int $userId, int $limit = 8): array
    {
        return $this->db->table('notifications')
            ->where('user_id', $userId)
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    public function getEmailStatus(): array
    {
        $cfg = $this->getEmailConfig();
        if (! $cfg['enabled']) {
            return ['configured' => false, 'reason' => 'Disabled in Platform Settings (smtp_enabled = 0)'];
        }
        $ready = $cfg['host'] !== '' && $cfg['user'] !== '' && $cfg['pass'] !== '';

        return [
            'configured' => $ready,
            'host'       => $cfg['host'],
            'reason'     => $ready ? ('Ready (' . $cfg['host'] . ')') : 'Missing SMTP host/user/password',
        ];
    }

    public function getPhoneStatus(): array
    {
        return $this->smsService->getStatus();
    }

    public function getEmailConfig(): array
    {
        $cfg = [
            'enabled'    => (bool) env('app.smtpEnabled', false),
            'host'       => trim((string) env('email.SMTPHost', 'smtp.gmail.com')) ?: 'smtp.gmail.com',
            'port'       => (int) (env('email.SMTPPort', 587) ?: 587),
            'crypto'     => trim((string) env('email.SMTPCrypto', 'tls')) ?: 'tls',
            'user'       => trim((string) env('email.SMTPUser', '')),
            'pass'       => trim((string) env('email.SMTPPass', '')),
            'from_email' => trim((string) env('email.fromEmail', '')),
            'from_name'  => trim((string) env('email.fromName', 'OUTPLAY')) ?: 'OUTPLAY',
        ];

        try {
            $rows = $this->db->table('system_settings')
                ->whereIn('setting_key', ['smtp_enabled', 'smtp_host', 'smtp_port', 'smtp_user', 'smtp_pass'])
                ->get()
                ->getResultArray();
            $map = array_column($rows, 'setting_value', 'setting_key');

            if (isset($map['smtp_enabled'])) {
                $cfg['enabled'] = $cfg['enabled'] || $map['smtp_enabled'] === '1';
            }
            if (! empty($map['smtp_host'])) {
                $cfg['host'] = trim((string) $map['smtp_host']);
            }
            if (! empty($map['smtp_port'])) {
                $cfg['port'] = (int) $map['smtp_port'];
            }
            if (! empty($map['smtp_user'])) {
                $cfg['user'] = trim((string) $map['smtp_user']);
            }
            if (! empty($map['smtp_pass'])) {
                $cfg['pass'] = trim((string) $map['smtp_pass']);
            }
        } catch (\Throwable $e) {
        }

        if ($cfg['from_email'] === '') {
            $cfg['from_email'] = $cfg['user'] ?: 'noreply@outplay.local';
        }

        return $cfg;
    }

    protected function tryDispatchEmail(int $userId, string $subject, string $body, ?int $notifId = null): bool
    {
        $user = $this->db->table('users')->select('email, name')->where('id', $userId)->get()->getRowArray();
        if (! $user || empty($user['email'])) {
            return false;
        }

        $cfg    = $this->getEmailConfig();
        $status = $this->getEmailStatus();
        if (! $status['configured']) {
            $this->logDelivery($notifId, $userId, 'email', (string) $user['email'], $subject, 'smtp', 'not_configured', $status['reason']);
            return false;
        }

        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = $cfg['host'];
            $mail->SMTPAuth   = true;
            $mail->Username   = $cfg['user'];
            $mail->Password   = $cfg['pass'];
            $mail->SMTPSecure = $cfg['crypto'];
            $mail->Port       = $cfg['port'];
            $mail->setFrom($cfg['from_email'], $cfg['from_name']);
            $mail->addAddress($user['email'], $user['name']);
            $mail->isHTML(true);
            $mail->Subject = 'OUTPLAY — ' . $subject;
            $mail->Body    = '<div style="font-family:Inter,Arial,sans-serif;max-width:560px;margin:auto;padding:20px;border:1px solid #e2e8f0;border-radius:10px;">'
                . '<div style="font-size:12px;color:#2563eb;font-weight:700;text-transform:uppercase;">OUTPLAY Alert</div>'
                . '<h3 style="margin:6px 0 12px;color:#0f172a;">' . esc($subject) . '</h3>'
                . '<p style="color:#334155;line-height:1.5;">Hello <strong>' . esc($user['name']) . '</strong>,</p>'
                . '<p style="color:#334155;line-height:1.5;">' . nl2br(esc($body)) . '</p>'
                . '<hr style="border:none;border-top:1px solid #e2e8f0;margin:16px 0;">'
                . '<p style="font-size:12px;color:#64748b;margin:0;">This is an automated real-time notification from OUTPLAY.</p>'
                . '</div>';
            $mail->AltBody = $subject . "\n\n" . $body;
            $mail->send();

            $this->logDelivery($notifId, $userId, 'email', (string) $user['email'], $subject, 'smtp', 'sent', null);
            return true;
        } catch (\Throwable $e) {
            log_message('warning', 'SMTP dispatch failed: ' . $e->getMessage());
            $this->logDelivery($notifId, $userId, 'email', (string) $user['email'], $subject, 'smtp', 'failed', $e->getMessage());
            return false;
        }
    }

    protected function tryDispatchPhone(int $userId, string $smsBody, string $subject, ?int $notifId = null): bool
    {
        $user = $this->db->table('users')->select('phone, name')->where('id', $userId)->get()->getRowArray();
        if (! $user || empty($user['phone'])) {
            return false;
        }

        $res = $this->smsService->send((string) $user['phone'], $smsBody);
        $this->logDelivery(
            $notifId,
            $userId,
            $res['channel'] ?? 'sms',
            $res['recipient'] ?: (string) $user['phone'],
            $subject,
            $res['provider'] ?? 'twilio',
            $res['status'] ?? 'failed',
            $res['error'] ?? null
        );

        return ! empty($res['ok']);
    }

    /**
     * Send a drafted plain-text/HTML email with an optional file attachment (e.g. generated Certificate PDF).
     *
     * @return array{ok: bool, status: string, error: ?string}
     */
    public function sendCustomEmail(
        string $toEmail,
        string $toName,
        string $subject,
        string $plainTextBody,
        ?string $attachmentPath = null,
        ?string $attachmentName = null,
        ?int $userId = null,
        ?int $notifId = null
    ): array {
        $toEmail = strtolower(trim($toEmail));
        if ($toEmail === '' || ! filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'status' => 'failed', 'error' => 'Invalid recipient email address.'];
        }

        if (self::$testEmailTransport !== null) {
            $res = (self::$testEmailTransport)([
                'to_email'        => $toEmail,
                'to_name'         => $toName,
                'subject'         => $subject,
                'body_text'       => $plainTextBody,
                'attachment_path' => $attachmentPath,
                'attachment_name' => $attachmentName,
            ]);
            $ok     = ! empty($res['ok']);
            $status = (string) ($res['status'] ?? ($ok ? 'sent' : 'failed'));
            $error  = $res['error'] ?? null;
            $this->logDelivery($notifId, $userId, 'email', $toEmail, $subject, 'smtp_test', $status, $error);
            return ['ok' => $ok, 'status' => $status, 'error' => $error];
        }

        $cfg    = $this->getEmailConfig();
        $status = $this->getEmailStatus();
        if (! $status['configured']) {
            $this->logDelivery($notifId, $userId, 'email', $toEmail, $subject, 'smtp', 'not_configured', $status['reason']);
            return ['ok' => false, 'status' => 'not_configured', 'error' => $status['reason']];
        }

        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = $cfg['host'];
            $mail->SMTPAuth   = true;
            $mail->Username   = $cfg['user'];
            $mail->Password   = $cfg['pass'];
            $mail->SMTPSecure = $cfg['crypto'];
            $mail->Port       = $cfg['port'];
            $mail->CharSet    = 'UTF-8';
            $mail->setFrom($cfg['from_email'], $cfg['from_name']);
            $mail->addAddress($toEmail, $toName !== '' ? $toName : $toEmail);

            if ($attachmentPath !== null && is_file($attachmentPath) && is_readable($attachmentPath)) {
                $mail->addAttachment($attachmentPath, $attachmentName ?: basename($attachmentPath));
            }

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = '<div style="font-family:Inter,Arial,sans-serif;max-width:600px;margin:auto;padding:24px;border:1px solid #e2e8f0;border-radius:12px;background:#ffffff;">'
                . '<div style="font-size:11px;color:#2563eb;font-weight:700;text-transform:uppercase;letter-spacing:0.8px;">OUTPLAY Official Certificate Dispatch</div>'
                . '<h3 style="margin:8px 0 14px;color:#0f172a;">' . esc($subject) . '</h3>'
                . '<div style="color:#334155;line-height:1.65;font-size:14px;">' . nl2br(esc($plainTextBody)) . '</div>'
                . '<hr style="border:none;border-top:1px solid #e2e8f0;margin:20px 0;">'
                . '<p style="font-size:12px;color:#64748b;margin:0;">Issued through OUTPLAY Event Management &amp; Evaluation Platform.</p>'
                . '</div>';
            $mail->AltBody = $plainTextBody;
            $mail->send();

            $this->logDelivery($notifId, $userId, 'email', $toEmail, $subject, 'smtp', 'sent', null);
            return ['ok' => true, 'status' => 'sent', 'error' => null];
        } catch (\Throwable $e) {
            log_message('warning', 'Certificate SMTP dispatch failed: ' . $e->getMessage());
            $this->logDelivery($notifId, $userId, 'email', $toEmail, $subject, 'smtp', 'failed', $e->getMessage());
            return ['ok' => false, 'status' => 'failed', 'error' => $e->getMessage()];
        }
    }

    protected function logDelivery(?int $notifId, ?int $userId, string $channel, string $recipient, string $subject, string $provider, string $status, ?string $error): void
    {
        try {
            if (! $this->db->tableExists('notification_delivery_logs')) {
                return;
            }
            $now = date('Y-m-d H:i:s');
            $this->db->table('notification_delivery_logs')->insert([
                'notification_id' => $notifId,
                'user_id'         => $userId,
                'channel'         => $channel,
                'recipient'       => substr($recipient, 0, 160),
                'subject'         => substr($subject, 0, 220),
                'provider'        => substr($provider, 0, 40),
                'status'          => $status,
                'error_message'   => $error,
                'sent_at'         => $status === 'sent' ? $now : null,
                'created_at'      => $now,
            ]);
        } catch (\Throwable $e) {
        }
    }
}

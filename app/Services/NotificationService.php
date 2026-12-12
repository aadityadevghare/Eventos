<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use PHPMailer\PHPMailer\PHPMailer;

class NotificationService
{
    protected BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function send(
        int $userId,
        string $title,
        string $message,
        string $type = 'info',
        ?int $eventId = null,
        ?string $actionUrl = null,
        bool $attemptEmail = false
    ): void {
        try {
            $this->db->table('notifications')->insert([
                'user_id'    => $userId,
                'event_id'   => $eventId,
                'type'       => $type,
                'title'      => substr($title, 0, 200),
                'message'    => $message,
                'action_url' => $actionUrl,
                'is_read'    => 0,
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            if ($attemptEmail) {
                $this->tryDispatchEmail($userId, $title, $message);
            }
        } catch (\Throwable $e) {
            log_message('error', 'NotificationService::send error: ' . $e->getMessage());
        }
    }

    public function sendBulk(array $userIds, string $title, string $message, string $type = 'info', ?int $eventId = null, ?string $actionUrl = null): void
    {
        $userIds = array_unique(array_filter(array_map('intval', $userIds)));
        $now     = date('Y-m-d H:i:s');
        $batch   = [];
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
        if ($batch !== []) {
            $this->db->table('notifications')->insertBatch($batch);
        }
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
            ->orderBy('created_at', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    protected function tryDispatchEmail(int $userId, string $subject, string $body): void
    {
        $smtpRow = $this->db->table('system_settings')->where('setting_key', 'smtp_enabled')->get()->getRowArray();
        $enabled = ($smtpRow && $smtpRow['setting_value'] === '1') || (bool) env('app.smtpEnabled', false);
        if (! $enabled || empty(env('email.SMTPHost'))) {
            return;
        }

        $user = $this->db->table('users')->select('email, name')->where('id', $userId)->get()->getRowArray();
        if (! $user || empty($user['email'])) {
            return;
        }

        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = (string) env('email.SMTPHost');
            $mail->SMTPAuth   = true;
            $mail->Username   = (string) env('email.SMTPUser');
            $mail->Password   = (string) env('email.SMTPPass');
            $mail->SMTPSecure = (string) env('email.SMTPCrypto', 'tls');
            $mail->Port       = (int) env('email.SMTPPort', 587);
            $mail->setFrom((string) env('email.fromEmail', 'noreply@drishyaevents.local'), (string) env('email.fromName', 'Drishya EventOS'));
            $mail->addAddress($user['email'], $user['name']);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = nl2br(esc($body));
            $mail->send();
        } catch (\Throwable $e) {
            log_message('warning', 'SMTP dispatch skipped/failed: ' . $e->getMessage());
        }
    }
}

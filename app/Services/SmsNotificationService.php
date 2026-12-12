<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Isolated Server-Side Phone Notification Gateway (SMS & WhatsApp).
 * Supports Twilio SMS, Twilio WhatsApp, Fast2SMS, or Custom HTTP Webhook.
 * Never fabricates delivery when provider credentials are absent.
 */
class SmsNotificationService
{
    protected BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function getConfig(): array
    {
        $cfg = [
            'enabled'     => (bool) env('app.smsEnabled', false),
            'provider'    => strtolower(trim((string) env('app.smsProvider', 'twilio')) ?: 'twilio'),
            'account_sid' => trim((string) env('twilio.accountSid', '')),
            'auth_token'  => trim((string) (env('twilio.authToken', '') ?: env('fast2sms.apiKey', ''))),
            'from_number' => trim((string) env('twilio.fromNumber', '')),
            'webhook_url' => trim((string) env('app.smsWebhookUrl', '')),
        ];

        try {
            $rows = $this->db->table('system_settings')
                ->whereIn('setting_key', [
                    'sms_enabled', 'sms_provider', 'sms_account_sid',
                    'sms_auth_token', 'sms_from_number', 'sms_webhook_url',
                ])
                ->get()
                ->getResultArray();
            $map = array_column($rows, 'setting_value', 'setting_key');

            if (isset($map['sms_enabled'])) {
                $cfg['enabled'] = $cfg['enabled'] || $map['sms_enabled'] === '1';
            }
            if (! empty($map['sms_provider'])) {
                $cfg['provider'] = strtolower(trim((string) $map['sms_provider']));
            }
            if (! empty($map['sms_account_sid'])) {
                $cfg['account_sid'] = trim((string) $map['sms_account_sid']);
            }
            if (! empty($map['sms_auth_token'])) {
                $cfg['auth_token'] = trim((string) $map['sms_auth_token']);
            }
            if (! empty($map['sms_from_number'])) {
                $cfg['from_number'] = trim((string) $map['sms_from_number']);
            }
            if (! empty($map['sms_webhook_url'])) {
                $cfg['webhook_url'] = trim((string) $map['sms_webhook_url']);
            }
        } catch (\Throwable $e) {
        }

        return $cfg;
    }

    public function getStatus(): array
    {
        $cfg = $this->getConfig();
        if (! $cfg['enabled']) {
            return ['configured' => false, 'provider' => $cfg['provider'], 'reason' => 'Disabled in Platform Settings'];
        }

        $ready = match ($cfg['provider']) {
            'twilio', 'twilio_whatsapp' => $cfg['account_sid'] !== '' && $cfg['auth_token'] !== '' && $cfg['from_number'] !== '',
            'fast2sms'                  => $cfg['auth_token'] !== '',
            'webhook'                   => $cfg['webhook_url'] !== '',
            default                     => false,
        };

        return [
            'configured' => $ready,
            'provider'   => $cfg['provider'],
            'reason'     => $ready ? 'Ready' : 'Missing SMS/WhatsApp gateway API credentials',
        ];
    }

    public function normalizePhone(string $rawPhone): string
    {
        $clean = preg_replace('/[^\d+]/', '', trim($rawPhone)) ?? '';
        if ($clean === '') {
            return '';
        }
        if (str_starts_with($clean, '00')) {
            $clean = '+' . substr($clean, 2);
        }
        if (! str_starts_with($clean, '+')) {
            if (strlen($clean) === 10) {
                $clean = '+91' . $clean;
            } else {
                $clean = '+' . $clean;
            }
        }

        return strlen($clean) >= 10 && strlen($clean) <= 16 ? $clean : '';
    }

    /**
     * Dispatch an SMS or WhatsApp message to a phone number.
     *
     * @return array{ok: bool, status: string, provider: string, channel: string, recipient: string, error?: string}
     */
    public function send(string $rawPhone, string $message): array
    {
        $cfg     = $this->getConfig();
        $phone   = $this->normalizePhone($rawPhone);
        $channel = $cfg['provider'] === 'twilio_whatsapp' ? 'whatsapp' : 'sms';

        if ($phone === '') {
            return [
                'ok'        => false,
                'status'    => 'failed',
                'provider'  => $cfg['provider'],
                'channel'   => $channel,
                'recipient' => trim($rawPhone),
                'error'     => 'Invalid or empty recipient phone number.',
            ];
        }

        $status = $this->getStatus();
        if (! $status['configured']) {
            return [
                'ok'        => false,
                'status'    => 'not_configured',
                'provider'  => $cfg['provider'],
                'channel'   => $channel,
                'recipient' => $phone,
                'error'     => $status['reason'],
            ];
        }

        $msgText = mb_strimwidth(trim($message), 0, 480, '...');

        return match ($cfg['provider']) {
            'twilio', 'twilio_whatsapp' => $this->sendTwilio($cfg, $phone, $msgText, $channel),
            'fast2sms'                  => $this->sendFast2Sms($cfg, $phone, $msgText),
            'webhook'                   => $this->sendWebhook($cfg, $phone, $msgText),
            default                     => ['ok' => false, 'status' => 'not_configured', 'provider' => $cfg['provider'], 'channel' => $channel, 'recipient' => $phone, 'error' => 'Unsupported SMS provider'],
        };
    }

    protected function sendTwilio(array $cfg, string $toPhone, string $body, string $channel): array
    {
        $url  = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($cfg['account_sid']) . '/Messages.json';
        $from = $channel === 'whatsapp' && ! str_starts_with($cfg['from_number'], 'whatsapp:')
            ? 'whatsapp:' . $cfg['from_number']
            : $cfg['from_number'];
        $to = $channel === 'whatsapp' ? 'whatsapp:' . $toPhone : $toPhone;

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query(['To' => $to, 'From' => $from, 'Body' => $body]),
            CURLOPT_USERPWD        => $cfg['account_sid'] . ':' . $cfg['auth_token'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($resp === false || $code >= 400 || $code === 0) {
            return [
                'ok'        => false,
                'status'    => 'failed',
                'provider'  => $cfg['provider'],
                'channel'   => $channel,
                'recipient' => $toPhone,
                'error'     => $err ?: ('Twilio HTTP ' . $code . ': ' . substr((string) $resp, 0, 200)),
            ];
        }

        return ['ok' => true, 'status' => 'sent', 'provider' => $cfg['provider'], 'channel' => $channel, 'recipient' => $toPhone];
    }

    protected function sendFast2Sms(array $cfg, string $toPhone, string $body): array
    {
        $digits = preg_replace('/^\+?91/', '', $toPhone);
        $ch     = curl_init('https://www.fast2sms.com/dev/bulkV2');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode([
                'route'   => 'q',
                'message' => $body,
                'numbers' => $digits,
            ]),
            CURLOPT_HTTPHEADER     => [
                'authorization: ' . $cfg['auth_token'],
                'Content-Type: application/json',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($resp === false || $code >= 400 || $code === 0) {
            return [
                'ok'        => false,
                'status'    => 'failed',
                'provider'  => 'fast2sms',
                'channel'   => 'sms',
                'recipient' => $toPhone,
                'error'     => $err ?: ('Fast2SMS HTTP ' . $code . ': ' . substr((string) $resp, 0, 200)),
            ];
        }

        return ['ok' => true, 'status' => 'sent', 'provider' => 'fast2sms', 'channel' => 'sms', 'recipient' => $toPhone];
    }

    protected function sendWebhook(array $cfg, string $toPhone, string $body): array
    {
        $headers = ['Content-Type: application/json'];
        if ($cfg['auth_token'] !== '') {
            $headers[] = 'Authorization: Bearer ' . $cfg['auth_token'];
        }

        $ch = curl_init($cfg['webhook_url']);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode(['to' => $toPhone, 'from' => $cfg['from_number'], 'message' => $body]),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($resp === false || $code >= 400 || $code === 0) {
            return [
                'ok'        => false,
                'status'    => 'failed',
                'provider'  => 'webhook',
                'channel'   => 'sms',
                'recipient' => $toPhone,
                'error'     => $err ?: ('Webhook HTTP ' . $code),
            ];
        }

        return ['ok' => true, 'status' => 'sent', 'provider' => 'webhook', 'channel' => 'sms', 'recipient' => $toPhone];
    }
}

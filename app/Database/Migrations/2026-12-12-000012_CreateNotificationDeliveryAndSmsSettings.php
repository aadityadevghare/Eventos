<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateNotificationDeliveryAndSmsSettings extends Migration
{
    private array $tableAttrs = [
        'ENGINE'          => 'InnoDB',
        'DEFAULT CHARSET' => 'utf8mb4',
        'COLLATE'         => 'utf8mb4_unicode_ci',
    ];

    public function up()
    {
        if (! $this->db->tableExists('notification_delivery_logs')) {
            $this->forge->addField([
                'id'              => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'notification_id' => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'user_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'channel'         => ['type' => 'VARCHAR', 'constraint' => 20],
                'recipient'       => ['type' => 'VARCHAR', 'constraint' => 160],
                'subject'         => ['type' => 'VARCHAR', 'constraint' => 220, 'null' => true],
                'provider'        => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
                'status'          => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'pending'],
                'error_message'   => ['type' => 'TEXT', 'null' => true],
                'sent_at'         => ['type' => 'DATETIME', 'null' => true],
                'created_at'      => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['user_id', 'channel', 'status']);
            $this->forge->addKey('created_at');
            $this->forge->createTable('notification_delivery_logs', true, $this->tableAttrs);
        }

        if ($this->db->tableExists('system_settings')) {
            $now      = date('Y-m-d H:i:s');
            $defaults = [
                ['sms_enabled', '0', 'bool', 'Enable real-time SMS / WhatsApp phone notifications'],
                ['sms_provider', 'twilio', 'string', 'Phone messaging provider: twilio | twilio_whatsapp | fast2sms | webhook'],
                ['sms_account_sid', '', 'string', 'Twilio Account SID (if using Twilio SMS/WhatsApp)'],
                ['sms_auth_token', '', 'string', 'Twilio Auth Token / Fast2SMS API Key / Webhook Bearer Secret'],
                ['sms_from_number', '', 'string', 'Twilio From Phone/WhatsApp Number (e.g. +14155238886) or Fast2SMS Route'],
                ['sms_webhook_url', '', 'string', 'Optional HTTP POST webhook URL for custom SMS/WhatsApp gateway'],
            ];

            foreach ($defaults as [$key, $val, $type, $desc]) {
                $exists = $this->db->table('system_settings')->where('setting_key', $key)->countAllResults() > 0;
                if (! $exists) {
                    $this->db->table('system_settings')->insert([
                        'setting_key'   => $key,
                        'setting_value' => $val,
                        'setting_type'  => $type,
                        'description'   => $desc,
                        'updated_at'    => $now,
                    ]);
                }
            }
        }
    }

    public function down()
    {
        if ($this->db->tableExists('notification_delivery_logs')) {
            $this->forge->dropTable('notification_delivery_logs', true);
        }
    }
}

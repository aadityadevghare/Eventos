<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// =============================================================================
// MIGRATION 000020: CERTIFICATE ROSTER, MAIL DRAFTS & APPROVAL/DISPATCH TRACKING
// =============================================================================
class UpgradeCertificateStudioAndRoster extends Migration
{
    private array $tableAttrs = [
        'ENGINE'          => 'InnoDB',
        'DEFAULT CHARSET' => 'utf8mb4',
        'COLLATE'         => 'utf8mb4_unicode_ci',
    ];

    public function up()
    {
        // 1. certificate_participants (uploaded/synced participant data per event)
        if (! $this->db->tableExists('certificate_participants')) {
            $this->forge->addField([
                'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'event_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'user_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'registration_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'full_name'         => ['type' => 'VARCHAR', 'constraint' => 150],
                'email'             => ['type' => 'VARCHAR', 'constraint' => 160],
                'college_name'      => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
                'team_name'         => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
                'category'          => ['type' => 'ENUM', 'constraint' => ['participation', 'first_place', 'second_place', 'third_place', 'special'], 'default' => 'participation'],
                'achievement_title' => ['type' => 'VARCHAR', 'constraint' => 180, 'default' => 'Active Event Participation'],
                'source'            => ['type' => 'ENUM', 'constraint' => ['registration', 'csv_upload', 'manual'], 'default' => 'registration'],
                'created_by'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_at'        => ['type' => 'DATETIME', 'null' => true],
                'updated_at'        => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['event_id', 'email'], 'uq_cert_roster_event_email');
            $this->forge->addKey('user_id');
            $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
            $this->forge->addForeignKey('user_id', 'users', 'id', 'SET NULL', 'CASCADE');
            $this->forge->createTable('certificate_participants', true, $this->tableAttrs);
        }

        // 2. certificate_mail_drafts (event-level drafted mail subject & text body)
        if (! $this->db->tableExists('certificate_mail_drafts')) {
            $this->forge->addField([
                'id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'event_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'subject'        => ['type' => 'VARCHAR', 'constraint' => 255],
                'body_text'      => ['type' => 'TEXT'],
                'attach_pdf'     => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'deliver_portal' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'updated_by'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_at'     => ['type' => 'DATETIME', 'null' => true],
                'updated_at'     => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('event_id', 'uq_cert_mail_draft_event');
            $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('certificate_mail_drafts', true, $this->tableAttrs);
        }

        // 3. Extend certificates table for approval + personal mail & portal dispatch tracking
        if ($this->db->tableExists('certificates')) {
            $fields = [];
            if (! $this->db->fieldExists('recipient_email', 'certificates')) {
                $fields['recipient_email'] = ['type' => 'VARCHAR', 'constraint' => 160, 'null' => true, 'after' => 'holder_name'];
            }
            if (! $this->db->fieldExists('approval_status', 'certificates')) {
                $fields['approval_status'] = ['type' => 'ENUM', 'constraint' => ['pending_approval', 'approved'], 'default' => 'approved', 'after' => 'status'];
            }
            if (! $this->db->fieldExists('approved_by', 'certificates')) {
                $fields['approved_by'] = ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'after' => 'approval_status'];
            }
            if (! $this->db->fieldExists('approved_at', 'certificates')) {
                $fields['approved_at'] = ['type' => 'DATETIME', 'null' => true, 'after' => 'approved_by'];
            }
            if (! $this->db->fieldExists('dispatched_to_portal', 'certificates')) {
                $fields['dispatched_to_portal'] = ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1, 'after' => 'approved_at'];
            }
            if (! $this->db->fieldExists('dispatched_at', 'certificates')) {
                $fields['dispatched_at'] = ['type' => 'DATETIME', 'null' => true, 'after' => 'dispatched_to_portal'];
            }
            if (! $this->db->fieldExists('email_status', 'certificates')) {
                $fields['email_status'] = ['type' => 'ENUM', 'constraint' => ['pending', 'sent', 'failed', 'not_configured'], 'default' => 'pending', 'after' => 'dispatched_at'];
            }
            if (! $this->db->fieldExists('email_sent_at', 'certificates')) {
                $fields['email_sent_at'] = ['type' => 'DATETIME', 'null' => true, 'after' => 'email_status'];
            }
            if (! $this->db->fieldExists('email_error', 'certificates')) {
                $fields['email_error'] = ['type' => 'TEXT', 'null' => true, 'after' => 'email_sent_at'];
            }
            if ($fields !== []) {
                $this->forge->addColumn('certificates', $fields);
            }

            // Allow non-registered CSV participants when user_id is NULL (make user_id nullable safely)
            try {
                $this->db->query('ALTER TABLE `certificates` MODIFY `user_id` INT(11) UNSIGNED NULL');
            } catch (\Throwable $e) {
            }
        }
    }

    public function down()
    {
        if ($this->db->tableExists('certificates')) {
            foreach ([
                'recipient_email',
                'approval_status',
                'approved_by',
                'approved_at',
                'dispatched_to_portal',
                'dispatched_at',
                'email_status',
                'email_sent_at',
                'email_error',
            ] as $col) {
                if ($this->db->fieldExists($col, 'certificates')) {
                    $this->forge->dropColumn('certificates', $col);
                }
            }
        }
        $this->forge->dropTable('certificate_mail_drafts', true);
        $this->forge->dropTable('certificate_participants', true);
    }
}

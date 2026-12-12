<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateCertificatesPassesExpensesTables extends Migration
{
    private array $tableAttrs = [
        'ENGINE'          => 'InnoDB',
        'DEFAULT CHARSET' => 'utf8mb4',
        'COLLATE'         => 'utf8mb4_unicode_ci',
    ];

    public function up()
    {
        // 1. certificate_templates
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'title'           => ['type' => 'VARCHAR', 'constraint' => 160],
            'category'        => ['type' => 'ENUM', 'constraint' => ['participation', 'first_place', 'second_place', 'third_place', 'special'], 'default' => 'participation'],
            'background_path' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'logo_path'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'signature_path'  => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'signatory_name'  => ['type' => 'VARCHAR', 'constraint' => 120, 'default' => 'Dr. Coordinator'],
            'signatory_title' => ['type' => 'VARCHAR', 'constraint' => 120, 'default' => 'Event Convener'],
            'header_text'     => ['type' => 'VARCHAR', 'constraint' => 200, 'default' => 'CERTIFICATE OF ACHIEVEMENT'],
            'body_template'   => ['type' => 'TEXT'],
            'primary_color'   => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => '#1e293b'],
            'accent_color'    => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => '#2563eb'],
            'is_default'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_by'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('certificate_templates', true, $this->tableAttrs);

        // 2. certificates
        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'certificate_uid'    => ['type' => 'VARCHAR', 'constraint' => 60],
            'verification_token' => ['type' => 'VARCHAR', 'constraint' => 64],
            'event_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'template_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'user_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'team_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'category'           => ['type' => 'ENUM', 'constraint' => ['participation', 'first_place', 'second_place', 'third_place', 'special'], 'default' => 'participation'],
            'holder_name'        => ['type' => 'VARCHAR', 'constraint' => 150],
            'team_name'          => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'college_name'       => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
            'event_name'         => ['type' => 'VARCHAR', 'constraint' => 200],
            'achievement_title'  => ['type' => 'VARCHAR', 'constraint' => 160],
            'qr_code_path'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'pdf_path'           => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'status'             => ['type' => 'ENUM', 'constraint' => ['valid', 'revoked'], 'default' => 'valid'],
            'issued_by'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'issued_at'          => ['type' => 'DATETIME', 'null' => true],
            'created_at'         => ['type' => 'DATETIME', 'null' => true],
            'updated_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('certificate_uid');
        $this->forge->addUniqueKey('verification_token');
        $this->forge->addKey(['event_id', 'user_id', 'category']);
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('template_id', 'certificate_templates', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('team_id', 'teams', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('certificates', true, $this->tableAttrs);

        // 3. certificate_revocations
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'certificate_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'revoked_by'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'reason'         => ['type' => 'TEXT'],
            'revoked_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('certificate_id', 'certificates', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('revoked_by', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('certificate_revocations', true, $this->tableAttrs);

        // 4. certificate_verification_logs
        $this->forge->addField([
            'id'                  => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'certificate_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'queried_uid'         => ['type' => 'VARCHAR', 'constraint' => 80],
            'verification_method' => ['type' => 'ENUM', 'constraint' => ['id_lookup', 'qr_scan'], 'default' => 'id_lookup'],
            'result_status'       => ['type' => 'ENUM', 'constraint' => ['valid', 'revoked', 'invalid'], 'default' => 'valid'],
            'ip_address'          => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'user_agent'          => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'verified_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('certificate_id', 'certificates', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('certificate_verification_logs', true, $this->tableAttrs);

        // 5. event_passes
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'pass_uid'        => ['type' => 'VARCHAR', 'constraint' => 60],
            'qr_token'        => ['type' => 'VARCHAR', 'constraint' => 64],
            'event_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'registration_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'user_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'team_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'holder_name'     => ['type' => 'VARCHAR', 'constraint' => 150],
            'college_name'    => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
            'team_name'       => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'venue'           => ['type' => 'VARCHAR', 'constraint' => 200],
            'event_date_label'=> ['type' => 'VARCHAR', 'constraint' => 100],
            'qr_code_path'    => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'pdf_path'        => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'status'          => ['type' => 'ENUM', 'constraint' => ['active', 'checked_in', 'cancelled'], 'default' => 'active'],
            'generated_at'    => ['type' => 'DATETIME', 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('pass_uid');
        $this->forge->addUniqueKey('qr_token');
        $this->forge->addUniqueKey(['event_id', 'registration_id']);
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('registration_id', 'registrations', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('team_id', 'teams', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('event_passes', true, $this->tableAttrs);

        // 6. verification_staff_permissions
        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'user_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'staff_role'         => ['type' => 'ENUM', 'constraint' => ['core_committee', 'verification_staff', 'teacher'], 'default' => 'verification_staff'],
            'can_scan'           => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'can_manual_checkin' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'granted_by'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'is_active'          => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['event_id', 'user_id']);
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('verification_staff_permissions', true, $this->tableAttrs);

        // 7. event_checkins
        $this->forge->addField([
            'id'                  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'pass_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'event_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'user_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'verified_by'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'verification_method' => ['type' => 'ENUM', 'constraint' => ['qr_scan', 'manual'], 'default' => 'qr_scan'],
            'checkin_status'      => ['type' => 'ENUM', 'constraint' => ['checked_in'], 'default' => 'checked_in'],
            'checked_in_at'       => ['type' => 'DATETIME', 'null' => true],
            'notes'               => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('pass_id');
        $this->forge->addKey(['event_id', 'checked_in_at']);
        $this->forge->addForeignKey('pass_id', 'event_passes', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('verified_by', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('event_checkins', true, $this->tableAttrs);

        // 8. pass_verification_logs
        $this->forge->addField([
            'id'                  => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'pass_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'queried_pass_uid'    => ['type' => 'VARCHAR', 'constraint' => 80],
            'event_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'verified_by'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'verification_method' => ['type' => 'ENUM', 'constraint' => ['qr_scan', 'manual'], 'default' => 'qr_scan'],
            'result_status'       => ['type' => 'ENUM', 'constraint' => ['valid', 'invalid', 'already_checked_in', 'wrong_event', 'cancelled_registration'], 'default' => 'valid'],
            'ip_address'          => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'verified_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('pass_id', 'event_passes', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('pass_verification_logs', true, $this->tableAttrs);

        // 9. expense_categories
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'name'        => ['type' => 'VARCHAR', 'constraint' => 100],
            'slug'        => ['type' => 'VARCHAR', 'constraint' => 120],
            'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'is_active'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_by'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('slug');
        $this->forge->createTable('expense_categories', true, $this->tableAttrs);

        // 10. event_expenses
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'category_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'title'        => ['type' => 'VARCHAR', 'constraint' => 180],
            'description'  => ['type' => 'TEXT', 'null' => true],
            'amount'       => ['type' => 'DECIMAL', 'constraint' => '12,2'],
            'expense_date' => ['type' => 'DATE'],
            'vendor_name'  => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'payment_mode' => ['type' => 'ENUM', 'constraint' => ['cash', 'upi', 'bank_transfer', 'card'], 'default' => 'upi'],
            'created_by'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'updated_by'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['event_id', 'category_id']);
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('category_id', 'expense_categories', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('event_expenses', true, $this->tableAttrs);

        // 11. expense_attachments
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'expense_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'file_path'         => ['type' => 'VARCHAR', 'constraint' => 255],
            'original_filename' => ['type' => 'VARCHAR', 'constraint' => 255],
            'mime_type'         => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'file_size'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'uploaded_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('expense_id', 'event_expenses', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('uploaded_by', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('expense_attachments', true, $this->tableAttrs);

        // 12. file_upload_records
        $this->forge->addField([
            'id'            => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'user_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'module'        => ['type' => 'VARCHAR', 'constraint' => 60],
            'disk_path'     => ['type' => 'VARCHAR', 'constraint' => 255],
            'original_name' => ['type' => 'VARCHAR', 'constraint' => 255],
            'mime_type'     => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'file_size'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'sha256_hash'   => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'is_public'     => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('file_upload_records', true, $this->tableAttrs);
    }

    public function down()
    {
        $this->forge->dropTable('file_upload_records', true);
        $this->forge->dropTable('expense_attachments', true);
        $this->forge->dropTable('event_expenses', true);
        $this->forge->dropTable('expense_categories', true);
        $this->forge->dropTable('pass_verification_logs', true);
        $this->forge->dropTable('event_checkins', true);
        $this->forge->dropTable('verification_staff_permissions', true);
        $this->forge->dropTable('event_passes', true);
        $this->forge->dropTable('certificate_verification_logs', true);
        $this->forge->dropTable('certificate_revocations', true);
        $this->forge->dropTable('certificates', true);
        $this->forge->dropTable('certificate_templates', true);
    }
}

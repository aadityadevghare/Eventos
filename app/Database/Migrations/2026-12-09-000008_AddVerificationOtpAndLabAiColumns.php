<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migration: Adds Google/Gmail OTP verification fields on users
 * and AI Lab Image analysis fields on laboratories.
 */
class AddVerificationOtpAndLabAiColumns extends Migration
{
    // =========================================================================
    // UP MIGRATION: ADD OTP, GOOGLE ID & LAB AI ANALYSIS COLUMNS
    // =========================================================================
    public function up()
    {
        if (! $this->db->fieldExists('google_id', 'users')) {
            $this->forge->addColumn('users', [
                'google_id' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 120,
                    'null'       => true,
                    'after'      => 'username',
                ],
                'email_otp_hash' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 128,
                    'null'       => true,
                    'after'      => 'email_verified_at',
                ],
                'email_otp_expires_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                    'after' => 'email_otp_hash',
                ],
                'email_otp_attempts' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'default'    => 0,
                    'after'      => 'email_otp_expires_at',
                ],
            ]);
        }

        if (! $this->db->fieldExists('ai_status', 'laboratories')) {
            $this->forge->addColumn('laboratories', [
                'ai_status' => [
                    'type'       => 'ENUM',
                    'constraint' => ['none', 'verified', 'rejected'],
                    'default'    => 'none',
                    'after'      => 'lab_image_path',
                ],
                'ai_feedback' => [
                    'type'  => 'TEXT',
                    'null'  => true,
                    'after' => 'ai_status',
                ],
                'ai_analysis_json' => [
                    'type'  => 'LONGTEXT',
                    'null'  => true,
                    'after' => 'ai_feedback',
                ],
            ]);
        }
    }

    // =========================================================================
    // DOWN MIGRATION: ROLLBACK COLUMNS
    // =========================================================================
    public function down()
    {
        foreach (['google_id', 'email_otp_hash', 'email_otp_expires_at', 'email_otp_attempts'] as $col) {
            if ($this->db->fieldExists($col, 'users')) {
                $this->forge->dropColumn('users', $col);
            }
        }

        foreach (['ai_status', 'ai_feedback', 'ai_analysis_json'] as $col) {
            if ($this->db->fieldExists($col, 'laboratories')) {
                $this->forge->dropColumn('laboratories', $col);
            }
        }
    }
}

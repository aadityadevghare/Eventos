<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateRegistrationAndSubmissionTables extends Migration
{
    private array $tableAttrs = [
        'ENGINE'          => 'InnoDB',
        'DEFAULT CHARSET' => 'utf8mb4',
        'COLLATE'         => 'utf8mb4_unicode_ci',
    ];

    public function up()
    {
        // 1. participant_profiles
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'college_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'roll_number'   => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'department'    => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'academic_year' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'phone'         => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'github_url'    => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'portfolio_url' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'skills'        => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'bio'           => ['type' => 'TEXT', 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('user_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('college_id', 'colleges', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('participant_profiles', true, $this->tableAttrs);

        // 2. teams
        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'team_code'          => ['type' => 'VARCHAR', 'constraint' => 40],
            'team_name'          => ['type' => 'VARCHAR', 'constraint' => 150],
            'leader_user_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'group_login_code'   => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'topic_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'status'             => ['type' => 'ENUM', 'constraint' => ['forming', 'submitted', 'approved', 'disqualified'], 'default' => 'forming'],
            'created_at'         => ['type' => 'DATETIME', 'null' => true],
            'updated_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('team_code');
        $this->forge->addKey(['event_id', 'leader_user_id']);
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('leader_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('topic_id', 'project_topics', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('teams', true, $this->tableAttrs);

        // 3. team_members
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'team_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'user_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'role_in_team' => ['type' => 'ENUM', 'constraint' => ['leader', 'member'], 'default' => 'member'],
            'joined_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['team_id', 'user_id']);
        $this->forge->addForeignKey('team_id', 'teams', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('team_members', true, $this->tableAttrs);

        // 4. registrations
        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'registration_code'    => ['type' => 'VARCHAR', 'constraint' => 50],
            'event_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'user_id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'team_id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'college_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'registration_type'    => ['type' => 'ENUM', 'constraint' => ['individual', 'team'], 'default' => 'team'],
            'kyc_status'           => ['type' => 'ENUM', 'constraint' => ['pending', 'verified', 'rejected'], 'default' => 'pending'],
            'approval_status'      => ['type' => 'ENUM', 'constraint' => ['pending', 'approved', 'rejected', 'cancelled'], 'default' => 'pending'],
            'rejection_reason'     => ['type' => 'TEXT', 'null' => true],
            'approved_by'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'approved_at'          => ['type' => 'DATETIME', 'null' => true],
            'event_login_username' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'created_at'           => ['type' => 'DATETIME', 'null' => true],
            'updated_at'           => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('registration_code');
        $this->forge->addUniqueKey(['event_id', 'user_id']);
        $this->forge->addKey(['event_id', 'approval_status']);
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('team_id', 'teams', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('college_id', 'colleges', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('registrations', true, $this->tableAttrs);

        // 5. kyc_documents
        $this->forge->addField([
            'id'                  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'registration_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'user_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'full_name_on_id'     => ['type' => 'VARCHAR', 'constraint' => 150],
            'college_id_number'   => ['type' => 'VARCHAR', 'constraint' => 80],
            'document_type'       => ['type' => 'ENUM', 'constraint' => ['college_id', 'govt_id'], 'default' => 'college_id'],
            'file_path'           => ['type' => 'VARCHAR', 'constraint' => 255],
            'original_filename'   => ['type' => 'VARCHAR', 'constraint' => 255],
            'file_hash'           => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'verification_status' => ['type' => 'ENUM', 'constraint' => ['pending', 'approved', 'rejected'], 'default' => 'pending'],
            'verified_by'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'verified_at'         => ['type' => 'DATETIME', 'null' => true],
            'remarks'             => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'          => ['type' => 'DATETIME', 'null' => true],
            'updated_at'          => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['registration_id', 'verification_status']);
        $this->forge->addForeignKey('registration_id', 'registrations', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('kyc_documents', true, $this->tableAttrs);

        // 6. project_submissions
        $this->forge->addField([
            'id'                  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'submission_code'     => ['type' => 'VARCHAR', 'constraint' => 50],
            'anonymous_eval_code' => ['type' => 'VARCHAR', 'constraint' => 40],
            'event_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'round_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'team_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'user_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'project_title'       => ['type' => 'VARCHAR', 'constraint' => 220],
            'project_description' => ['type' => 'TEXT'],
            'problem_statement'   => ['type' => 'TEXT', 'null' => true],
            'proposed_solution'   => ['type' => 'TEXT', 'null' => true],
            'github_repo_url'     => ['type' => 'VARCHAR', 'constraint' => 255],
            'extra_repo_urls'     => ['type' => 'TEXT', 'null' => true],
            'latest_commit_hash'  => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'current_version'     => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'status'              => ['type' => 'ENUM', 'constraint' => ['draft', 'submitted', 'locked', 'reopened', 'flagged', 'qualified', 'eliminated'], 'default' => 'submitted'],
            'is_locked'           => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'locked_at'           => ['type' => 'DATETIME', 'null' => true],
            'reopened_by'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'reopen_reason'       => ['type' => 'TEXT', 'null' => true],
            'reopened_at'         => ['type' => 'DATETIME', 'null' => true],
            'submitted_at'        => ['type' => 'DATETIME', 'null' => true],
            'created_at'          => ['type' => 'DATETIME', 'null' => true],
            'updated_at'          => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('submission_code');
        $this->forge->addUniqueKey('anonymous_eval_code');
        $this->forge->addKey(['event_id', 'round_id']);
        $this->forge->addKey('github_repo_url');
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('round_id', 'event_rounds', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('team_id', 'teams', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('project_submissions', true, $this->tableAttrs);

        // 7. submission_versions
        $this->forge->addField([
            'id'                  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'submission_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'version_number'      => ['type' => 'INT', 'constraint' => 11],
            'project_title'       => ['type' => 'VARCHAR', 'constraint' => 220],
            'project_description' => ['type' => 'TEXT'],
            'problem_statement'   => ['type' => 'TEXT', 'null' => true],
            'proposed_solution'   => ['type' => 'TEXT', 'null' => true],
            'github_repo_url'     => ['type' => 'VARCHAR', 'constraint' => 255],
            'commit_hash'         => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'snapshot_json'       => ['type' => 'LONGTEXT', 'null' => true],
            'submitted_by'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'change_notes'        => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'is_post_deadline'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at'          => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['submission_id', 'version_number']);
        $this->forge->addForeignKey('submission_id', 'project_submissions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('submitted_by', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('submission_versions', true, $this->tableAttrs);

        // 8. submission_files
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'submission_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'version_number'    => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'file_type'         => ['type' => 'ENUM', 'constraint' => ['documentation', 'presentation', 'source_archive', 'supporting'], 'default' => 'documentation'],
            'file_path'         => ['type' => 'VARCHAR', 'constraint' => 255],
            'original_filename' => ['type' => 'VARCHAR', 'constraint' => 255],
            'mime_type'         => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'file_size'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'file_hash'         => ['type' => 'VARCHAR', 'constraint' => 64],
            'uploaded_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('file_hash');
        $this->forge->addForeignKey('submission_id', 'project_submissions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('uploaded_by', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('submission_files', true, $this->tableAttrs);

        // 9. repository_snapshots
        $this->forge->addField([
            'id'                           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'submission_id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'repo_url'                     => ['type' => 'VARCHAR', 'constraint' => 255],
            'recorded_commit_hash'         => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'latest_checked_commit_hash'   => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'commit_message'               => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'commit_author'                => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'commit_timestamp'             => ['type' => 'DATETIME', 'null' => true],
            'check_method'                 => ['type' => 'ENUM', 'constraint' => ['github_api', 'manual', 'participant_declared'], 'default' => 'participant_declared'],
            'post_deadline_change_detected'=> ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'checked_by'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'checked_at'                   => ['type' => 'DATETIME', 'null' => true],
            'raw_metadata'                 => ['type' => 'LONGTEXT', 'null' => true],
            'created_at'                   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['submission_id', 'post_deadline_change_detected']);
        $this->forge->addForeignKey('submission_id', 'project_submissions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('repository_snapshots', true, $this->tableAttrs);

        // 10. duplicate_detection_logs
        $this->forge->addField([
            'id'                    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'submission_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'matched_submission_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'match_type'            => ['type' => 'ENUM', 'constraint' => ['repo_url', 'project_title', 'file_hash', 'description_similarity'], 'default' => 'repo_url'],
            'similarity_score'      => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => '100.00'],
            'details'               => ['type' => 'TEXT', 'null' => true],
            'review_status'         => ['type' => 'ENUM', 'constraint' => ['pending', 'cleared', 'confirmed_duplicate'], 'default' => 'pending'],
            'reviewed_by'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'review_notes'          => ['type' => 'TEXT', 'null' => true],
            'reviewed_at'           => ['type' => 'DATETIME', 'null' => true],
            'detected_at'           => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['event_id', 'review_status']);
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('submission_id', 'project_submissions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('matched_submission_id', 'project_submissions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('duplicate_detection_logs', true, $this->tableAttrs);

        // 11. submission_flags
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'submission_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'flag_type'        => ['type' => 'ENUM', 'constraint' => ['duplicate', 'post_deadline_commit', 'late_attempt', 'rule_violation'], 'default' => 'duplicate'],
            'severity'         => ['type' => 'ENUM', 'constraint' => ['low', 'medium', 'high'], 'default' => 'medium'],
            'description'      => ['type' => 'TEXT'],
            'status'           => ['type' => 'ENUM', 'constraint' => ['open', 'resolved', 'dismissed'], 'default' => 'open'],
            'flagged_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'resolved_by'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'resolution_notes' => ['type' => 'TEXT', 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'resolved_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['submission_id', 'status']);
        $this->forge->addForeignKey('submission_id', 'project_submissions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('submission_flags', true, $this->tableAttrs);
    }

    public function down()
    {
        $this->forge->dropTable('submission_flags', true);
        $this->forge->dropTable('duplicate_detection_logs', true);
        $this->forge->dropTable('repository_snapshots', true);
        $this->forge->dropTable('submission_files', true);
        $this->forge->dropTable('submission_versions', true);
        $this->forge->dropTable('project_submissions', true);
        $this->forge->dropTable('kyc_documents', true);
        $this->forge->dropTable('registrations', true);
        $this->forge->dropTable('team_members', true);
        $this->forge->dropTable('teams', true);
        $this->forge->dropTable('participant_profiles', true);
    }
}

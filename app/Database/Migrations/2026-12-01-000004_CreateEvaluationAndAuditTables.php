<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateEvaluationAndAuditTables extends Migration
{
    private array $tableAttrs = [
        'ENGINE'          => 'InnoDB',
        'DEFAULT CHARSET' => 'utf8mb4',
        'COLLATE'         => 'utf8mb4_unicode_ci',
    ];

    public function up()
    {
        // 1. judge_profiles
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'event_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'organization'   => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'designation'    => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'expertise_area' => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
            'bio'            => ['type' => 'TEXT', 'null' => true],
            'created_by'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
            'updated_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('user_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('event_id', 'events', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('judge_profiles', true, $this->tableAttrs);

        // 2. judge_assignments
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'round_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'judge_user_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'submission_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'assigned_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'assignment_status' => ['type' => 'ENUM', 'constraint' => ['assigned', 'in_progress', 'submitted', 'reopened'], 'default' => 'assigned'],
            'assigned_at'       => ['type' => 'DATETIME', 'null' => true],
            'completed_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['round_id', 'judge_user_id', 'submission_id']);
        $this->forge->addKey(['judge_user_id', 'assignment_status']);
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('round_id', 'event_rounds', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('judge_user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('submission_id', 'project_submissions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('judge_assignments', true, $this->tableAttrs);

        // 3. evaluation_scores
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'assignment_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'event_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'round_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'submission_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'judge_user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'criterion_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'marks_awarded' => ['type' => 'DECIMAL', 'constraint' => '8,2'],
            'max_marks'     => ['type' => 'DECIMAL', 'constraint' => '8,2'],
            'remarks'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['assignment_id', 'criterion_id']);
        $this->forge->addKey(['event_id', 'round_id', 'submission_id']);
        $this->forge->addForeignKey('assignment_id', 'judge_assignments', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('round_id', 'event_rounds', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('submission_id', 'project_submissions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('judge_user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('criterion_id', 'rubric_criteria', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('evaluation_scores', true, $this->tableAttrs);

        // 4. evaluation_feedback
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'assignment_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'submission_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'round_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'judge_user_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'overall_feedback' => ['type' => 'TEXT', 'null' => true],
            'suggestions'      => ['type' => 'TEXT', 'null' => true],
            'strengths'        => ['type' => 'TEXT', 'null' => true],
            'improvements'     => ['type' => 'TEXT', 'null' => true],
            'total_score'      => ['type' => 'DECIMAL', 'constraint' => '8,2', 'default' => '0.00'],
            'submitted_at'     => ['type' => 'DATETIME', 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('assignment_id');
        $this->forge->addForeignKey('assignment_id', 'judge_assignments', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('submission_id', 'project_submissions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('round_id', 'event_rounds', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('judge_user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('evaluation_feedback', true, $this->tableAttrs);

        // 5. evaluation_locks
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'assignment_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'is_locked'     => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'locked_at'     => ['type' => 'DATETIME', 'null' => true],
            'reopened_by'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'reopen_reason' => ['type' => 'TEXT', 'null' => true],
            'reopened_at'   => ['type' => 'DATETIME', 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('assignment_id');
        $this->forge->addForeignKey('assignment_id', 'judge_assignments', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('evaluation_locks', true, $this->tableAttrs);

        // 6. result_calculations
        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'round_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'submission_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'team_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'user_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'judges_count'       => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'raw_total'          => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => '0.00'],
            'weighted_score'     => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => '0.00'],
            'max_possible_score' => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => '100.00'],
            'percentage'         => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => '0.00'],
            'rank_position'      => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'tie_group'          => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'award_title'        => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'is_qualified'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'calculated_by'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'calculated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['event_id', 'round_id', 'rank_position']);
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('round_id', 'event_rounds', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('submission_id', 'project_submissions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('team_id', 'teams', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('result_calculations', true, $this->tableAttrs);

        // 7. result_approvals
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'round_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'approval_status' => ['type' => 'ENUM', 'constraint' => ['pending', 'approved', 'published', 'revoked'], 'default' => 'pending'],
            'approved_by'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'approved_at'     => ['type' => 'DATETIME', 'null' => true],
            'published_by'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'published_at'    => ['type' => 'DATETIME', 'null' => true],
            'remarks'         => ['type' => 'TEXT', 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['event_id', 'approval_status']);
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('round_id', 'event_rounds', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('result_approvals', true, $this->tableAttrs);

        // 8. published_results
        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'submission_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'team_id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'user_id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'final_score'          => ['type' => 'DECIMAL', 'constraint' => '10,2'],
            'percentage'           => ['type' => 'DECIMAL', 'constraint' => '6,2'],
            'final_rank'           => ['type' => 'INT', 'constraint' => 11],
            'award_category'       => ['type' => 'ENUM', 'constraint' => ['first', 'second', 'third', 'special', 'participant'], 'default' => 'participant'],
            'round_breakdown_json' => ['type' => 'LONGTEXT', 'null' => true],
            'published_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['event_id', 'submission_id']);
        $this->forge->addKey(['event_id', 'final_rank']);
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('submission_id', 'project_submissions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('team_id', 'teams', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('published_results', true, $this->tableAttrs);

        // 9. audit_logs
        $this->forge->addField([
            'id'              => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'user_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'role_name'       => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'action'          => ['type' => 'VARCHAR', 'constraint' => 120],
            'module'          => ['type' => 'VARCHAR', 'constraint' => 80],
            'entity_type'     => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'entity_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'description'     => ['type' => 'TEXT'],
            'old_values_json' => ['type' => 'LONGTEXT', 'null' => true],
            'new_values_json' => ['type' => 'LONGTEXT', 'null' => true],
            'ip_address'      => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'user_agent'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['module', 'created_at']);
        $this->forge->addKey('user_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('audit_logs', true, $this->tableAttrs);

        // 10. result_change_logs
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'round_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'submission_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'assignment_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'criterion_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'changed_by'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'change_type'    => ['type' => 'ENUM', 'constraint' => ['score_edit', 'evaluation_reopen', 'rank_override', 'result_approve', 'result_publish', 'result_recalculate'], 'default' => 'score_edit'],
            'previous_marks' => ['type' => 'DECIMAL', 'constraint' => '8,2', 'null' => true],
            'updated_marks'  => ['type' => 'DECIMAL', 'constraint' => '8,2', 'null' => true],
            'reason'         => ['type' => 'TEXT'],
            'ip_address'     => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['event_id', 'created_at']);
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('changed_by', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('result_change_logs', true, $this->tableAttrs);

        // 11. administrative_actions
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'actor_user_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'target_user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'action_type'    => ['type' => 'VARCHAR', 'constraint' => 100],
            'reason'         => ['type' => 'TEXT', 'null' => true],
            'metadata_json'  => ['type' => 'LONGTEXT', 'null' => true],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('actor_user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('target_user_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('administrative_actions', true, $this->tableAttrs);
    }

    public function down()
    {
        $this->forge->dropTable('administrative_actions', true);
        $this->forge->dropTable('result_change_logs', true);
        $this->forge->dropTable('audit_logs', true);
        $this->forge->dropTable('published_results', true);
        $this->forge->dropTable('result_approvals', true);
        $this->forge->dropTable('result_calculations', true);
        $this->forge->dropTable('evaluation_locks', true);
        $this->forge->dropTable('evaluation_feedback', true);
        $this->forge->dropTable('evaluation_scores', true);
        $this->forge->dropTable('judge_assignments', true);
        $this->forge->dropTable('judge_profiles', true);
    }
}

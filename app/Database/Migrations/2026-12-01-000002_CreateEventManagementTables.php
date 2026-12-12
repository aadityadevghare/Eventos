<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateEventManagementTables extends Migration
{
    private array $tableAttrs = [
        'ENGINE'          => 'InnoDB',
        'DEFAULT CHARSET' => 'utf8mb4',
        'COLLATE'         => 'utf8mb4_unicode_ci',
    ];

    public function up()
    {
        // 1. event_categories
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'name'        => ['type' => 'VARCHAR', 'constraint' => 100],
            'slug'        => ['type' => 'VARCHAR', 'constraint' => 120],
            'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'icon'        => ['type' => 'VARCHAR', 'constraint' => 60, 'default' => 'bi-trophy'],
            'is_active'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('slug');
        $this->forge->createTable('event_categories', true, $this->tableAttrs);

        // 2. events
        $this->forge->addField([
            'id'                    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'college_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'category_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_by'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'title'                 => ['type' => 'VARCHAR', 'constraint' => 200],
            'slug'                  => ['type' => 'VARCHAR', 'constraint' => 220],
            'description'           => ['type' => 'TEXT'],
            'banner_path'           => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'event_type'            => ['type' => 'ENUM', 'constraint' => ['hackathon', 'project_competition', 'coding_contest', 'symposium', 'workshop'], 'default' => 'hackathon'],
            'organizing_department' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'venue'                 => ['type' => 'VARCHAR', 'constraint' => 200],
            'start_date'            => ['type' => 'DATETIME'],
            'end_date'              => ['type' => 'DATETIME'],
            'registration_start'    => ['type' => 'DATETIME'],
            'registration_deadline' => ['type' => 'DATETIME'],
            'max_participants'      => ['type' => 'INT', 'constraint' => 11, 'default' => 200],
            'is_team_event'         => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'min_team_size'         => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'max_team_size'         => ['type' => 'INT', 'constraint' => 11, 'default' => 4],
            'registration_fee'      => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => '0.00'],
            'total_rounds'          => ['type' => 'INT', 'constraint' => 11, 'default' => 3],
            'status'                => ['type' => 'ENUM', 'constraint' => ['draft', 'upcoming', 'registration_open', 'registration_closed', 'ongoing', 'evaluation', 'results_published', 'completed', 'cancelled'], 'default' => 'draft'],
            'results_published_at'  => ['type' => 'DATETIME', 'null' => true],
            'marks_revealed'        => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'is_active'             => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'            => ['type' => 'DATETIME', 'null' => true],
            'updated_at'            => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'            => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('slug');
        $this->forge->addKey(['college_id', 'status']);
        $this->forge->addKey('created_by');
        $this->forge->addForeignKey('college_id', 'colleges', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->addForeignKey('category_id', 'event_categories', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('events', true, $this->tableAttrs);

        // 3. event_settings
        $this->forge->addField([
            'id'                         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'auto_approve_registration'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'require_kyc'                => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'auto_generate_pass'         => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'anonymous_evaluation'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'score_aggregation_method'   => ['type' => 'ENUM', 'constraint' => ['average', 'weighted_average', 'sum'], 'default' => 'weighted_average'],
            'tie_breaker_rule'           => ['type' => 'ENUM', 'constraint' => ['final_round_score', 'earliest_submission', 'manual'], 'default' => 'final_round_score'],
            'allow_late_submission'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'generate_group_credentials' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'updated_at'                 => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('event_id');
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('event_settings', true, $this->tableAttrs);

        // 4. event_rules
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'rule_title'       => ['type' => 'VARCHAR', 'constraint' => 160],
            'rule_description' => ['type' => 'TEXT'],
            'sort_order'       => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('event_id');
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('event_rules', true, $this->tableAttrs);

        // 5. evaluation_rubrics
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'title'           => ['type' => 'VARCHAR', 'constraint' => 160],
            'description'     => ['type' => 'TEXT', 'null' => true],
            'is_template'     => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'total_max_marks' => ['type' => 'DECIMAL', 'constraint' => '8,2', 'default' => '100.00'],
            'created_by'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('event_id');
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('evaluation_rubrics', true, $this->tableAttrs);

        // 6. rubric_criteria
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'rubric_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'criterion_name'    => ['type' => 'VARCHAR', 'constraint' => 150],
            'description'       => ['type' => 'TEXT', 'null' => true],
            'scoring_guideline' => ['type' => 'TEXT', 'null' => true],
            'max_marks'         => ['type' => 'DECIMAL', 'constraint' => '8,2'],
            'weightage'         => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => '100.00'],
            'sort_order'        => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
            'updated_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('rubric_id');
        $this->forge->addForeignKey('rubric_id', 'evaluation_rubrics', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('rubric_criteria', true, $this->tableAttrs);

        // 7. event_rounds
        $this->forge->addField([
            'id'                  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'round_number'        => ['type' => 'INT', 'constraint' => 11],
            'round_name'          => ['type' => 'VARCHAR', 'constraint' => 140],
            'description'         => ['type' => 'TEXT', 'null' => true],
            'start_date'          => ['type' => 'DATETIME', 'null' => true],
            'end_date'            => ['type' => 'DATETIME', 'null' => true],
            'submission_deadline' => ['type' => 'DATETIME', 'null' => true],
            'max_marks'           => ['type' => 'DECIMAL', 'constraint' => '8,2', 'default' => '100.00'],
            'weightage'           => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => '100.00'],
            'judges_required'     => ['type' => 'INT', 'constraint' => 11, 'default' => 2],
            'qualification_type'  => ['type' => 'ENUM', 'constraint' => ['all', 'top_n', 'min_score'], 'default' => 'all'],
            'qualification_value' => ['type' => 'DECIMAL', 'constraint' => '8,2', 'null' => true],
            'is_final_round'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'rubric_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'status'              => ['type' => 'ENUM', 'constraint' => ['upcoming', 'active', 'submission_closed', 'evaluating', 'completed'], 'default' => 'upcoming'],
            'created_at'          => ['type' => 'DATETIME', 'null' => true],
            'updated_at'          => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['event_id', 'round_number']);
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('rubric_id', 'evaluation_rubrics', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('event_rounds', true, $this->tableAttrs);

        // 8. project_topics
        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'title'                => ['type' => 'VARCHAR', 'constraint' => 200],
            'domain'               => ['type' => 'VARCHAR', 'constraint' => 120],
            'difficulty'           => ['type' => 'ENUM', 'constraint' => ['beginner', 'intermediate', 'advanced'], 'default' => 'intermediate'],
            'description'          => ['type' => 'TEXT'],
            'suggested_tech_stack' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'is_assigned'          => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_by'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'created_at'           => ['type' => 'DATETIME', 'null' => true],
            'updated_at'           => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('event_id');
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('project_topics', true, $this->tableAttrs);

        // 9. event_permissions
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'user_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'permission_type' => ['type' => 'ENUM', 'constraint' => ['coordinator', 'co_organizer', 'pass_verifier', 'core_committee'], 'default' => 'coordinator'],
            'granted_by'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'is_active'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['event_id', 'user_id', 'permission_type']);
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('granted_by', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('event_permissions', true, $this->tableAttrs);
    }

    public function down()
    {
        $this->forge->dropTable('event_permissions', true);
        $this->forge->dropTable('project_topics', true);
        $this->forge->dropTable('event_rounds', true);
        $this->forge->dropTable('rubric_criteria', true);
        $this->forge->dropTable('evaluation_rubrics', true);
        $this->forge->dropTable('event_rules', true);
        $this->forge->dropTable('event_settings', true);
        $this->forge->dropTable('events', true);
        $this->forge->dropTable('event_categories', true);
    }
}

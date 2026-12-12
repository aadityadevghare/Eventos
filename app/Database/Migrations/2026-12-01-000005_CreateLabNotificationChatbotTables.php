<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateLabNotificationChatbotTables extends Migration
{
    private array $tableAttrs = [
        'ENGINE'          => 'InnoDB',
        'DEFAULT CHARSET' => 'utf8mb4',
        'COLLATE'         => 'utf8mb4_unicode_ci',
    ];

    public function up()
    {
        // 1. laboratories
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'college_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'name'              => ['type' => 'VARCHAR', 'constraint' => 140],
            'room_code'         => ['type' => 'VARCHAR', 'constraint' => 40],
            'building'          => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'floor'             => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'rows_count'        => ['type' => 'INT', 'constraint' => 11, 'default' => 4],
            'cols_count'        => ['type' => 'INT', 'constraint' => 11, 'default' => 6],
            'total_capacity'    => ['type' => 'INT', 'constraint' => 11, 'default' => 24],
            'available_systems' => ['type' => 'INT', 'constraint' => 11, 'default' => 24],
            'is_active'         => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
            'updated_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('room_code');
        $this->forge->addForeignKey('college_id', 'colleges', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('laboratories', true, $this->tableAttrs);

        // 2. laboratory_seats
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'laboratory_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'seat_label'    => ['type' => 'VARCHAR', 'constraint' => 20],
            'row_num'       => ['type' => 'INT', 'constraint' => 11],
            'col_num'       => ['type' => 'INT', 'constraint' => 11],
            'system_code'   => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'seat_type'     => ['type' => 'ENUM', 'constraint' => ['participant', 'judge', 'disabled'], 'default' => 'participant'],
            'is_available'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['laboratory_id', 'row_num', 'col_num']);
        $this->forge->addForeignKey('laboratory_id', 'laboratories', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('laboratory_seats', true, $this->tableAttrs);

        // 3. laboratory_allocations
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'laboratory_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'seat_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'assignee_type'   => ['type' => 'ENUM', 'constraint' => ['participant', 'team', 'judge'], 'default' => 'participant'],
            'user_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'team_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'allocated_by'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'allocation_mode' => ['type' => 'ENUM', 'constraint' => ['auto', 'manual'], 'default' => 'auto'],
            'status'          => ['type' => 'ENUM', 'constraint' => ['allocated', 'checked_in', 'released'], 'default' => 'allocated'],
            'allocated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['event_id', 'seat_id']);
        $this->forge->addKey(['event_id', 'user_id']);
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('laboratory_id', 'laboratories', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('seat_id', 'laboratory_seats', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('team_id', 'teams', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('laboratory_allocations', true, $this->tableAttrs);

        // 4. allocation_history
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'event_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'laboratory_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'seat_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'action'            => ['type' => 'ENUM', 'constraint' => ['allocated', 'reassigned', 'cleared', 'regenerated'], 'default' => 'allocated'],
            'previous_assignee' => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
            'new_assignee'      => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
            'performed_by'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'remarks'           => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('event_id', 'events', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('performed_by', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('allocation_history', true, $this->tableAttrs);

        // 5. notification_templates
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'template_key'     => ['type' => 'VARCHAR', 'constraint' => 80],
            'title_template'   => ['type' => 'VARCHAR', 'constraint' => 200],
            'message_template' => ['type' => 'TEXT'],
            'channel'          => ['type' => 'ENUM', 'constraint' => ['in_app', 'email', 'both'], 'default' => 'in_app'],
            'is_active'        => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('template_key');
        $this->forge->createTable('notification_templates', true, $this->tableAttrs);

        // 6. notifications
        $this->forge->addField([
            'id'         => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'user_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'event_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'type'       => ['type' => 'VARCHAR', 'constraint' => 60, 'default' => 'info'],
            'title'      => ['type' => 'VARCHAR', 'constraint' => 200],
            'message'    => ['type' => 'TEXT'],
            'action_url' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'is_read'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'read_at'    => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['user_id', 'is_read', 'created_at']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('event_id', 'events', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('notifications', true, $this->tableAttrs);

        // 7. chatbot_faqs
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'category'   => ['type' => 'VARCHAR', 'constraint' => 80],
            'role_scope' => ['type' => 'ENUM', 'constraint' => ['all', 'student', 'judge', 'teacher', 'college_president', 'super_admin', 'verifier'], 'default' => 'all'],
            'question'   => ['type' => 'VARCHAR', 'constraint' => 255],
            'keywords'   => ['type' => 'VARCHAR', 'constraint' => 255],
            'answer'     => ['type' => 'TEXT'],
            'sort_order' => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'is_active'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['role_scope', 'is_active']);
        $this->forge->createTable('chatbot_faqs', true, $this->tableAttrs);

        // 8. chatbot_conversations
        $this->forge->addField([
            'id'             => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'user_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'session_token'  => ['type' => 'VARCHAR', 'constraint' => 80],
            'user_role'      => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => 'guest'],
            'user_message'   => ['type' => 'TEXT'],
            'bot_reply'      => ['type' => 'TEXT'],
            'matched_faq_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['user_id', 'session_token']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('matched_faq_id', 'chatbot_faqs', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('chatbot_conversations', true, $this->tableAttrs);
    }

    public function down()
    {
        $this->forge->dropTable('chatbot_conversations', true);
        $this->forge->dropTable('chatbot_faqs', true);
        $this->forge->dropTable('notifications', true);
        $this->forge->dropTable('notification_templates', true);
        $this->forge->dropTable('allocation_history', true);
        $this->forge->dropTable('laboratory_allocations', true);
        $this->forge->dropTable('laboratory_seats', true);
        $this->forge->dropTable('laboratories', true);
    }
}

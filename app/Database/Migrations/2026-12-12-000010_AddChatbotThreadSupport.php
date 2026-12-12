<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Adds multi-turn conversation thread grouping and report metadata support
 * on top of the existing chatbot_conversations table.
 */
class AddChatbotThreadSupport extends Migration
{
    private array $tableAttrs = [
        'ENGINE'          => 'InnoDB',
        'DEFAULT CHARSET' => 'utf8mb4',
        'COLLATE'         => 'utf8mb4_unicode_ci',
    ];

    public function up()
    {
        if (! $this->db->tableExists('chatbot_threads')) {
            $this->forge->addField([
                'id'              => ['type' => 'BIGINT', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'thread_uid'      => ['type' => 'VARCHAR', 'constraint' => 40],
                'user_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'session_token'   => ['type' => 'VARCHAR', 'constraint' => 80],
                'user_role'       => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => 'guest'],
                'title'           => ['type' => 'VARCHAR', 'constraint' => 160, 'default' => 'New Conversation'],
                'last_message_at' => ['type' => 'DATETIME', 'null' => true],
                'created_at'      => ['type' => 'DATETIME', 'null' => true],
                'updated_at'      => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('thread_uid');
            $this->forge->addKey(['user_id', 'session_token', 'last_message_at']);
            $this->forge->addForeignKey('user_id', 'users', 'id', 'SET NULL', 'CASCADE');
            $this->forge->createTable('chatbot_threads', true, $this->tableAttrs);
        }

        if ($this->db->tableExists('chatbot_conversations')) {
            $cols = [];
            if (! $this->db->fieldExists('thread_id', 'chatbot_conversations')) {
                $cols['thread_id'] = [
                    'type'       => 'BIGINT',
                    'constraint' => 20,
                    'unsigned'   => true,
                    'null'       => true,
                    'after'      => 'id',
                ];
            }
            if (! $this->db->fieldExists('response_type', 'chatbot_conversations')) {
                $cols['response_type'] = [
                    'type'       => 'VARCHAR',
                    'constraint' => 30,
                    'default'    => 'text',
                    'after'      => 'bot_reply',
                ];
            }
            if (! $this->db->fieldExists('report_title', 'chatbot_conversations')) {
                $cols['report_title'] = [
                    'type'       => 'VARCHAR',
                    'constraint' => 200,
                    'null'       => true,
                    'after'      => 'response_type',
                ];
            }
            if (! $this->db->fieldExists('report_html', 'chatbot_conversations')) {
                $cols['report_html'] = [
                    'type'  => 'LONGTEXT',
                    'null'  => true,
                    'after' => 'report_title',
                ];
            }
            if (! $this->db->fieldExists('meta_json', 'chatbot_conversations')) {
                $cols['meta_json'] = [
                    'type'  => 'LONGTEXT',
                    'null'  => true,
                    'after' => 'report_html',
                ];
            }
            if ($cols !== []) {
                $this->forge->addColumn('chatbot_conversations', $cols);
                $this->db->query('CREATE INDEX `idx_chatbot_conv_thread` ON `chatbot_conversations` (`thread_id`, `created_at`)');
            }
        }
    }

    public function down()
    {
        if ($this->db->tableExists('chatbot_conversations')) {
            foreach (['thread_id', 'response_type', 'report_title', 'report_html', 'meta_json'] as $col) {
                if ($this->db->fieldExists($col, 'chatbot_conversations')) {
                    $this->forge->dropColumn('chatbot_conversations', $col);
                }
            }
        }

        if ($this->db->tableExists('chatbot_threads')) {
            $this->forge->dropTable('chatbot_threads', true);
        }
    }
}

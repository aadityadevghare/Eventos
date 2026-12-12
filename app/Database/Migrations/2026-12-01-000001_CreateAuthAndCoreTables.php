<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAuthAndCoreTables extends Migration
{
    private array $tableAttrs = [
        'ENGINE'          => 'InnoDB',
        'DEFAULT CHARSET' => 'utf8mb4',
        'COLLATE'         => 'utf8mb4_unicode_ci',
    ];

    public function up()
    {
        // 1. colleges
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'name'          => ['type' => 'VARCHAR', 'constraint' => 180],
            'code'          => ['type' => 'VARCHAR', 'constraint' => 40],
            'city'          => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'state'         => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'address'       => ['type' => 'TEXT', 'null' => true],
            'contact_email' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'contact_phone' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'website'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'logo_path'     => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'is_active'     => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('code');
        $this->forge->createTable('colleges', true, $this->tableAttrs);

        // 2. roles
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'name'         => ['type' => 'VARCHAR', 'constraint' => 50],
            'display_name' => ['type' => 'VARCHAR', 'constraint' => 100],
            'description'  => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('name');
        $this->forge->createTable('roles', true, $this->tableAttrs);

        // 3. permissions
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'name'        => ['type' => 'VARCHAR', 'constraint' => 100],
            'module'      => ['type' => 'VARCHAR', 'constraint' => 60],
            'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('name');
        $this->forge->createTable('permissions', true, $this->tableAttrs);

        // 4. role_permissions
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'role_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'permission_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['role_id', 'permission_id']);
        $this->forge->addForeignKey('role_id', 'roles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('permission_id', 'permissions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('role_permissions', true, $this->tableAttrs);

        // 5. users
        $this->forge->addField([
            'id'                         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'college_id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'role_id'                    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'name'                       => ['type' => 'VARCHAR', 'constraint' => 150],
            'email'                      => ['type' => 'VARCHAR', 'constraint' => 150],
            'username'                   => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'phone'                      => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'password_hash'              => ['type' => 'VARCHAR', 'constraint' => 255],
            'avatar_path'                => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'department'                 => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'academic_year'              => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'is_active'                  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'must_change_password'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'email_verified_at'          => ['type' => 'DATETIME', 'null' => true],
            'last_login_at'              => ['type' => 'DATETIME', 'null' => true],
            'last_activity_at'           => ['type' => 'DATETIME', 'null' => true],
            'password_reset_token'       => ['type' => 'VARCHAR', 'constraint' => 128, 'null' => true],
            'password_reset_expires_at'  => ['type' => 'DATETIME', 'null' => true],
            'created_by'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'                 => ['type' => 'DATETIME', 'null' => true],
            'updated_at'                 => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'                 => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('email');
        $this->forge->addUniqueKey('username');
        $this->forge->addKey(['role_id', 'is_active']);
        $this->forge->addKey('college_id');
        $this->forge->addForeignKey('college_id', 'colleges', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('role_id', 'roles', 'id', 'RESTRICT', 'CASCADE');
        $this->forge->createTable('users', true, $this->tableAttrs);

        // 6. user_roles
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'role_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'assigned_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'role_id']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('role_id', 'roles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('user_roles', true, $this->tableAttrs);

        // 7. user_sessions
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'session_id'       => ['type' => 'VARCHAR', 'constraint' => 128],
            'ip_address'       => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'user_agent'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'last_activity_at' => ['type' => 'DATETIME', 'null' => true],
            'expires_at'       => ['type' => 'DATETIME', 'null' => true],
            'is_revoked'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('session_id');
        $this->forge->addKey(['user_id', 'is_revoked']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('user_sessions', true, $this->tableAttrs);

        // 8. login_logs
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'email_or_username' => ['type' => 'VARCHAR', 'constraint' => 150],
            'ip_address'        => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'user_agent'        => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'status'            => ['type' => 'ENUM', 'constraint' => ['success', 'failed', 'locked'], 'default' => 'success'],
            'failure_reason'    => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['email_or_username', 'created_at']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('login_logs', true, $this->tableAttrs);

        // 9. system_settings
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'setting_key'   => ['type' => 'VARCHAR', 'constraint' => 100],
            'setting_value' => ['type' => 'TEXT', 'null' => true],
            'setting_type'  => ['type' => 'ENUM', 'constraint' => ['string', 'int', 'bool', 'json'], 'default' => 'string'],
            'description'   => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'updated_by'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('setting_key');
        $this->forge->createTable('system_settings', true, $this->tableAttrs);
    }

    public function down()
    {
        $this->forge->dropTable('system_settings', true);
        $this->forge->dropTable('login_logs', true);
        $this->forge->dropTable('user_sessions', true);
        $this->forge->dropTable('user_roles', true);
        $this->forge->dropTable('users', true);
        $this->forge->dropTable('role_permissions', true);
        $this->forge->dropTable('permissions', true);
        $this->forge->dropTable('roles', true);
        $this->forge->dropTable('colleges', true);
    }
}

<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

/**
 * CreateSuperAdmin CLI Command
 * Allows the platform owner to interactively create or update the Super Admin
 * username, email, and password from the terminal.
 */
class CreateSuperAdmin extends BaseCommand
{
    protected $group       = 'App';
    protected $name        = 'app:create-admin';
    protected $description = 'Create or update the master Super Admin username, email, and password.';

    // =========================================================================
    // SECTION 1: INTERACTIVE SUPER ADMIN SETUP
    // =========================================================================
    public function run(array $params)
    {
        $db   = Database::connect();
        $role = $db->table('roles')->where('name', 'super_admin')->get()->getRowArray();
        if (! $role) {
            CLI::error('Roles are not seeded. Run: /Applications/XAMPP/xamppfiles/bin/php spark app:setup');
            return;
        }

        $name     = CLI::prompt('Full Name', 'Aaditya Devghare');
        $email    = strtolower(trim(CLI::prompt('Super Admin Email')));
        $username = trim(CLI::prompt('Super Admin Username'));
        $password = CLI::prompt('Super Admin Password (min 8 chars)');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($username) < 3 || strlen($password) < 8) {
            CLI::error('Please provide a valid email, username (min 3 chars), and password (min 8 chars).');
            return;
        }

        $now  = date('Y-m-d H:i:s');
        $hash = password_hash($password, PASSWORD_BCRYPT);

        $existing = $db->table('users')
            ->groupStart()->where('email', $email)->orWhere('username', $username)->groupEnd()
            ->get()
            ->getRowArray();

        if ($existing) {
            $db->table('users')->where('id', $existing['id'])->update([
                'role_id'           => (int) $role['id'],
                'name'              => $name,
                'email'             => $email,
                'username'          => $username,
                'password_hash'     => $hash,
                'is_active'         => 1,
                'email_verified_at' => $now,
                'deleted_at'        => null,
                'updated_at'        => $now,
            ]);
            CLI::write("Updated & activated Super Admin account: {$username} ({$email}).", 'green');
        } else {
            $db->table('users')->insert([
                'college_id'        => null,
                'role_id'           => (int) $role['id'],
                'name'              => $name,
                'email'             => $email,
                'username'          => $username,
                'password_hash'     => $hash,
                'department'        => 'Platform Governance',
                'is_active'         => 1,
                'email_verified_at' => $now,
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
            $id = (int) $db->insertID();
            $db->table('user_roles')->insert(['user_id' => $id, 'role_id' => (int) $role['id'], 'created_at' => $now]);
            CLI::write("Created Super Admin account: {$username} ({$email}).", 'green');
        }
    }
}

<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

class SetupPlatform extends BaseCommand
{
    protected $group       = 'App';
    protected $name        = 'app:setup';
    protected $description = 'Creates the MySQL database if needed, runs all migrations, and seeds demo data.';

    public function run(array $params)
    {
        $cfg    = config('Database')->default;
        $host   = $cfg['hostname'] ?: '127.0.0.1';
        $port   = (int) ($cfg['port'] ?: 3306);
        $user   = $cfg['username'] ?: 'root';
        $pass   = $cfg['password'] ?? '';
        $dbName = $cfg['database'] ?: 'drishya_events';

        CLI::write("Connecting to MySQL at {$host}:{$port}...", 'yellow');
        mysqli_report(MYSQLI_REPORT_OFF);
        $conn = @new \mysqli($host, $user, $pass, '', $port);
        if ($conn->connect_errno) {
            CLI::error('MySQL connection failed: ' . $conn->connect_error);
            CLI::write('Please start MySQL Database in XAMPP Manager and re-run: /Applications/XAMPP/xamppfiles/bin/php spark app:setup', 'light_gray');
            return;
        }

        $safeDb = preg_replace('/[^a-zA-Z0-9_]/', '', $dbName);
        $conn->query("CREATE DATABASE IF NOT EXISTS `{$safeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $conn->close();
        CLI::write("Database `{$safeDb}` ready.", 'green');

        $this->call('migrate');
        $this->call('db:seed', ['DatabaseSeeder']);

        CLI::write('OUTPLAY platform setup complete!', 'green');
    }
}

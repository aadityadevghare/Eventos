<?php

namespace App\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;

class SetupController extends BaseController
{
    public function index()
    {
        $status = $this->checkEnvironment();
        if (ENVIRONMENT === 'production' || ((int) ($status['users_count'] ?? 0)) > 0) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->publicTemplate('public/setup', [
            'pageTitle'  => 'Platform Setup — OUTPLAY',
            'metaRobots' => 'noindex, nofollow, noarchive',
            'status'     => $status,
        ]);
    }

    public function run()
    {
        $status = $this->checkEnvironment();
        if (ENVIRONMENT !== 'development' || ((int) ($status['users_count'] ?? 0)) > 0) {
            throw PageNotFoundException::forPageNotFound();
        }

        $cfg  = config('Database')->default;
        $host = $cfg['hostname'] ?: '127.0.0.1';
        $port = (int) ($cfg['port'] ?: 3306);
        $user = $cfg['username'] ?: 'root';
        $pass = $cfg['password'] ?? '';
        $dbName = $cfg['database'] ?: 'drishya_events';

        mysqli_report(MYSQLI_REPORT_OFF);
        $conn = @new \mysqli($host, $user, $pass, '', $port);
        if ($conn->connect_errno) {
            return redirect()->to(base_url('setup'))->with(
                'error',
                'Cannot connect to MySQL at ' . $host . ':' . $port . ' (' . $conn->connect_error . '). Please open XAMPP Manager and start MySQL Database first.'
            );
        }

        $safeDb = preg_replace('/[^a-zA-Z0-9_]/', '', $dbName);
        $conn->query("CREATE DATABASE IF NOT EXISTS `{$safeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $conn->close();

        try {
            $migrate = \Config\Services::migrations();
            $migrate->latest();

            $seeder = Database::seeder();
            $seeder->call('DatabaseSeeder');
        } catch (\Throwable $e) {
            return redirect()->to(base_url('setup'))->with('error', 'Setup error: ' . $e->getMessage());
        }

        return redirect()->to(base_url('login'))->with('success', 'Database migrated & seeded successfully! You can now sign in with any demo role.');
    }

    protected function checkEnvironment(): array
    {
        $cfg    = config('Database')->default;
        $host   = $cfg['hostname'] ?: '127.0.0.1';
        $port   = (int) ($cfg['port'] ?: 3306);
        $user   = $cfg['username'] ?: 'root';
        $pass   = $cfg['password'] ?? '';
        $dbName = $cfg['database'] ?: 'drishya_events';

        $mysqlUp     = false;
        $mysqlError  = '';
        $dbExists    = false;
        $tablesCount = 0;
        $usersCount  = 0;

        mysqli_report(MYSQLI_REPORT_OFF);
        $conn = @new \mysqli($host, $user, $pass, '', $port);
        if ($conn->connect_errno) {
            $mysqlError = $conn->connect_error;
        } else {
            $mysqlUp = true;
            $safeDb  = $conn->real_escape_string($dbName);
            $res     = $conn->query("SHOW DATABASES LIKE '{$safeDb}'");
            if ($res && $res->num_rows > 0) {
                $dbExists = true;
                $conn->select_db($dbName);
                $tRes = $conn->query('SHOW TABLES');
                $tablesCount = $tRes ? $tRes->num_rows : 0;
                if ($tablesCount > 0) {
                    $uRes = @$conn->query('SELECT COUNT(*) AS c FROM users');
                    if ($uRes) {
                        $row = $uRes->fetch_assoc();
                        $usersCount = (int) ($row['c'] ?? 0);
                    }
                }
            }
            $conn->close();
        }

        return [
            'php_version'     => PHP_VERSION,
            'writable_ok'     => is_writable(WRITEPATH),
            'uploads_ok'      => is_writable(FCPATH . 'uploads'),
            'gd_ok'           => extension_loaded('gd'),
            'mysqli_ok'       => extension_loaded('mysqli'),
            'mysql_up'        => $mysqlUp,
            'mysql_error'     => $mysqlError,
            'db_name'         => $dbName,
            'db_exists'       => $dbExists,
            'tables_count'    => $tablesCount,
            'users_count'     => $usersCount,
            'host'            => $host,
            'port'            => $port,
        ];
    }
}

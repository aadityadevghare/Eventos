<?php

namespace Tests\Unit;

use App\Services\ChatPermissionService;
use App\Services\DatabaseQueryService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * Unit tests for RBAC data scoping, sensitive column blocking, and NL-to-SQL firewall rules.
 */
final class SecurityAndRbacUnitTest extends CIUnitTestCase
{
    public function testBlockedColumnsAndRoleCapabilityMatrix(): void
    {
        $perm    = new ChatPermissionService();
        $blocked = $perm->getBlockedColumns();

        foreach (['password_hash', 'smtp_pass', 'email_otp_hash', 'verification_token', 'qr_token', 'file_path'] as $col) {
            $this->assertContains($col, $blocked);
        }

        $guest     = ['logged_in' => false, 'user_id' => 0, 'role' => 'guest', 'college_id' => null];
        $student   = ['logged_in' => true, 'user_id' => 55, 'role' => 'student', 'college_id' => 1];
        $teacher   = ['logged_in' => true, 'user_id' => 22, 'role' => 'teacher', 'college_id' => 1];
        $president = ['logged_in' => true, 'user_id' => 12, 'role' => 'college_president', 'college_id' => 7];
        $admin     = ['logged_in' => true, 'user_id' => 1, 'role' => 'super_admin', 'college_id' => null];

        $this->assertFalse($perm->canGenerateReportType($guest, 'events'));
        $this->assertFalse($perm->canGenerateReportType($student, 'events'));
        $this->assertTrue($perm->canGenerateReportType($teacher, 'events'));
        $this->assertTrue($perm->canGenerateReportType($president, 'events'));
        $this->assertTrue($perm->canGenerateReportType($admin, 'events'));

        $this->assertFalse($perm->canGenerateImages($guest));
        $this->assertFalse($perm->canGenerateImages($student));
        $this->assertTrue($perm->canGenerateImages($teacher));
        $this->assertTrue($perm->canGenerateImages($president));
        $this->assertTrue($perm->canGenerateImages($admin));

        $presFilter = $perm->getAuthorizedEventsFilter($president, 'ev');
        $this->assertSame('ev.deleted_at IS NULL AND ev.college_id = ?', $presFilter['where']);
        $this->assertSame([7], $presFilter['bindings']);

        $guestPolicies = $perm->getScopedTablePolicies($guest);
        $this->assertArrayHasKey('events', $guestPolicies);
        $this->assertArrayNotHasKey('users', $guestPolicies);
        $this->assertArrayNotHasKey('event_expenses', $guestPolicies);
        $this->assertArrayNotHasKey('audit_logs', $guestPolicies);
    }

    public function testSqlFirewallBlocksDangerousAndUnauthorizedQueries(): void
    {
        try {
            $db = Database::connect('default');
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $svc     = new DatabaseQueryService($db, new ChatPermissionService());
        $guest   = ['logged_in' => false, 'user_id' => 0, 'role' => 'guest', 'college_id' => null];
        $student = ['logged_in' => true, 'user_id' => 999999, 'role' => 'student', 'college_id' => 1];
        $admin   = ['logged_in' => true, 'user_id' => 1, 'role' => 'super_admin', 'college_id' => null];

        $blockedSql = [
            '',
            'SELECT * FROM events -- comment',
            'SELECT * FROM events /* inline comment */',
            'SELECT * FROM events # hash comment',
            'SELECT * FROM events; DROP TABLE users',
            'DELETE FROM events WHERE id = 1',
            'UPDATE users SET is_active = 0',
            'SELECT password_hash FROM users',
            'SELECT smtp_pass FROM system_settings',
            'SELECT table_name FROM information_schema.tables',
            'SELECT id FROM events WHERE id = ?',
        ];

        foreach ($blockedSql as $sql) {
            $res = $svc->executeAuthorizedSelect($sql, $admin);
            $this->assertFalse($res['ok'], "Admin query should be blocked: {$sql}");
        }

        // Guest/student isolation checks
        $guestUsers = $svc->executeAuthorizedSelect('SELECT id, name FROM users', $guest);
        $this->assertFalse($guestUsers['ok']);
        $this->assertTrue($guestUsers['unauthorized'] ?? false);

        $studentExpenses = $svc->executeAuthorizedSelect('SELECT title, amount FROM event_expenses', $student);
        $this->assertFalse($studentExpenses['ok']);
        $this->assertTrue($studentExpenses['unauthorized'] ?? false);

        // Comma-join bypass attempt on allowed table must be rejected
        $commaBypass = $svc->executeAuthorizedSelect('SELECT e.id FROM events e, users u', $guest);
        $this->assertFalse($commaBypass['ok']);

        // Valid parameterized read-only SELECT succeeds for guest on events
        $validGuest = $svc->executeAuthorizedSelect('SELECT id, title, status FROM events ORDER BY id DESC', $guest);
        $this->assertTrue($validGuest['ok'], $validGuest['error'] ?? '');
        $this->assertIsArray($validGuest['rows']);
    }
}

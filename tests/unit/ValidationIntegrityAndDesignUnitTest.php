<?php

namespace Tests\Unit;

use App\Services\AuthService;
use App\Services\EmailValidationService;
use App\Services\EventDesignService;
use App\Services\OfflineImportService;
use App\Services\SubmissionIntegrityService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Unit tests for EmailValidationService, SubmissionIntegrityService,
 * OfflineImportService, EventDesignService, and AuthService helpers.
 */
final class ValidationIntegrityAndDesignUnitTest extends CIUnitTestCase
{
    public function testEmailValidationRulesBlockInvalidTypoAndDisposableDomains(): void
    {
        $svc = new EmailValidationService();

        $this->assertFalse($svc->validate('', false)['ok']);
        $this->assertFalse($svc->validate('not-an-email', false)['ok']);
        $this->assertFalse($svc->validate('bad..user@gmail.com', false)['ok']);
        $this->assertFalse($svc->validate('.leading@gmail.com', false)['ok']);
        $this->assertFalse($svc->validate(str_repeat('a', 145) . '@gmail.com', false)['ok']);

        // Placeholder local usernames blocked on consumer domains
        $this->assertFalse($svc->validate('fake@company.com', false)['ok']);
        $this->assertFalse($svc->validate('qwerty@company.com', false)['ok']);

        // Typo domain suggestions
        $typo = $svc->validate('student@gamil.com', false);
        $this->assertFalse($typo['ok']);
        $this->assertSame('student@gmail.com', $typo['suggestion'] ?? null);

        $typoYahoo = $svc->validate('student@yaho.com', false);
        $this->assertFalse($typoYahoo['ok']);
        $this->assertSame('student@yahoo.com', $typoYahoo['suggestion'] ?? null);

        // Disposable domain check
        $this->assertFalse($svc->validate('anyone@mailinator.com', false)['ok']);
        $this->assertFalse($svc->validate('anyone@yopmail.com', false)['ok']);

        // Valid real-syntax address passes structural validation
        $valid = $svc->validate('Aaditya.Student@gmail.com', false);
        $this->assertTrue($valid['ok']);
        $this->assertSame('aaditya.student@gmail.com', $valid['email']);
    }

    public function testSubmissionRepoUrlNormalization(): void
    {
        $svc = new SubmissionIntegrityService();

        $this->assertSame('github.com/aaditya/outplay', $svc->normalizeRepoUrl('https://github.com/aaditya/outplay.git/'));
        $this->assertSame('github.com/aaditya/outplay', $svc->normalizeRepoUrl('  http://www.github.com/Aaditya/Outplay  '));
        $this->assertSame('', $svc->normalizeRepoUrl('   '));
    }

    public function testOfflineImportCsvAndTsvParsingWithBomAndBlanks(): void
    {
        $svc = new OfflineImportService();

        $empty = $svc->parseSpreadsheetInput(null, "   \n  ");
        $this->assertFalse($empty['ok']);

        $csv = "\xEF\xBB\xBFFull Name,Email,College Name,Team Name\n"
            . "Riya Sharma,riya@gmail.com,COEP Tech,Team Nova\n"
            . "   , , , \n"
            . "Arjun Patel,arjun@gmail.com,VJTI Mumbai,Team Nova\n";
        $res = $svc->parseSpreadsheetInput(null, $csv);
        $this->assertTrue($res['ok']);
        $this->assertSame(['full_name', 'email', 'college_name', 'team_name'], $res['headers']);
        $this->assertCount(2, $res['rows']);
        $this->assertSame('Riya Sharma', $res['rows'][0]['full_name']);

        $tsv = "Name\tEmail\tPost\nSonal Tripathi\tsonal@gmail.com\tDesign Head\n";
        $resTsv = $svc->parseSpreadsheetInput(null, $tsv);
        $this->assertTrue($resTsv['ok']);
        $this->assertCount(1, $resTsv['rows']);
        $this->assertSame('Design Head', $resTsv['rows'][0]['post']);
    }

    public function testEventDesignServiceGeneratesSafeEscapedSvgConcepts(): void
    {
        $svc      = new EventDesignService(false);
        $concepts = $svc->generateEventDesignConcepts('Hackathon Poster <script>alert(1)</script>');

        $this->assertCount(3, $concepts);
        foreach ($concepts as $card) {
            $this->assertSame('svg', $card['format']);
            $this->assertStringStartsWith('data:image/svg+xml;base64,', $card['url']);
            $decodedSvg = base64_decode(substr($card['url'], strlen('data:image/svg+xml;base64,')));
            $this->assertIsString($decodedSvg);
            $this->assertStringContainsString('<svg', $decodedSvg);
            $this->assertStringNotContainsString('<script>', $decodedSvg);
        }
    }

    public function testAuthRoleHomeUrlsAndInactivityTimeout(): void
    {
        $auth = new AuthService();

        $this->assertSame(base_url('admin/dashboard'), $auth->roleHomeUrl('super_admin'));
        $this->assertSame(base_url('president/dashboard'), $auth->roleHomeUrl('college_president'));
        $this->assertSame(base_url('teacher/dashboard'), $auth->roleHomeUrl('teacher'));
        $this->assertSame(base_url('judge/dashboard'), $auth->roleHomeUrl('judge'));
        $this->assertSame(base_url('student/dashboard'), $auth->roleHomeUrl('student'));
        $this->assertSame(base_url('passes/scanner'), $auth->roleHomeUrl('verifier'));
        $this->assertSame(base_url('login'), $auth->roleHomeUrl('unknown_role'));

        // Simulate expired inactivity timestamp (older than 30 min window)
        session()->set([
            'auth_logged_in'     => true,
            'auth_user_id'       => 999999,
            'auth_role'          => 'student',
            'auth_last_activity' => time() - 7200,
        ]);

        $check = $auth->validateActiveSession();
        $this->assertFalse($check['valid']);
        $this->assertSame('timeout', $check['reason']);
        $this->assertFalse((bool) session()->get('auth_logged_in'));
    }
}

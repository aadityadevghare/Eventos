<?php

namespace Tests\Unit;

use App\Models\CertificateModel;
use App\Services\AIProviderService;
use App\Services\CustomReportService;
use App\Services\FileUploadService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

require_once APPPATH . 'Helpers/app_helper.php';

/**
 * Unit tests for core OUTPLAY helpers, upload cleanup, certificate layout,
 * custom report parsing, and multi-language TTS mapping.
 */
final class CoreServicesUnitTest extends CIUnitTestCase
{
    public function testFormattingAndBadgeHelpers(): void
    {
        $this->assertSame('₹1,250.50', format_money(1250.5));
        $this->assertSame('₹0.00', format_money('0'));

        $this->assertSame('—', format_ist(null));
        $this->assertSame('—', format_ist('0000-00-00 00:00:00'));
        $this->assertSame('28 Dec 2026, 10:30:00 AM IST', format_ist('2026-12-28 10:30:00'));
        $this->assertSame('28 Dec 2026', format_ist('2026-12-28 10:30:00', 'd M Y', false));

        $this->assertSame('—', time_ago(null));
        $this->assertStringContainsString('Evaluation', status_badge('evaluation'));
        $this->assertStringContainsString('bg-purple-soft', status_badge('evaluation'));
        $this->assertStringContainsString('&lt;script&gt;', status_badge('<script>'));
    }

    public function testFileUploadServiceDeletePublicPrivateAndTraversalGuards(): void
    {
        try {
            $db = Database::connect('default');
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $svc = new FileUploadService($db);

        // Public cleanup removes both FCPATH and ROOTPATH/uploads mirrors
        $relPub  = 'uploads/banners/_unit_test_' . bin2hex(random_bytes(4)) . '.png';
        $fcFile  = rtrim(FCPATH, '/\\') . DIRECTORY_SEPARATOR . $relPub;
        $rtFile  = rtrim(ROOTPATH, '/\\') . DIRECTORY_SEPARATOR . $relPub;
        $pubFile = rtrim(ROOTPATH, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . $relPub;

        foreach ([$fcFile, $rtFile, $pubFile] as $p) {
            if (! is_dir(dirname($p))) {
                @mkdir(dirname($p), 0775, true);
            }
            file_put_contents($p, 'test-image-bytes');
        }

        $svc->deletePublic($relPub);
        $this->assertFileDoesNotExist($fcFile);
        $this->assertFileDoesNotExist($rtFile);
        $this->assertFileDoesNotExist($pubFile);

        // Private cleanup removes files under WRITEPATH/uploads
        $relPriv  = 'kyc/_unit_test_' . bin2hex(random_bytes(4)) . '.pdf';
        $privPath = rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $relPriv;
        if (! is_dir(dirname($privPath))) {
            @mkdir(dirname($privPath), 0775, true);
        }
        file_put_contents($privPath, '%PDF-1.4 test');
        $this->assertFileExists($privPath);

        $svc->deletePrivate($relPriv);
        $this->assertFileDoesNotExist($privPath);

        // Traversal & non-upload path guards must leave sensitive files untouched
        $svc->deletePublic('../.env');
        $svc->deletePrivate('../../.env');
        $svc->deletePublic('app/Config/App.php');
        $this->assertFileExists(ROOTPATH . '.env');
        $this->assertFileExists(APPPATH . 'Config/App.php');
    }

    public function testCertificateLayoutDefaultsAndSanitization(): void
    {
        $noBg = CertificateModel::defaultLayoutConfig(false);
        $withBg = CertificateModel::defaultLayoutConfig(true);

        $this->assertTrue($noBg['show_brand']);
        $this->assertTrue($noBg['show_header']);
        $this->assertFalse($withBg['show_brand']);
        $this->assertFalse($withBg['show_header']);
        $this->assertTrue($withBg['show_body']);
        $this->assertTrue($withBg['show_qr']);

        $sanitized = CertificateModel::sanitizeLayoutConfig([
            'body_box' => [
                'x'           => -25,
                'y'           => 250,
                'w'           => 5,
                'font_size'   => 999,
                'line_height' => 9.9,
                'align'       => 'justify',
                'font_family' => 'EvilScriptFont',
                'font_weight' => 'bold',
                'font_style'  => 'italic',
            ],
            'qr_box' => [
                'size' => 10,
            ],
        ], true);

        $this->assertSame(0.0, $sanitized['body_box']['x']);
        $this->assertSame(92.0, $sanitized['body_box']['y']);
        $this->assertSame(15.0, $sanitized['body_box']['w']);
        $this->assertSame(36, $sanitized['body_box']['font_size']);
        $this->assertSame(2.5, $sanitized['body_box']['line_height']);
        $this->assertSame('justify', $sanitized['body_box']['align']);
        $this->assertSame('DejaVu Sans', $sanitized['body_box']['font_family']);
        $this->assertSame('bold', $sanitized['body_box']['font_weight']);
        $this->assertSame('italic', $sanitized['body_box']['font_style']);
        $this->assertSame(40, $sanitized['qr_box']['size']);
    }

    public function testCustomReportHeadingMappingAndParsing(): void
    {
        $this->assertSame('{{event_objective}}', CustomReportService::mapHeadingToToken('1. Objective & Scope'));
        $this->assertSame('{{core_committee_table}}', CustomReportService::mapHeadingToToken('Organizing Core Committee'));
        $this->assertSame('{{core_tasks_summary}}', CustomReportService::mapHeadingToToken('Core Planning Work & Deadlines'));
        $this->assertSame('{{lab_allocations_table}}', CustomReportService::mapHeadingToToken('Venue & Lab Allocations'));
        $this->assertSame('{{judge_panel_table}}', CustomReportService::mapHeadingToToken('Jury & Evaluation Panel'));
        $this->assertSame('{{winners_table}}', CustomReportService::mapHeadingToToken('Winners & Merit List'));
        $this->assertSame('{{expense_summary}}', CustomReportService::mapHeadingToToken('Budget & Financial Summary'));
        $this->assertSame('{{event_photos_gallery}}', CustomReportService::mapHeadingToToken('Event Photographs'));
        $this->assertSame('{{supporting_documents}}', CustomReportService::mapHeadingToToken('Supporting Documents & Circulars'));
        $this->assertSame('{{event_outcomes}}', CustomReportService::mapHeadingToToken('Outcomes & Remarks'));

        $tmp = tempnam(sys_get_temp_dir(), 'rpt_unit_');
        file_put_contents($tmp, "Annual Tech Fest Report\n1. Objective\n2. Winners & Highlights\n3. Conclusion & Outcomes\n");
        $parsed = (new CustomReportService())->parseUploadedExample($tmp, 'college_template.txt');
        @unlink($tmp);

        $this->assertTrue($parsed['ok']);
        $this->assertStringContainsString('{{event_objective}}', $parsed['body_template']);
        $this->assertStringContainsString('{{winners_table}}', $parsed['body_template']);
        $this->assertStringContainsString('{{event_photos_gallery}}', $parsed['body_template']);
        $this->assertStringContainsString('{{supporting_documents}}', $parsed['body_template']);
    }

    public function testAIProviderSpeechLanguageResolution(): void
    {
        $ai = new AIProviderService(['provider' => 'gemini', 'gemini_key' => 'unit-test-key']);
        $this->assertTrue($ai->isAudioTtsAvailable());

        $emptyTts = $ai->synthesizeSpeech('', 'gu-IN');
        $this->assertFalse($emptyTts['ok']);

        $resolve = new \ReflectionMethod($ai, 'resolveGoogleTtsLang');
        $resolve->setAccessible(true);

        $this->assertSame('gu', $resolve->invoke($ai, 'નમસ્તે', 'auto'));
        $this->assertSame('mr', $resolve->invoke($ai, 'नमस्कार तुमची माहिती येथे आहे', 'mr-IN'));
        $this->assertSame('hi', $resolve->invoke($ai, 'नमस्ते आपकी सहायता के लिए तैयार हूँ', 'auto'));
        $this->assertSame('ta', $resolve->invoke($ai, 'வணக்கம்', 'auto'));
        $this->assertSame('bn', $resolve->invoke($ai, 'নমস্কার', 'auto'));
        $this->assertSame('ja', $resolve->invoke($ai, 'こんにちは', 'auto'));
        $this->assertSame('en-in', $resolve->invoke($ai, 'Welcome to OUTPLAY', 'en-IN'));
    }
}

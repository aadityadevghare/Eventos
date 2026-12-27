<?php

namespace Tests\Feature;

use App\Services\NotificationService;
use App\Services\PermissionService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/**
 * End-to-End Test for the Upgraded Certification Studio:
 * Roster Upload & Login Sync -> Final Design Update -> Mail Info Draft (.txt) ->
 * Generate Pending-Approval Certificates (Hidden from Portal/Verify) ->
 * Approve All & Send (Student Web Login + Personal Email with PDF Attachment + Public Verify).
 */
class CertificateStudioWorkflowTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testFullCertificateRosterDesignDraftGenerateApproveAndDispatch(): void
    {
        $origEnvDb    = $_ENV['database.tests.database'] ?? null;
        $origServerDb = $_SERVER['database.tests.database'] ?? null;
        $_ENV['database.tests.database']    = 'drishya_events';
        $_SERVER['database.tests.database'] = 'drishya_events';
        \CodeIgniter\Config\Factories::reset('config');
        $ref = new \ReflectionProperty(Database::class, 'instances');
        $ref->setAccessible(true);
        $instances = $ref->getValue();
        unset($instances['tests']);
        $ref->setValue(null, $instances);

        try {
            $db = Database::connect('default');
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $suffix = (string) time() . '_' . random_int(100, 999);
        $now    = date('Y-m-d H:i:s');

        $rolesByName = [];
        foreach ($db->table('roles')->select('id, name')->get()->getResultArray() as $r) {
            $rolesByName[$r['name']] = (int) $r['id'];
        }

        $created = ['colleges' => [], 'users' => [], 'events' => [], 'templates' => [], 'pdfs' => [], 'assets' => []];
        $sentEmails = [];
        NotificationService::$testEmailTransport = static function (array $payload) use (&$sentEmails): array {
            $sentEmails[] = $payload;
            return ['ok' => true, 'status' => 'sent', 'error' => null];
        };

        try {
            $db->table('colleges')->insert([
                'name'       => "Cert Studio College {$suffix}",
                'code'       => "CSC{$suffix}",
                'is_active'  => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $collegeId = (int) $db->insertID();
            $created['colleges'][] = $collegeId;

            $insertUser = static function (string $roleName, string $name, string $tag) use ($db, $rolesByName, $collegeId, $suffix, $now, &$created): array {
                $email = "cert_{$tag}_{$suffix}@example.test";
                $db->table('users')->insert([
                    'role_id'           => $rolesByName[$roleName],
                    'college_id'        => $collegeId,
                    'name'              => $name,
                    'username'          => "cert_{$tag}_{$suffix}",
                    'email'             => $email,
                    'email_verified_at' => $now,
                    'password_hash'     => password_hash('SecretPass123!', PASSWORD_BCRYPT),
                    'is_active'         => 1,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]);
                $id = (int) $db->insertID();
                $created['users'][] = $id;
                return ['id' => $id, 'name' => $name, 'email' => $email];
            };

            $teacher = $insertUser('teacher', "Teacher Cert {$suffix}", 'tch');
            $student = $insertUser('student', "Priya Patil {$suffix}", 'stu');
            (new PermissionService($db))->clearCache();

            $db->table('events')->insert([
                'college_id'            => $collegeId,
                'created_by'            => $teacher['id'],
                'title'                 => "Cert Fest {$suffix}",
                'slug'                  => "cert-fest-{$suffix}",
                'description'           => 'Certificate test event',
                'venue'                 => 'Main Auditorium',
                'start_date'            => date('Y-m-d H:i:s', strtotime('+1 day')),
                'end_date'              => date('Y-m-d H:i:s', strtotime('+2 days')),
                'registration_start'    => date('Y-m-d H:i:s', strtotime('-1 day')),
                'registration_deadline' => date('Y-m-d H:i:s', strtotime('+1 day')),
                'is_team_event'         => 1,
                'max_team_size'         => 3,
                'total_rounds'          => 1,
                'status'                => 'results_published',
                'marks_revealed'        => 1,
                'created_at'            => $now,
                'updated_at'            => $now,
            ]);
            $eventId = (int) $db->insertID();
            $created['events'][] = $eventId;

            $teacherSess = [
                'auth_logged_in'     => true,
                'auth_user_id'       => $teacher['id'],
                'auth_role'          => 'teacher',
                'auth_role_display'  => 'Teacher / Coordinator',
                'auth_college_id'    => $collegeId,
                'auth_name'          => $teacher['name'],
                'auth_email'         => $teacher['email'],
                'auth_last_activity' => time(),
            ];
            $studentSess = [
                'auth_logged_in'     => true,
                'auth_user_id'       => $student['id'],
                'auth_role'          => 'student',
                'auth_role_display'  => 'Student / Participant',
                'auth_college_id'    => $collegeId,
                'auth_name'          => $student['name'],
                'auth_email'         => $student['email'],
                'auth_last_activity' => time(),
            ];

            // 1. Create custom final design template with custom {{department}} & {{roll_no}} fields
            $tplResp = $this->withSession($teacherSess)->post('certificates/template/store', [
                csrf_token()         => csrf_hash(),
                'event_id'           => $eventId,
                'title'              => "Gold Honor {$suffix}",
                'category'           => 'first_place',
                'header_text'        => '',
                'body_template'      => 'Proudly presented to {{holder_name}} ({{Roll_No}}, {{Department}}) from {{college_name}} for {{achievement_title}} at {{event_name}}.',
                'signatory_name'     => '',
                'signatory_title'    => '',
                'primary_color'      => '#0f172a',
                'accent_color'       => '#dc2626',
                'layout_config_json' => json_encode([
                    'show_brand'          => false,
                    'show_header'         => false,
                    'show_subtitle'       => false,
                    'show_holder_heading' => false,
                    'show_signatory'      => false,
                    'show_body'           => true,
                    'show_qr'             => true,
                    'body_box'            => [
                        'x'              => 11,
                        'y'              => 52,
                        'w'              => 78,
                        'font_size'      => 15,
                        'line_height'    => 1.8,
                        'align'          => 'justify',
                        'font_family'    => 'DejaVu Serif',
                        'font_weight'    => 'bold',
                        'font_style'     => 'italic',
                        'highlight_vars' => false,
                    ],
                    'qr_box'              => ['x' => 86, 'y' => 74, 'size' => 68],
                ]),
            ]);
            $tplResp->assertRedirect();
            $tplRow = $db->table('certificate_templates')->where('title', "Gold Honor {$suffix}")->get()->getRowArray();
            $this->assertNotNull($tplRow);
            $savedLayout = json_decode((string) ($tplRow['layout_config_json'] ?? ''), true);
            $this->assertSame(11.0, (float) ($savedLayout['body_box']['x'] ?? 0));
            $this->assertSame(52.0, (float) ($savedLayout['body_box']['y'] ?? 0));
            $this->assertSame('justify', $savedLayout['body_box']['align'] ?? '');
            $this->assertSame(1.8, (float) ($savedLayout['body_box']['line_height'] ?? 0));
            $this->assertSame('DejaVu Serif', $savedLayout['body_box']['font_family'] ?? '');
            $this->assertSame('bold', $savedLayout['body_box']['font_weight'] ?? '');
            $this->assertSame('italic', $savedLayout['body_box']['font_style'] ?? '');
            $this->assertFalse((bool) ($savedLayout['body_box']['highlight_vars'] ?? true));
            $this->assertFalse((bool) ($savedLayout['show_header'] ?? true));
            $created['templates'][] = (int) $tplRow['id'];

            // Save a real PNG background image & verify template preview + next_tab redirect
            $bgDir = FCPATH . 'uploads/templates';
            if (!is_dir($bgDir)) {
                mkdir($bgDir, 0775, true);
            }
            $bgRel = "uploads/templates/test_bg_{$suffix}.png";
            $bgAbs = FCPATH . $bgRel;
            $img = imagecreatetruecolor(240, 160);
            $bgCol = imagecolorallocate($img, 245, 245, 250);
            imagefill($img, 0, 0, $bgCol);
            imagepng($img, $bgAbs);
            imagedestroy($img);
            $created['assets'][] = $bgAbs;

            $updNextResp = $this->withSession($teacherSess)->post("certificates/template/update/{$tplRow['id']}", [
                csrf_token()         => csrf_hash(),
                'event_id'           => $eventId,
                'title'              => "Gold Honor {$suffix}",
                'category'           => 'first_place',
                'header_text'        => '',
                'body_template'      => 'Proudly presented to {{holder_name}} ({{Roll_No}}, {{Department}}) from {{college_name}} for {{achievement_title}} at {{event_name}}.',
                'primary_color'      => '#0f172a',
                'accent_color'       => '#dc2626',
                'next_tab'           => 'roster',
                'layout_config_json' => json_encode($savedLayout),
            ]);
            $updNextResp->assertRedirect();
            $this->assertStringContainsString('tab=roster', (string) $updNextResp->getRedirectUrl());

            $db->table('certificate_templates')->where('id', (int) $tplRow['id'])->update([
                'background_path' => $bgRel,
                'updated_at'      => date('Y-m-d H:i:s'),
            ]);

            $previewResp = $this->withSession($teacherSess)->get("certificates/template/preview/{$tplRow['id']}?event_id={$eventId}");
            $previewResp->assertOK();
            $previewHtml = $previewResp->getBody();
            $this->assertStringContainsString('class="bg-layer"', $previewHtml);
            $this->assertStringContainsString('data:image/png;base64,', $previewHtml);
            $this->assertStringContainsString('text-align: justify', $previewHtml);
            $this->assertStringContainsString('DejaVu Serif', $previewHtml);
            $this->assertStringContainsString('line-height: 1.8', $previewHtml);
            $this->assertStringContainsString('font-weight: bold', $previewHtml);
            $this->assertStringContainsString('font-style: italic', $previewHtml);

            // Verify sample CSV headings dynamically derive from the design placeholders
            $sampleCsv = $this->withSession($teacherSess)->get('certificates/roster/sample-csv');
            $sampleCsv->assertOK();
            $this->assertStringContainsString('department', $sampleCsv->getBody());
            $this->assertStringContainsString('roll_no', $sampleCsv->getBody());

            // 2. Import arbitrary custom CSV headings directly (not fixed headers)
            $extEmail = "ext_guest_{$suffix}@example.test";
            $bulkData = "Student Name, Email Address, College, Department, Roll No, Award\n"
                . "{$student['name']}, {$student['email']}, Cert Studio College {$suffix}, Computer Engineering, CE-101, First Place Winner\n"
                . "Rohan Deshmukh, {$extEmail}, VJTI Mumbai, IT Dept, IT-202, Participation";

            $impResp = $this->withSession($teacherSess)->post("certificates/roster/import/{$eventId}", [
                csrf_token() => csrf_hash(),
                'bulk_text'  => $bulkData,
            ]);
            $impResp->assertRedirect();
            $this->assertSame(2, $db->table('certificate_participants')->where('event_id', $eventId)->countAllResults());

            // 3. Save custom mail draft using custom CSV fields & export .txt
            $draftResp = $this->withSession($teacherSess)->post("certificates/mail-draft/save/{$eventId}", [
                csrf_token()     => csrf_hash(),
                'subject'        => 'Official Cert for {{participant_name}} - {{event_name}}',
                'body_text'      => "Hello {{participant_name}} ({{Roll_No}} - {{Department}}),\nYour {{achievement_title}} certificate ({{certificate_uid}}) is attached.\nVerify: {{verify_url}}",
                'attach_pdf'     => '1',
                'deliver_portal' => '1',
            ]);
            $draftResp->assertRedirect();

            $txtDownload = $this->withSession($teacherSess)->get("certificates/mail-draft/export/{$eventId}");
            $txtDownload->assertOK();
            $this->assertStringContainsString('Official Cert for {{participant_name}}', $txtDownload->getBody());

            // 4. Generate certificates in pending_approval mode (NOT yet sent to portal/email)
            $genResp = $this->withSession($teacherSess)->post("certificates/generate/{$eventId}", [
                csrf_token()      => csrf_hash(),
                'template_id'     => $tplRow['id'],
                'generation_mode' => 'pending_approval',
            ]);
            $genResp->assertRedirect();

            $genCerts = $db->table('certificates')->where('event_id', $eventId)->get()->getResultArray();
            $this->assertCount(2, $genCerts);
            foreach ($genCerts as $gc) {
                $this->assertSame('pending_approval', $gc['approval_status']);
                $this->assertSame(0, (int) $gc['dispatched_to_portal']);
                $this->assertSame('pending', $gc['email_status']);
                $this->assertNotEmpty($gc['pdf_path']);
                $pdfAbs = WRITEPATH . ltrim((string) $gc['pdf_path'], '/');
                $this->assertFileExists($pdfAbs);
                $created['pdfs'][] = $pdfAbs;
            }
            $this->assertCount(0, $sentEmails);

            // Verify regenerateDraftPdfs re-renders active background + typography cleanly into all PDFs
            $regenResp = $this->withSession($teacherSess)->post("certificates/regenerate/{$eventId}", [
                csrf_token() => csrf_hash(),
            ]);
            $regenResp->assertRedirect();
            foreach ($genCerts as $gc) {
                $pdfAbs = WRITEPATH . ltrim((string) $gc['pdf_path'], '/');
                $this->assertFileExists($pdfAbs);
                $this->assertStringStartsWith('%PDF-', (string) file_get_contents($pdfAbs));
                $this->assertGreaterThan(5000, filesize($pdfAbs));
            }

            // Student web login must NOT see unapproved draft certificates yet
            $preStud = $this->withSession($studentSess)->get('student/certificates');
            $preStud->assertOK();
            $preStud->assertDontSee($genCerts[0]['certificate_uid']);

            // 5. Approve All & Send -> delivers to student web login AND sends personal emails with PDF attached
            $appResp = $this->withSession($teacherSess)->post("certificates/approve-send/{$eventId}", [
                csrf_token() => csrf_hash(),
            ]);
            $appResp->assertRedirect();

            $this->assertCount(2, $sentEmails);
            foreach ($sentEmails as $mail) {
                $this->assertStringContainsString('Official Cert for', $mail['subject']);
                $this->assertNotEmpty($mail['attachment_path']);
                $this->assertFileExists($mail['attachment_path']);
                $this->assertStringStartsWith('%PDF-', (string) file_get_contents($mail['attachment_path']));
            }

            $postCerts = $db->table('certificates')->where('event_id', $eventId)->get()->getResultArray();
            $studentCert = null;
            foreach ($postCerts as $pc) {
                $this->assertSame('approved', $pc['approval_status']);
                $this->assertSame(1, (int) $pc['dispatched_to_portal']);
                $this->assertSame('sent', $pc['email_status']);
                if (strtolower((string) $pc['recipient_email']) === strtolower($student['email'])) {
                    $studentCert = $pc;
                }
            }
            $this->assertNotNull($studentCert);

            // Student web login NOW shows the approved certificate & public QR verification returns VALID
            $postStud = $this->withSession($studentSess)->get('student/certificates');
            $postStud->assertOK();
            $postStud->assertSee($studentCert['certificate_uid']);

            $verifyPage = $this->get('verify-certificate?uid=' . urlencode($studentCert['certificate_uid']));
            $verifyPage->assertOK();
            $verifyPage->assertSee('VALID CERTIFICATE');
            $verifyPage->assertSee($student['name']);
        } finally {
            NotificationService::$testEmailTransport = null;
            foreach ($created['pdfs'] as $p) {
                if (is_file($p)) {
                    @unlink($p);
                }
            }
            foreach ($created['assets'] as $a) {
                if (is_file($a)) {
                    @unlink($a);
                }
            }
            if ($created['events'] !== []) {
                $db->table('certificate_verification_logs')->whereIn('certificate_id', function ($b) use ($created) {
                    return $b->select('id')->from('certificates')->whereIn('event_id', $created['events']);
                })->delete();
                $db->table('certificates')->whereIn('event_id', $created['events'])->delete();
                $db->table('certificate_participants')->whereIn('event_id', $created['events'])->delete();
                $db->table('certificate_mail_drafts')->whereIn('event_id', $created['events'])->delete();
                $db->table('notifications')->whereIn('event_id', $created['events'])->delete();
                $db->table('events')->whereIn('id', $created['events'])->delete();
            }
            if ($created['templates'] !== []) {
                $db->table('certificate_templates')->whereIn('id', $created['templates'])->delete();
            }
            if ($created['users'] !== []) {
                $db->table('notification_delivery_logs')->whereIn('user_id', $created['users'])->delete();
                $db->table('audit_logs')->whereIn('user_id', $created['users'])->delete();
                $db->table('users')->whereIn('id', $created['users'])->delete();
            }
            if ($created['colleges'] !== []) {
                $db->table('colleges')->whereIn('id', $created['colleges'])->delete();
            }
            if ($origEnvDb !== null) {
                $_ENV['database.tests.database'] = $origEnvDb;
            }
            if ($origServerDb !== null) {
                $_SERVER['database.tests.database'] = $origServerDb;
            }
            \CodeIgniter\Config\Factories::reset('config');
            \Config\Services::response()->setContentType('text/html', 'UTF-8');
            $ref = new \ReflectionProperty(Database::class, 'instances');
            $ref->setAccessible(true);
            $instances = $ref->getValue();
            unset($instances['tests']);
            $ref->setValue(null, $instances);
        }
    }
}

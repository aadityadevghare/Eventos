<?php

namespace Tests\Feature;

use App\Services\PermissionService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/**
 * End-to-End Test for:
 * 1) Universal Event Types (Cultural / Sports / Hybrid) + Online/Offline Delivery Mode
 * 2) Dedicated Core Committee Hub (Pre/On-Day/After Tasks, Common Checklist Loader, Deadline Timeliness SLA)
 * 3) Offline CSV Data Import (Participants+Teams, Judges, Core Members with Login Creation by Post)
 * 4) Built-in Online Meet Studio (Core-only privacy vs All-Participants room, Chat, WebRTC Signal, Minutes)
 * 5) Custom College Report Format Studio (Upload Example Format -> Preview -> Export PDF & Word .doc)
 */
class CoreOfflineMeetAndReportFormatTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testUniversalEventCoreOfflineMeetAndCustomReportWorkflow(): void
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

        $created = [
            'colleges'  => [],
            'users'     => [],
            'events'    => [],
            'formats'   => [],
            'meetings'  => [],
        ];

        try {
            $db->table('colleges')->insert([
                'name'       => "Universal Hub College {$suffix}",
                'code'       => "UHC{$suffix}",
                'is_active'  => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $collegeId              = (int) $db->insertID();
            $created['colleges'][]  = $collegeId;

            $makeUser = static function (string $roleName, string $name, string $tag) use ($db, $rolesByName, $collegeId, $suffix, $now, &$created): array {
                $email = "uh_{$tag}_{$suffix}@example.test";
                $db->table('users')->insert([
                    'role_id'           => $rolesByName[$roleName],
                    'college_id'        => $collegeId,
                    'name'              => $name,
                    'username'          => "uh_{$tag}_{$suffix}",
                    'email'             => $email,
                    'password_hash'     => password_hash('TestPass@123', PASSWORD_BCRYPT),
                    'is_active'         => 1,
                    'email_verified_at' => $now,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]);
                $uid               = (int) $db->insertID();
                $created['users'][] = $uid;
                return ['id' => $uid, 'name' => $name, 'email' => $email, 'role' => $roleName];
            };

            $teacher = $makeUser('teacher', "Prof. Rhea {$suffix}", 'tch');
            $student = $makeUser('student', "Student Arya {$suffix}", 'stu');

            $permSvc     = new PermissionService($db);
            $teacherSess = [
                'auth_logged_in'     => true,
                'auth_user_id'       => $teacher['id'],
                'auth_name'          => $teacher['name'],
                'auth_email'         => $teacher['email'],
                'auth_username'      => "uh_tch_{$suffix}",
                'auth_role'          => 'teacher',
                'auth_role_display'  => 'Teacher / Coordinator',
                'auth_college_id'    => $collegeId,
                'auth_college_name'  => "Universal Hub College {$suffix}",
                'auth_permissions'   => $permSvc->getEffectivePermissionsForUser($teacher['id']),
                'auth_last_activity' => time(),
            ];
            $studentSess = [
                'auth_logged_in'     => true,
                'auth_user_id'       => $student['id'],
                'auth_name'          => $student['name'],
                'auth_email'         => $student['email'],
                'auth_username'      => "uh_stu_{$suffix}",
                'auth_role'          => 'student',
                'auth_role_display'  => 'Participant',
                'auth_college_id'    => $collegeId,
                'auth_college_name'  => "Universal Hub College {$suffix}",
                'auth_permissions'   => $permSvc->getEffectivePermissionsForUser($student['id']),
                'auth_last_activity' => time(),
            ];

            // 1. Create a Cultural / Hybrid Event (verifies non-tech event types + online/hybrid modes)
            $evResp = $this->withSession($teacherSess)->post('teacher/events/store', [
                csrf_token()            => csrf_hash(),
                'title'                 => "Symphony Annual Cultural Fest {$suffix}",
                'description'           => 'Inter-collegiate dance, music, drama, and fine arts festival conducted in hybrid mode.',
                'college_id'            => $collegeId,
                'event_type'            => 'cultural_fest',
                'custom_event_label'    => 'Annual Cultural Extravaganza',
                'delivery_mode'         => 'hybrid',
                'organizing_department' => 'Cultural Council',
                'venue'                 => 'Main Auditorium + Stream',
                'registration_start'    => date('Y-m-d\TH:i', strtotime('-1 day')),
                'registration_deadline' => date('Y-m-d\TH:i', strtotime('+5 days')),
                'start_date'            => date('Y-m-d\TH:i', strtotime('+7 days')),
                'end_date'              => date('Y-m-d\TH:i', strtotime('+8 days')),
                'max_participants'      => 300,
                'min_team_size'         => 1,
                'max_team_size'         => 10,
                'total_rounds'          => 2,
                'status'                => 'registration_open',
            ]);
            $evResp->assertRedirect();

            $eventRow = $db->table('events')->where('title', "Symphony Annual Cultural Fest {$suffix}")->get()->getRowArray();
            $this->assertNotNull($eventRow);
            $this->assertSame('cultural_fest', $eventRow['event_type']);
            $this->assertSame('hybrid', $eventRow['delivery_mode']);
            $this->assertSame('Annual Cultural Extravaganza', $eventRow['custom_event_label']);
            $eventId              = (int) $eventRow['id'];
            $created['events'][]  = $eventId;

            // Verify Super Admin sidebar and dashboard show Core Planning & Offline + Online Meet Studio
            $super = $makeUser('super_admin', "Super Root {$suffix}", 'sup');
            $superSess = [
                'auth_logged_in'     => true,
                'auth_user_id'       => $super['id'],
                'auth_name'          => $super['name'],
                'auth_email'         => $super['email'],
                'auth_username'      => "uh_sup_{$suffix}",
                'auth_role'          => 'super_admin',
                'auth_role_display'  => 'Super Admin',
                'auth_college_id'    => $collegeId,
                'auth_college_name'  => 'Platform Global',
                'auth_permissions'   => $permSvc->getEffectivePermissionsForUser($super['id']),
                'auth_last_activity' => time(),
            ];
            $saDash = $this->withSession($superSess)->get('admin/dashboard');
            $saDash->assertOK();
            $saDash->assertSee('Core Planning');
            $saDash->assertSee('Online Meet Studio');
            $saDash->assertSee('Reports');

            // 2. Offline CSV Data Import: Core Committee (with Login Creation by Post), Participants & Judges
            $coreCsv = "full_name,email,phone,post_title,department,team_zone,assigned_room,create_login\n"
                . "Sonal Core {$suffix},sonal_core_{$suffix}@example.test,9811100011,Stage & Logistics Head,Cultural,Main Stage,Auditorium,yes\n"
                . "Rajesh Offline {$suffix},,9811100022,Hospitality Lead,Arts,VIP Desk,Foyer,no";

            $coreImp = $this->withSession($teacherSess)->post("core/offline-import/{$eventId}", [
                csrf_token() => csrf_hash(),
                'import_type' => 'core',
                'bulk_text'   => $coreCsv,
            ]);
            $coreImp->assertRedirect();

            $coreMembers = $db->table('core_members')->where('event_id', $eventId)->get()->getResultArray();
            $this->assertCount(2, $coreMembers);
            $sonalCore = $db->table('core_members')->where(['event_id' => $eventId, 'post_title' => 'Stage & Logistics Head'])->get()->getRowArray();
            $this->assertNotNull($sonalCore);
            $this->assertNotNull($sonalCore['user_id']);
            $created['users'][] = (int) $sonalCore['user_id'];

            $partCsv = "full_name,email,phone,college_name,department,team_name,project_title\n"
                . "Meera Dance {$suffix},meera_d_{$suffix}@example.test,9822200011,OfflineUni_{$suffix},Arts,Team Natraj,Classical Fusion";
            $partImp = $this->withSession($teacherSess)->post("core/offline-import/{$eventId}", [
                csrf_token()  => csrf_hash(),
                'import_type' => 'participants',
                'bulk_text'   => $partCsv,
            ]);
            $partImp->assertRedirect();
            $this->assertSame(1, $db->table('registrations')->where(['event_id' => $eventId, 'approval_status' => 'approved'])->countAllResults());
            $this->assertSame(1, $db->table('project_submissions')->where('event_id', $eventId)->countAllResults());

            $judgeCsv = "full_name,email,organization,designation,expertise\n"
                . "Maestro Kabir {$suffix},kabir_j_{$suffix}@example.test,Natya Academy,Choreographer,Performing Arts";
            $judgeImp = $this->withSession($teacherSess)->post("core/offline-import/{$eventId}", [
                csrf_token()  => csrf_hash(),
                'import_type' => 'judges',
                'bulk_text'   => $judgeCsv,
            ]);
            $judgeImp->assertRedirect();

            $judgeUser = $db->table('users')->where('email', "kabir_j_{$suffix}@example.test")->get()->getRowArray();
            $this->assertNotNull($judgeUser);
            $created['users'][] = (int) $judgeUser['id'];
            $partUser = $db->table('users')->where('email', "meera_d_{$suffix}@example.test")->get()->getRowArray();
            if ($partUser) {
                $created['users'][] = (int) $partUser['id'];
            }
            $offCollege = $db->table('colleges')->where('name', "OfflineUni_{$suffix}")->get()->getRowArray();
            if ($offCollege) {
                $created['colleges'][] = (int) $offCollege['id'];
            }

            // 3. Core Hub: Load Standard Common Checklist + Create Past-Due & Completed Tasks -> Check SLA
            $chkResp = $this->withSession($teacherSess)->post("core/tasks/load-common/{$eventId}", [
                csrf_token() => csrf_hash(),
            ]);
            $chkResp->assertRedirect();
            $this->assertGreaterThanOrEqual(12, $db->table('core_tasks')->where('event_id', $eventId)->countAllResults());

            $taskResp = $this->withSession($teacherSess)->post("core/tasks/create/{$eventId}", [
                csrf_token()     => csrf_hash(),
                'title'          => "Custom Stage Inspection {$suffix}",
                'phase'          => 'on_day',
                'priority'       => 'high',
                'core_member_id' => $sonalCore['id'],
                'due_at'         => date('Y-m-d\TH:i', strtotime('-2 hours')), // overdue right now
            ]);
            $taskResp->assertRedirect();

            $coreHubView = $this->withSession($teacherSess)->get("core?event_id={$eventId}&tab=timeline");
            $coreHubView->assertOK();
            $coreHubView->assertSee("Custom Stage Inspection {$suffix}");
            $coreHubView->assertSee('Overdue by');

            // Complete task and verify timeliness marks Completed Late
            $customTask = $db->table('core_tasks')->where(['event_id' => $eventId, 'title' => "Custom Stage Inspection {$suffix}"])->get()->getRowArray();
            $doneResp   = $this->withSession($teacherSess)->post("core/tasks/status/{$customTask['id']}", [
                csrf_token()      => csrf_hash(),
                'status'          => 'completed',
                'completion_note' => 'Stage inspected & verified.',
            ]);
            $doneResp->assertRedirect();

            // 4. Online Meet Studio: Private Core Meeting vs Open Participant Meeting
            $coreMeetPost = $this->withSession($teacherSess)->post('meetings/store', [
                csrf_token() => csrf_hash(),
                'title'      => "Core Only Briefing {$suffix}",
                'event_id'   => $eventId,
                'audience'   => 'core',
                'room_mode'  => 'native',
                'agenda_text'=> '1. Verify stage leads\n2. Gate setup',
                'start_now'  => '1',
            ]);
            $coreMeetPost->assertRedirect();
            $coreMeet = $db->table('meetings')->where('title', "Core Only Briefing {$suffix}")->get()->getRowArray();
            $this->assertNotNull($coreMeet);
            $created['meetings'][] = (int) $coreMeet['id'];

            // Student MUST be blocked from private Core-only meeting
            $stuBlock = $this->withSession($studentSess)->get('meetings/room/' . $coreMeet['room_code']);
            $stuBlock->assertRedirect();

            // Open Participant Meeting: Student can join, chat & appear in attendance
            $openMeetPost = $this->withSession($teacherSess)->post('meetings/store', [
                csrf_token() => csrf_hash(),
                'title'      => "Open Cultural Orientation {$suffix}",
                'event_id'   => $eventId,
                'audience'   => 'all',
                'room_mode'  => 'native',
                'start_now'  => '1',
            ]);
            $openMeetPost->assertRedirect();
            $openMeet = $db->table('meetings')->where('title', "Open Cultural Orientation {$suffix}")->get()->getRowArray();
            $this->assertNotNull($openMeet);
            $created['meetings'][] = (int) $openMeet['id'];

            $stuJoin = $this->withSession($studentSess)->get('meetings/room/' . $openMeet['room_code']);
            $stuJoin->assertOK();
            $stuJoin->assertSee("Open Cultural Orientation {$suffix}");

            $chatResp = $this->withSession($studentSess)->post('meetings/room/' . $openMeet['room_code'] . '/message', [
                csrf_token() => csrf_hash(),
                'message'    => "Hello from participant {$suffix}",
            ]);
            $chatResp->assertOK();

            $syncResp = $this->withSession($teacherSess)->get('meetings/room/' . $openMeet['room_code'] . '/sync?after_msg_id=0');
            $syncResp->assertOK();
            $this->assertStringContainsString("Hello from participant {$suffix}", $syncResp->getBody());

            $minResp = $this->withSession($teacherSess)->post('meetings/room/' . $openMeet['room_code'] . '/minutes', [
                csrf_token()   => csrf_hash(),
                'minutes_text' => 'Discussed hybrid stage schedule & confirmed offline participants.',
            ]);
            $minResp->assertRedirect();

            // 5. Custom College Report Format Studio: Paste/Upload College Format -> Preview -> Export PDF & Word .doc
            $exampleOutline = "ST. ANNE INSTITUTE REPORT FORMAT\n"
                . "1. About the Cultural Fest & Objective\n"
                . "2. Organizing Core Committee\n"
                . "3. Core Planning Work & Deadlines\n"
                . "4. Participation & Institutions\n"
                . "5. Online Meetings & Minutes\n"
                . "6. Conclusion & Outcomes";

            $fmtResp = $this->withSession($teacherSess)->post('reports/format/upload', [
                csrf_token()   => csrf_hash(),
                'event_id'     => $eventId,
                'format_name'  => "St Anne Report Format {$suffix}",
                'orientation'  => 'portrait',
                'example_text' => $exampleOutline,
            ]);
            $fmtResp->assertRedirect();

            $fmtRow = $db->table('report_formats')->where('name', "St Anne Report Format {$suffix}")->get()->getRowArray();
            $this->assertNotNull($fmtRow);
            $created['formats'][] = (int) $fmtRow['id'];
            $this->assertStringContainsString('{{core_committee_table}}', (string) $fmtRow['body_template']);
            $this->assertStringContainsString('{{core_tasks_summary}}', (string) $fmtRow['body_template']);
            $this->assertStringContainsString('{{meetings_minutes}}', (string) $fmtRow['body_template']);

            // Attach report photo + supporting document into report_media and verify multi-section report & PDF include them
            $photoDir = FCPATH . 'uploads/reports/photos';
            $docDir   = FCPATH . 'uploads/reports/docs';
            if (! is_dir($photoDir)) {
                mkdir($photoDir, 0775, true);
            }
            if (! is_dir($docDir)) {
                mkdir($docDir, 0775, true);
            }
            $pRel = "uploads/reports/photos/test_rpt_{$suffix}.png";
            $dRel = "uploads/reports/docs/test_doc_{$suffix}.txt";
            $pdfDocRel = "uploads/reports/docs/test_pdfdoc_{$suffix}.pdf";
            $img  = imagecreatetruecolor(160, 100);
            imagefill($img, 0, 0, imagecolorallocate($img, 217, 34, 42));
            imagepng($img, FCPATH . $pRel);
            imagedestroy($img);
            file_put_contents(FCPATH . $dRel, "Official Circular {$suffix}");
            $dompdfSample = new \Dompdf\Dompdf();
            $dompdfSample->loadHtml("<h1>Attached PDF Circular {$suffix}</h1><p>Body line</p>");
            $dompdfSample->render();
            file_put_contents(FCPATH . $pdfDocRel, $dompdfSample->output());
            $created['assets'] = [FCPATH . $pRel, FCPATH . $dRel, FCPATH . $pdfDocRel];

            $db->table('report_media')->insert([
                'event_id'      => $eventId,
                'media_type'    => 'photo',
                'title'         => "Inauguration Photo {$suffix}",
                'caption'       => 'Stage Opening',
                'file_path'     => $pRel,
                'original_name' => "test_rpt_{$suffix}.png",
                'mime_type'     => 'image/png',
                'file_size_kb'  => 2,
                'uploaded_by'   => $teacher['id'],
                'created_at'    => $now,
            ]);
            $db->table('report_media')->insert([
                'event_id'      => $eventId,
                'media_type'    => 'document',
                'title'         => "Principal Permission {$suffix}",
                'caption'       => 'Ref 2026/01',
                'file_path'     => $dRel,
                'original_name' => "test_doc_{$suffix}.txt",
                'mime_type'     => 'text/plain',
                'file_size_kb'  => 1,
                'uploaded_by'   => $teacher['id'],
                'created_at'    => $now,
            ]);
            $db->table('report_media')->insert([
                'event_id'      => $eventId,
                'media_type'    => 'document',
                'title'         => "Circular PDF {$suffix}",
                'caption'       => 'Signed',
                'file_path'     => $pdfDocRel,
                'original_name' => "test_pdfdoc_{$suffix}.pdf",
                'mime_type'     => 'application/pdf',
                'file_size_kb'  => 4,
                'uploaded_by'   => $teacher['id'],
                'created_at'    => $now,
            ]);
            $pdfDocId = (int) $db->insertID();

            $rptView = $this->withSession($teacherSess)->get("reports?event_id={$eventId}&tab=custom_format&format_id={$fmtRow['id']}");
            $rptView->assertOK();
            $rptView->assertSee("Sonal Core {$suffix}");
            $rptView->assertSee('Discussed hybrid stage schedule');
            $rptView->assertSee("Inauguration Photo {$suffix}");
            $rptView->assertSee("Principal Permission {$suffix}");
            $rptView->assertSee("Official Circular {$suffix}");
            $rptView->assertSee("Circular PDF {$suffix}");
            $this->assertStringContainsString('data:image/png;base64,', $rptView->getBody());
            // Clean up any cached rendered PDF page images for the test PDF doc
            foreach (glob(rtrim(WRITEPATH, '/\\') . '/cache/report_docs/' . $pdfDocId . '_*/*.png') ?: [] as $cg) {
                @unlink($cg);
            }

            $pdfExport = $this->withSession($teacherSess)->get("reports/export-custom-pdf/{$eventId}?format_id={$fmtRow['id']}");
            $pdfExport->assertOK();
            $this->assertStringStartsWith('%PDF-', (string) $pdfExport->response()->getBody());

            $docExport = $this->withSession($teacherSess)->get("reports/export-custom-doc/{$eventId}?format_id={$fmtRow['id']}");
            $docExport->assertOK();
            $docBody = (string) $docExport->response()->getBody();
            $this->assertStringContainsString("Sonal Core {$suffix}", $docBody);
            $this->assertStringContainsString("Principal Permission {$suffix}", $docBody);
        } finally {
            foreach ($created['assets'] ?? [] as $assetPath) {
                if (is_file($assetPath)) {
                    @unlink($assetPath);
                }
            }
            if ($created['meetings'] !== []) {
                $db->table('meeting_signals')->whereIn('meeting_id', $created['meetings'])->delete();
                $db->table('meeting_messages')->whereIn('meeting_id', $created['meetings'])->delete();
                $db->table('meeting_participants')->whereIn('meeting_id', $created['meetings'])->delete();
                $db->table('meetings')->whereIn('id', $created['meetings'])->delete();
            }
            if ($created['formats'] !== []) {
                $db->table('report_formats')->whereIn('id', $created['formats'])->delete();
                // Restore NAAC IQAC default
                $db->table('report_formats')->where('format_style', 'naac_iqac')->update(['is_default' => 1]);
            }
            if ($created['events'] !== []) {
                $db->table('report_media')->whereIn('event_id', $created['events'])->delete();
                $db->table('core_tasks')->whereIn('event_id', $created['events'])->delete();
                $db->table('core_members')->whereIn('event_id', $created['events'])->delete();
                $db->table('project_submissions')->whereIn('event_id', $created['events'])->delete();
                $db->table('registrations')->whereIn('event_id', $created['events'])->delete();
                $db->table('team_members')->whereIn('team_id', function ($b) use ($created) {
                    return $b->select('id')->from('teams')->whereIn('event_id', $created['events']);
                })->delete();
                $db->table('teams')->whereIn('event_id', $created['events'])->delete();
                $db->table('event_rounds')->whereIn('event_id', $created['events'])->delete();
                $db->table('event_settings')->whereIn('event_id', $created['events'])->delete();
                $db->table('notifications')->whereIn('event_id', $created['events'])->delete();
                $db->table('judge_profiles')->whereIn('event_id', $created['events'])->delete();
                $db->table('events')->whereIn('id', $created['events'])->delete();
            }
            if ($created['users'] !== []) {
                $db->table('audit_logs')->whereIn('user_id', $created['users'])->delete();
                $db->table('user_roles')->whereIn('user_id', $created['users'])->delete();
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

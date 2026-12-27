<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// =============================================================================
// MIGRATION 000023: UNIVERSAL EVENTS, CORE HUB, ONLINE MEET & CUSTOM REPORTS
// =============================================================================
class UniversalEventsCoreHubMeetingsAndCustomReports extends Migration
{
    private array $tableAttrs = [
        'ENGINE'          => 'InnoDB',
        'DEFAULT CHARSET' => 'utf8mb4',
        'COLLATE'         => 'utf8mb4_unicode_ci',
    ];

    public function up()
    {
        $now = date('Y-m-d H:i:s');

        // ---------------------------------------------------------------------
        // 1. UNIVERSAL EVENTS (Any Event Type + Offline/Online/Hybrid Modes)
        // ---------------------------------------------------------------------
        if ($this->db->tableExists('events')) {
            $this->forge->modifyColumn('events', [
                'event_type' => ['type' => 'VARCHAR', 'constraint' => 80, 'default' => 'hackathon'],
            ]);

            $addCols = [];
            if (! $this->db->fieldExists('delivery_mode', 'events')) {
                $addCols['delivery_mode'] = [
                    'type'       => 'ENUM',
                    'constraint' => ['offline', 'online', 'hybrid'],
                    'default'    => 'offline',
                    'after'      => 'event_type',
                ];
            }
            if (! $this->db->fieldExists('online_meeting_url', 'events')) {
                $addCols['online_meeting_url'] = [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'after'      => 'venue',
                ];
            }
            if (! $this->db->fieldExists('custom_event_label', 'events')) {
                $addCols['custom_event_label'] = [
                    'type'       => 'VARCHAR',
                    'constraint' => 120,
                    'null'       => true,
                    'after'      => 'event_type',
                ];
            }
            if ($addCols !== []) {
                $this->forge->addColumn('events', $addCols);
            }
        }

        // Seed universal event categories (cultural, sports, seminar, academic, social, esports, etc.)
        if ($this->db->tableExists('event_categories')) {
            $cats = [
                ['name' => 'Technical & Hackathon',     'slug' => 'technical-hackathon',   'icon' => 'bi-cpu',             'description' => 'Hackathons, coding contests, hardware & project expos'],
                ['name' => 'Cultural & Performing Arts','slug' => 'cultural-arts',         'icon' => 'bi-music-note-beamed','description' => 'Annual fests, dance, drama, fashion, music & open mic'],
                ['name' => 'Sports & Athletics',        'slug' => 'sports-athletics',      'icon' => 'bi-trophy',          'description' => 'Tournaments, indoor/outdoor games, track & esports'],
                ['name' => 'Seminar & Guest Lecture',   'slug' => 'seminar-lecture',       'icon' => 'bi-mic',             'description' => 'Guest talks, industry panels, webinars & orientations'],
                ['name' => 'Workshop & Bootcamp',       'slug' => 'workshop-bootcamp',     'icon' => 'bi-tools',           'description' => 'Hands-on training sessions, skill labs & bootcamps'],
                ['name' => 'Literary, Debate & Quiz',   'slug' => 'literary-debate-quiz',  'icon' => 'bi-chat-quote',      'description' => 'Debates, MUN, quizzes, essays & case competitions'],
                ['name' => 'Social & Community Drive',  'slug' => 'social-community',      'icon' => 'bi-heart',           'description' => 'NSS drives, blood donation, cleanups & awareness rallies'],
            ];
            foreach ($cats as $cat) {
                $exists = $this->db->table('event_categories')->where('slug', $cat['slug'])->countAllResults();
                if ($exists === 0) {
                    $this->db->table('event_categories')->insert($cat + [
                        'is_active'  => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        // ---------------------------------------------------------------------
        // 2. CORE COMMITTEE DIRECTORY & DUTY ALLOCATIONS
        // ---------------------------------------------------------------------
        if (! $this->db->tableExists('core_members')) {
            $this->forge->addField([
                'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'event_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'user_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'full_name'     => ['type' => 'VARCHAR', 'constraint' => 150],
                'email'         => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
                'phone'         => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'post_title'    => ['type' => 'VARCHAR', 'constraint' => 120],
                'department'    => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'team_zone'     => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'assigned_room' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'source'        => ['type' => 'ENUM', 'constraint' => ['login', 'offline_csv', 'manual'], 'default' => 'manual'],
                'is_active'     => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'created_by'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_at'    => ['type' => 'DATETIME', 'null' => true],
                'updated_at'    => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['event_id', 'post_title']);
            $this->forge->addKey('user_id');
            $this->forge->createTable('core_members', true, $this->tableAttrs);
        }

        // ---------------------------------------------------------------------
        // 3. COMMON REUSABLE CORE TASK LIBRARY & EVENT TASK TRACKER
        // ---------------------------------------------------------------------
        if (! $this->db->tableExists('core_task_templates')) {
            $this->forge->addField([
                'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'title'            => ['type' => 'VARCHAR', 'constraint' => 180],
                'description'      => ['type' => 'TEXT', 'null' => true],
                'phase'            => ['type' => 'ENUM', 'constraint' => ['before', 'on_day', 'after'], 'default' => 'before'],
                'default_post'     => ['type' => 'VARCHAR', 'constraint' => 100, 'default' => 'Event Lead'],
                'default_priority' => ['type' => 'ENUM', 'constraint' => ['low', 'medium', 'high'], 'default' => 'medium'],
                'offset_hours'     => ['type' => 'INT', 'constraint' => 11, 'default' => -72],
                'is_active'        => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'created_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_at'       => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['phase', 'is_active']);
            $this->forge->createTable('core_task_templates', true, $this->tableAttrs);

            $stdTasks = [
                // Before Event (Planning)
                ['Venue / Hall Booking & Permission Letter',      'Confirm auditorium, ground, labs, or online room capacity and obtain sign-off.',             'before', 'Logistics Head',     'high',   -168],
                ['Budget Estimate & Resource Requirement Plan',   'Prepare budget sheet, equipment list, refreshments, and vendor quotes.',                       'before', 'Finance Head',       'high',   -144],
                ['Guest / Judge Invitations & Confirmation',      'Send official invitations, brief judging/event schedule, and confirm attendance.',            'before', 'Judging Coordinator','high',   -120],
                ['Poster, Brochure & Registration Launch',        'Release event creatives, rules, QR link, and open registration / offline sheets.',            'before', 'PR & Design Lead',   'high',   -96],
                ['Core Planning Sync Meeting (Online / Campus)',  'Conduct pre-event briefing with all posts, confirm roles, timings, and escalations.',        'before', 'Event President',    'high',   -48],
                ['Room / Lab / Stage / Online Link Readiness',    'Test microphones, projector, Wi-Fi, lab PCs, seating layout, or Online Meet room audio/video.','before','Technical Lead',     'high',   -24],
                ['Participant List, Offline CSV & Passes Ready',  'Verify approved participant roster, upload offline sheet if any, and finalize pass/kit prep.', 'before', 'Registration Lead',  'medium', -12],
                // On-Day (Execution)
                ['Registration Desk & QR Pass Attendance Gate',   'Check in participants via QR scanner or offline register; issue kits/badges.',               'on_day', 'Registration Lead',  'high',    0],
                ['Zone / Lab / Seating & Participant Escort',     'Ensure allocated seats/halls/online rooms are ready and guide teams cleanly.',                'on_day', 'Logistics Head',     'high',    1],
                ['Anchoring, Schedule Timing & Guest Hospitality','Manage welcome note, round timers, refreshments, and speaker/judge coordination.',            'on_day', 'Hospitality Lead',   'medium',  2],
                ['Evaluation / Scoring Sheet Collection & Audit', 'Track judge scoring progress (or offline sheets) and verify zero pending evaluations.',        'on_day', 'Judging Coordinator','high',    4],
                ['Event Photography, Screen Grabs & Highlights',  'Capture event photos, attendance snapshots, and notable quotes for college report.',           'on_day', 'Media & Docs Lead',  'medium',  5],
                // After Event (Closure & Reporting)
                ['Final Results Verification & Winner Announcement','Confirm tie-breakers, publish verified winners, and notify participants.',                   'after',  'Judging Coordinator','high',    6],
                ['Generate & Email Certificates to Participants', 'Upload certificate design, merge roster data, approve, and send to logins & emails.',         'after',  'Certificate Lead',   'high',    24],
                ['Expense Bill Reconciliation & Settlement',      'Collect bills/receipts, log all event expenses, and export financial summary PDF.',            'after',  'Finance Head',       'medium',  48],
                ['Post-Event College Report Submission',          'Generate official report in institution format and submit to HOD / Principal / IQAC.',          'after',  'Media & Docs Lead',  'high',    72],
            ];
            foreach ($stdTasks as [$t, $d, $ph, $post, $prio, $off]) {
                $this->db->table('core_task_templates')->insert([
                    'title'            => $t,
                    'description'      => $d,
                    'phase'            => $ph,
                    'default_post'     => $post,
                    'default_priority' => $prio,
                    'offset_hours'     => $off,
                    'is_active'        => 1,
                    'created_at'       => $now,
                ]);
            }
        }

        if (! $this->db->tableExists('core_tasks')) {
            $this->forge->addField([
                'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'event_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'core_member_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'assigned_user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'assigned_post'    => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'title'            => ['type' => 'VARCHAR', 'constraint' => 180],
                'description'      => ['type' => 'TEXT', 'null' => true],
                'phase'            => ['type' => 'ENUM', 'constraint' => ['before', 'on_day', 'after'], 'default' => 'before'],
                'priority'         => ['type' => 'ENUM', 'constraint' => ['low', 'medium', 'high'], 'default' => 'medium'],
                'due_at'           => ['type' => 'DATETIME'],
                'status'           => ['type' => 'ENUM', 'constraint' => ['pending', 'in_progress', 'completed'], 'default' => 'pending'],
                'started_at'       => ['type' => 'DATETIME', 'null' => true],
                'completed_at'     => ['type' => 'DATETIME', 'null' => true],
                'completion_note'  => ['type' => 'TEXT', 'null' => true],
                'created_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_at'       => ['type' => 'DATETIME', 'null' => true],
                'updated_at'       => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['event_id', 'phase', 'status']);
            $this->forge->addKey('core_member_id');
            $this->forge->addKey('assigned_user_id');
            $this->forge->addKey('due_at');
            $this->forge->createTable('core_tasks', true, $this->tableAttrs);
        }

        // ---------------------------------------------------------------------
        // 4. BUILT-IN ONLINE MEET STUDIO (Core Meetings & Participant Meetings)
        // ---------------------------------------------------------------------
        if (! $this->db->tableExists('meetings')) {
            $this->forge->addField([
                'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'event_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'college_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'title'        => ['type' => 'VARCHAR', 'constraint' => 180],
                'room_code'    => ['type' => 'VARCHAR', 'constraint' => 40],
                'description'  => ['type' => 'TEXT', 'null' => true],
                'audience'     => ['type' => 'ENUM', 'constraint' => ['core', 'participants', 'all'], 'default' => 'all'],
                'room_mode'    => ['type' => 'ENUM', 'constraint' => ['native', 'jitsi', 'external'], 'default' => 'native'],
                'external_url' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'status'       => ['type' => 'ENUM', 'constraint' => ['scheduled', 'live', 'ended'], 'default' => 'scheduled'],
                'scheduled_at' => ['type' => 'DATETIME', 'null' => true],
                'started_at'   => ['type' => 'DATETIME', 'null' => true],
                'ended_at'     => ['type' => 'DATETIME', 'null' => true],
                'agenda_text'  => ['type' => 'TEXT', 'null' => true],
                'minutes_text' => ['type' => 'TEXT', 'null' => true],
                'created_by'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'created_at'   => ['type' => 'DATETIME', 'null' => true],
                'updated_at'   => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('room_code');
            $this->forge->addKey(['event_id', 'audience', 'status']);
            $this->forge->createTable('meetings', true, $this->tableAttrs);
        }

        if (! $this->db->tableExists('meeting_participants')) {
            $this->forge->addField([
                'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'meeting_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'user_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'display_name' => ['type' => 'VARCHAR', 'constraint' => 150],
                'role_label'   => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
                'cam_on'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'mic_on'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'hand_raised'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'joined_at'    => ['type' => 'DATETIME', 'null' => true],
                'last_seen_at' => ['type' => 'DATETIME', 'null' => true],
                'left_at'      => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['meeting_id', 'user_id']);
            $this->forge->addKey('last_seen_at');
            $this->forge->createTable('meeting_participants', true, $this->tableAttrs);
        }

        if (! $this->db->tableExists('meeting_messages')) {
            $this->forge->addField([
                'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'meeting_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'user_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'sender_name' => ['type' => 'VARCHAR', 'constraint' => 150],
                'sender_role' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
                'message'     => ['type' => 'TEXT'],
                'msg_type'    => ['type' => 'ENUM', 'constraint' => ['chat', 'system', 'note'], 'default' => 'chat'],
                'created_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['meeting_id', 'id']);
            $this->forge->createTable('meeting_messages', true, $this->tableAttrs);
        }

        if (! $this->db->tableExists('meeting_signals')) {
            $this->forge->addField([
                'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'meeting_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'from_user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'to_user_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'signal_type'  => ['type' => 'VARCHAR', 'constraint' => 30],
                'payload'      => ['type' => 'MEDIUMTEXT'],
                'created_at'   => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['meeting_id', 'to_user_id', 'id']);
            $this->forge->createTable('meeting_signals', true, $this->tableAttrs);
        }

        // ---------------------------------------------------------------------
        // 5. CUSTOM COLLEGE REPORT FORMATS & UPLOADED EXAMPLE TEMPLATES
        // ---------------------------------------------------------------------
        if (! $this->db->tableExists('report_formats')) {
            $this->forge->addField([
                'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'college_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'name'            => ['type' => 'VARCHAR', 'constraint' => 160],
                'format_style'    => ['type' => 'VARCHAR', 'constraint' => 60, 'default' => 'custom_uploaded'],
                'header_html'     => ['type' => 'TEXT', 'null' => true],
                'body_template'   => ['type' => 'LONGTEXT'],
                'footer_html'     => ['type' => 'TEXT', 'null' => true],
                'source_filename' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'source_excerpt'  => ['type' => 'TEXT', 'null' => true],
                'orientation'     => ['type' => 'ENUM', 'constraint' => ['portrait', 'landscape'], 'default' => 'portrait'],
                'is_default'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'created_by'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_at'      => ['type' => 'DATETIME', 'null' => true],
                'updated_at'      => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['college_id', 'is_default']);
            $this->forge->createTable('report_formats', true, $this->tableAttrs);

            $formats = [
                [
                    'name'          => 'NAAC / IQAC Institutional Activity Report',
                    'format_style'  => 'naac_iqac',
                    'header_html'   => "<div style=\"text-align:center;border-bottom:2px solid #0f172a;padding-bottom:8px;margin-bottom:12px;\">\n  <div style=\"font-size:15px;font-weight:bold;\">{{college_name}}</div>\n  <div style=\"font-size:11px;color:#475569;\">INTERNAL QUALITY ASSURANCE CELL (IQAC) — EVENT REPORT</div>\n</div>",
                    'body_template' => "## 1. Event Metadata\n{{event_overview}}\n\n## 2. Objective & Event Brief\n{{event_objective}}\n\n## 3. Organizing Core Committee & Post Allocations\n{{core_committee_table}}\n\n## 4. Pre-Event, On-Day & Post-Event Execution Timeliness\n{{core_tasks_summary}}\n\n## 5. Participation & Institutional Reach\n{{participants_summary}}\n{{college_breakdown_table}}\n\n## 6. Venue / Lab / Hall & Judge Panel Allocations\n{{lab_allocations_table}}\n{{judge_panel_table}}\n\n## 7. Winners, Merit List & Certificates\n{{winners_table}}\n{{certificates_summary}}\n\n## 8. Financial Summary & Meetings Record\n{{expense_summary}}\n{{meetings_minutes}}\n\n## 9. Outcomes & Coordinator Remarks\n{{event_outcomes}}",
                    'footer_html'   => "<table style=\"width:100%;margin-top:26px;border:none;\"><tr><td style=\"border:none;\"><strong>Faculty / Core Coordinator</strong></td><td style=\"border:none;text-align:center;\"><strong>HOD / Convenor</strong></td><td style=\"border:none;text-align:right;\"><strong>Principal / IQAC Head</strong></td></tr></table>",
                    'orientation'   => 'portrait',
                    'is_default'    => 1,
                ],
                [
                    'name'          => 'Department Magazine & Notice Brief Format',
                    'format_style'  => 'department_brief',
                    'header_html'   => "<div style=\"border-left:5px solid #D9222A;padding-left:10px;margin-bottom:12px;\">\n  <div style=\"font-size:14px;font-weight:bold;\">{{college_name}} — {{department}}</div>\n  <div style=\"font-size:11px;color:#475569;\">Event Summary Bulletin · {{event_name}}</div>\n</div>",
                    'body_template' => "## Highlights of {{event_name}}\n{{event_overview}}\n\n## About the Event\n{{event_objective}}\n\n## Core Organizing Team\n{{core_committee_table}}\n\n## Participation & Key Achievements\n{{participants_summary}}\n{{winners_table}}\n\n## Key Takeaways & Outcomes\n{{event_outcomes}}",
                    'footer_html'   => "<div style=\"font-size:10px;color:#64748b;margin-top:16px;\">Prepared on {{generated_date}} via OUTPLAY Platform.</div>",
                    'orientation'   => 'portrait',
                    'is_default'    => 0,
                ],
                [
                    'name'          => 'Executive / Sponsorship & Committee Audit Format',
                    'format_style'  => 'technical_exec',
                    'header_html'   => "<div style=\"background:#0f172a;color:#ffffff;padding:10px 14px;margin-bottom:12px;\">\n  <div style=\"font-size:15px;font-weight:bold;\">{{event_name}} — Executive Operations Dossier</div>\n  <div style=\"font-size:10px;color:#cbd5e1;\">{{college_name}} · Mode: {{delivery_mode}} · Venue: {{venue}}</div>\n</div>",
                    'body_template' => "## Executive Snapshot\n{{event_overview}}\n\n## Resource & Lab/Venue Allocation\n{{lab_allocations_table}}\n\n## Jury & Judge Workload\n{{judge_panel_table}}\n\n## Core Committee Accountability & Deadlines\n{{core_tasks_summary}}\n\n## Budget & Expenses\n{{expense_summary}}\n\n## Certificates & Gate Attendance\n{{attendance_summary}}\n{{certificates_summary}}",
                    'footer_html'   => "<div style=\"font-size:10px;color:#475569;margin-top:16px;\">Signed: Event Chair / College President</div>",
                    'orientation'   => 'landscape',
                    'is_default'    => 0,
                ],
            ];
            foreach ($formats as $fmt) {
                $this->db->table('report_formats')->insert($fmt + [
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // ---------------------------------------------------------------------
        // 6. ATOMIC PERMISSIONS FOR CORE HUB, OFFLINE IMPORT, MEETINGS & REPORTS
        // ---------------------------------------------------------------------
        if ($this->db->tableExists('permissions') && $this->db->tableExists('roles') && $this->db->tableExists('role_permissions')) {
            $newPerms = [
                ['name' => 'core.view',            'module' => 'core',    'description' => 'View Core Committee planning hub'],
                ['name' => 'core.members_manage',  'module' => 'core',    'description' => 'Manage Core members, posts, and logins'],
                ['name' => 'core.tasks_create',    'module' => 'core',    'description' => 'Assign Pre/On-Day/After core tasks'],
                ['name' => 'core.tasks_update',    'module' => 'core',    'description' => 'Update or complete core tasks'],
                ['name' => 'core.tasks_templates', 'module' => 'core',    'description' => 'Manage reusable common work checklists'],
                ['name' => 'offline.import',       'module' => 'offline', 'description' => 'Import offline CSV rosters (participants, judges, core)'],
                ['name' => 'meetings.view',        'module' => 'meetings','description' => 'View Online Meet studio and schedule'],
                ['name' => 'meetings.create',      'module' => 'meetings','description' => 'Create Online Meet rooms'],
                ['name' => 'meetings.join',        'module' => 'meetings','description' => 'Join Online Meet room'],
                ['name' => 'meetings.moderate',    'module' => 'meetings','description' => 'Moderate meetings and save minutes'],
                ['name' => 'reports.formats_manage','module'=> 'reports', 'description' => 'Upload/manage college report formats'],
            ];

            $permIds = [];
            foreach ($newPerms as $p) {
                $row = $this->db->table('permissions')->where('name', $p['name'])->get()->getRowArray();
                if (! $row) {
                    $this->db->table('permissions')->insert($p + ['created_at' => $now]);
                    $permIds[$p['name']] = (int) $this->db->insertID();
                } else {
                    $permIds[$p['name']] = (int) $row['id'];
                }
            }

            $roleMap = array_column($this->db->table('roles')->get()->getResultArray(), 'id', 'name');
            $grants  = [
                'college_president' => array_keys($permIds),
                'teacher'           => array_keys($permIds),
                'verifier'          => ['core.view', 'core.tasks_update', 'meetings.view', 'meetings.join', 'reports.view'],
                'judge'             => ['meetings.view', 'meetings.join'],
                'student'           => ['meetings.view', 'meetings.join'],
            ];

            foreach ($grants as $roleName => $pNames) {
                $rid = (int) ($roleMap[$roleName] ?? 0);
                if ($rid <= 0) {
                    continue;
                }
                foreach ($pNames as $pn) {
                    $pid = (int) ($permIds[$pn] ?? 0);
                    if ($pid <= 0) {
                        continue;
                    }
                    $exists = $this->db->table('role_permissions')->where(['role_id' => $rid, 'permission_id' => $pid])->countAllResults();
                    if ($exists === 0) {
                        $this->db->table('role_permissions')->insert([
                            'role_id'       => $rid,
                            'permission_id' => $pid,
                            'created_at'    => $now,
                        ]);
                    }
                }
            }
        }
    }

    public function down()
    {
        $this->forge->dropTable('report_formats', true);
        $this->forge->dropTable('meeting_signals', true);
        $this->forge->dropTable('meeting_messages', true);
        $this->forge->dropTable('meeting_participants', true);
        $this->forge->dropTable('meetings', true);
        $this->forge->dropTable('core_tasks', true);
        $this->forge->dropTable('core_task_templates', true);
        $this->forge->dropTable('core_members', true);
    }
}

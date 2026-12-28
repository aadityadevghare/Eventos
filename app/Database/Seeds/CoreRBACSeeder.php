<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class CoreRBACSeeder extends Seeder
{
    public function run()
    {
        $now = date('Y-m-d H:i:s');

        $roles = [
            ['name' => 'super_admin',       'display_name' => 'Super Admin',             'description' => 'Full platform governance, account control, expense categories, and audit logs'],
            ['name' => 'college_president', 'display_name' => 'College President',       'description' => 'College-level event monitoring, approvals, expense oversight, and analytics'],
            ['name' => 'teacher',           'display_name' => 'Teacher / Coordinator',   'description' => 'Create/manage events, rounds, rubrics, judges, submissions, labs, expenses, certificates, and results'],
            ['name' => 'judge',             'display_name' => 'Judge',                   'description' => 'Anonymous project evaluation per round and criterion with feedback'],
            ['name' => 'student',           'display_name' => 'Student / Participant',   'description' => 'Register for events, manage teams, KYC, project submissions, passes, marks, and certificates'],
            ['name' => 'verifier',          'display_name' => 'Event Pass Verifier',     'description' => 'Core committee / gate staff restricted to event-day QR pass verification and check-in'],
        ];

        foreach ($roles as $role) {
            $exists = $this->db->table('roles')->where('name', $role['name'])->get()->getRowArray();
            if (! $exists) {
                $role['created_at'] = $now;
                $role['updated_at'] = $now;
                $this->db->table('roles')->insert($role);
            }
        }

        $permissions = [
            ['name' => 'audit.logs_view',               'module' => 'audit',         'description' => 'View platform audit logs'],
            ['name' => 'audit.login_view',              'module' => 'audit',         'description' => 'View login security logs'],

            ['name' => 'certificates.view',             'module' => 'certificates',  'description' => 'View issued certificates'],
            ['name' => 'certificates.template_view',    'module' => 'certificates',  'description' => 'View certificate templates'],
            ['name' => 'certificates.design',           'module' => 'certificates',  'description' => 'Create certificate templates'],
            ['name' => 'certificates.preview',          'module' => 'certificates',  'description' => 'Preview certificate templates'],
            ['name' => 'certificates.issue',            'module' => 'certificates',  'description' => 'Generate event certificates'],
            ['name' => 'certificates.download',         'module' => 'certificates',  'description' => 'Download certificate PDFs'],
            ['name' => 'certificates.revoke',           'module' => 'certificates',  'description' => 'Revoke issued certificates'],

            ['name' => 'colleges.view',                 'module' => 'colleges',      'description' => 'View colleges list'],
            ['name' => 'colleges.create',               'module' => 'colleges',      'description' => 'Add new college'],
            ['name' => 'colleges.edit',                 'module' => 'colleges',      'description' => 'Edit college details'],
            ['name' => 'colleges.toggle',               'module' => 'colleges',      'description' => 'Toggle college active status'],
            ['name' => 'colleges.delete',               'module' => 'colleges',      'description' => 'Delete college'],
            ['name' => 'colleges.restore',              'module' => 'colleges',      'description' => 'Restore deleted college'],

            ['name' => 'events.view',                   'module' => 'events',        'description' => 'View events directory'],
            ['name' => 'events.manage_view',            'module' => 'events',        'description' => 'Open event workspace'],
            ['name' => 'events.create',                 'module' => 'events',        'description' => 'Create new event'],
            ['name' => 'events.edit',                   'module' => 'events',        'description' => 'Edit event details'],
            ['name' => 'events.status',                 'module' => 'events',        'description' => 'Update event status'],
            ['name' => 'events.approve',                'module' => 'events',        'description' => 'Approve or reject College President events before public posting'],
            ['name' => 'events.delete',                 'module' => 'events',        'description' => 'Delete event'],
            ['name' => 'events.rounds_add',             'module' => 'events',        'description' => 'Add evaluation round'],
            ['name' => 'events.rounds_edit',            'module' => 'events',        'description' => 'Edit evaluation round'],
            ['name' => 'events.rounds_delete',          'module' => 'events',        'description' => 'Delete evaluation round'],
            ['name' => 'events.rules_add',              'module' => 'events',        'description' => 'Add event rule'],
            ['name' => 'events.rules_delete',           'module' => 'events',        'description' => 'Delete event rule'],
            ['name' => 'events.topics_add',             'module' => 'events',        'description' => 'Add project topic'],
            ['name' => 'events.topics_generate',        'module' => 'events',        'description' => 'Generate project topics'],

            ['name' => 'participants.view',             'module' => 'registrations', 'description' => 'View participant registrations'],
            ['name' => 'participants.kyc_view',         'module' => 'registrations', 'description' => 'View participant KYC ID'],
            ['name' => 'participants.approve',          'module' => 'registrations', 'description' => 'Approve participant registration'],
            ['name' => 'participants.reject',           'module' => 'registrations', 'description' => 'Reject participant registration'],

            ['name' => 'submissions.view',              'module' => 'submissions',   'description' => 'View project submissions'],
            ['name' => 'submissions.download',          'module' => 'submissions',   'description' => 'Download submission files'],
            ['name' => 'submissions.lock',              'module' => 'submissions',   'description' => 'Lock submission'],
            ['name' => 'submissions.reopen',            'module' => 'submissions',   'description' => 'Reopen locked submission'],
            ['name' => 'submissions.duplicate_scan',    'module' => 'submissions',   'description' => 'Scan submission duplicates'],
            ['name' => 'submissions.duplicate_resolve', 'module' => 'submissions',   'description' => 'Resolve duplicate flag'],
            ['name' => 'submissions.repo_verify',       'module' => 'submissions',   'description' => 'Verify repository commit'],
            ['name' => 'submissions.verify_forward',    'module' => 'submissions',   'description' => 'Verify participant submissions and forward them to judges'],

            ['name' => 'rubrics.view',                  'module' => 'evaluations',   'description' => 'View rubrics overview'],
            ['name' => 'rubrics.create',                'module' => 'evaluations',   'description' => 'Create scoring rubric'],
            ['name' => 'rubrics.criteria_add',          'module' => 'evaluations',   'description' => 'Add rubric criterion'],
            ['name' => 'rubrics.criteria_delete',       'module' => 'evaluations',   'description' => 'Delete rubric criterion'],
            ['name' => 'judges.create',                 'module' => 'evaluations',   'description' => 'Create judge account'],
            ['name' => 'judges.assign',                 'module' => 'evaluations',   'description' => 'Assign judge manually'],
            ['name' => 'judges.auto_assign',            'module' => 'evaluations',   'description' => 'Auto-assign round judges'],
            ['name' => 'evaluations.score',             'module' => 'evaluations',   'description' => 'Evaluate assigned projects'],

            ['name' => 'results.view',                  'module' => 'results',       'description' => 'View rankings overview'],
            ['name' => 'results.calculate',             'module' => 'results',       'description' => 'Run marks calculation'],
            ['name' => 'results.reopen_eval',           'module' => 'results',       'description' => 'Reopen judge evaluation'],
            ['name' => 'results.publish',               'module' => 'results',       'description' => 'Publish official results'],

            ['name' => 'labs.view',                     'module' => 'laboratories',  'description' => 'View 3D laboratories'],
            ['name' => 'labs.create',                   'module' => 'laboratories',  'description' => 'Create laboratory'],
            ['name' => 'labs.image_analyze',            'module' => 'laboratories',  'description' => 'Analyze uploaded lab photo'],
            ['name' => 'labs.structure_edit',           'module' => 'laboratories',  'description' => 'Edit lab grid layout'],
            ['name' => 'labs.seat_toggle',              'module' => 'laboratories',  'description' => 'Toggle seat availability'],
            ['name' => 'labs.seat_type',                'module' => 'laboratories',  'description' => 'Change seat role type'],
            ['name' => 'labs.seat_rotate',              'module' => 'laboratories',  'description' => 'Rotate seat orientation'],
            ['name' => 'labs.seat_move',                'module' => 'laboratories',  'description' => 'Move seat in 3D'],
            ['name' => 'labs.seat_add',                 'module' => 'laboratories',  'description' => 'Add workstation seat'],
            ['name' => 'labs.auto_allocate',            'module' => 'laboratories',  'description' => 'Run single-lab allocation'],
            ['name' => 'labs.multi_allocate',           'module' => 'laboratories',  'description' => 'Run multi-lab allocation'],
            ['name' => 'labs.manual_assign',            'module' => 'laboratories',  'description' => 'Assign seat manually'],
            ['name' => 'labs.unassign',                 'module' => 'laboratories',  'description' => 'Clear occupied seat'],

            ['name' => 'passes.scanner_view',           'module' => 'passes',        'description' => 'Open QR pass scanner'],
            ['name' => 'passes.scan_checkin',           'module' => 'passes',        'description' => 'Check in scanned pass'],
            ['name' => 'passes.checkins_view',          'module' => 'passes',        'description' => 'View gate check-in logs'],

            ['name' => 'expenses.view',                 'module' => 'expenses',      'description' => 'View event expenses'],
            ['name' => 'expenses.attachment_view',      'module' => 'expenses',      'description' => 'View expense bill file'],
            ['name' => 'expenses.export_pdf',           'module' => 'expenses',      'description' => 'Export expense PDF report'],
            ['name' => 'expenses.create',               'module' => 'expenses',      'description' => 'Add event expense'],
            ['name' => 'expenses.edit',                 'module' => 'expenses',      'description' => 'Edit event expense'],
            ['name' => 'expenses.delete',               'module' => 'expenses',      'description' => 'Delete event expense'],
            ['name' => 'expense_types.view',            'module' => 'expenses',      'description' => 'View expense categories'],
            ['name' => 'expense_types.create',          'module' => 'expenses',      'description' => 'Create expense category'],
            ['name' => 'expense_types.edit',            'module' => 'expenses',      'description' => 'Edit expense category'],

            ['name' => 'reports.view',                  'module' => 'reports',       'description' => 'View analytics reports'],
            ['name' => 'reports.export_csv',            'module' => 'reports',       'description' => 'Export CSV reports'],
            ['name' => 'reports.export_pdf',            'module' => 'reports',       'description' => 'Export PDF reports'],
            ['name' => 'reports.formats_manage',        'module' => 'reports',       'description' => 'Upload/manage college report formats'],

            ['name' => 'core.view',                     'module' => 'core',          'description' => 'View Core Committee planning hub'],
            ['name' => 'core.members_manage',           'module' => 'core',          'description' => 'Manage Core members, posts, and logins'],
            ['name' => 'core.tasks_create',             'module' => 'core',          'description' => 'Assign Pre/On-Day/After core tasks'],
            ['name' => 'core.tasks_update',             'module' => 'core',          'description' => 'Update or complete core tasks'],
            ['name' => 'core.tasks_templates',          'module' => 'core',          'description' => 'Manage reusable common work checklists'],
            ['name' => 'offline.import',                'module' => 'offline',       'description' => 'Import offline CSV rosters (participants, judges, core)'],

            ['name' => 'meetings.view',                 'module' => 'meetings',      'description' => 'View Online Meet studio and schedule'],
            ['name' => 'meetings.create',               'module' => 'meetings',      'description' => 'Create Online Meet rooms'],
            ['name' => 'meetings.join',                 'module' => 'meetings',      'description' => 'Join Online Meet room'],
            ['name' => 'meetings.moderate',             'module' => 'meetings',      'description' => 'Moderate meetings and save minutes'],

            ['name' => 'chatbot.studio',                'module' => 'chatbot',       'description' => 'Open AI Insights Studio'],
            ['name' => 'notifications.broadcast',       'module' => 'notifications', 'description' => 'Broadcast platform alerts'],

            ['name' => 'users.view',                    'module' => 'users',         'description' => 'View user accounts'],
            ['name' => 'users.create',                  'module' => 'users',         'description' => 'Create user account'],
            ['name' => 'users.edit',                    'module' => 'users',         'description' => 'Edit user account'],
            ['name' => 'users.toggle',                  'module' => 'users',         'description' => 'Toggle user active status'],
            ['name' => 'settings.manage',               'module' => 'settings',      'description' => 'Configure settings (Locked)'],

            ['name' => 'student.events_browse',         'module' => 'student',       'description' => 'Browse available events'],
            ['name' => 'student.event_register',        'module' => 'student',       'description' => 'Register for event'],
            ['name' => 'student.teams_view',            'module' => 'student',       'description' => 'View participant teams'],
            ['name' => 'student.teams_add_member',      'module' => 'student',       'description' => 'Add team member'],
            ['name' => 'student.teams_remove_member',   'module' => 'student',       'description' => 'Remove team member'],
            ['name' => 'student.kyc_submit',            'module' => 'student',       'description' => 'Upload KYC college ID'],
            ['name' => 'student.submission_view',       'module' => 'student',       'description' => 'View own submissions'],
            ['name' => 'student.submission_submit',     'module' => 'student',       'description' => 'Submit project files'],
            ['name' => 'student.passes_view',           'module' => 'student',       'description' => 'View own event passes'],
            ['name' => 'student.results_view',          'module' => 'student',       'description' => 'View published results'],
            ['name' => 'student.certificates_view',     'module' => 'student',       'description' => 'View own certificates'],
        ];

        foreach ($permissions as $perm) {
            $exists = $this->db->table('permissions')->where('name', $perm['name'])->get()->getRowArray();
            if (! $exists) {
                $perm['created_at'] = $now;
                $this->db->table('permissions')->insert($perm);
            }
        }

        $roleRows = array_column($this->db->table('roles')->get()->getResultArray(), 'id', 'name');
        $permRows = array_column($this->db->table('permissions')->get()->getResultArray(), 'id', 'name');

        $matrix = [
            'super_admin' => array_keys($permRows),
            'college_president' => [
                'events.view', 'events.manage_view', 'events.create', 'events.edit', 'events.status', 'events.delete',
                'events.rounds_add', 'events.rounds_edit', 'events.rounds_delete',
                'events.rules_add', 'events.rules_delete', 'events.topics_add', 'events.topics_generate',
                'participants.view', 'participants.kyc_view', 'participants.approve', 'participants.reject',
                'submissions.view', 'submissions.download', 'submissions.lock', 'submissions.reopen',
                'submissions.duplicate_scan', 'submissions.duplicate_resolve', 'submissions.repo_verify', 'submissions.verify_forward',
                'rubrics.view', 'rubrics.create', 'rubrics.criteria_add', 'rubrics.criteria_delete',
                'judges.create', 'judges.assign', 'judges.auto_assign',
                'results.view', 'results.calculate', 'results.reopen_eval', 'results.publish',
                'labs.view', 'labs.create', 'labs.image_analyze', 'labs.structure_edit',
                'labs.seat_toggle', 'labs.seat_type', 'labs.seat_rotate', 'labs.seat_move', 'labs.seat_add',
                'labs.auto_allocate', 'labs.multi_allocate', 'labs.manual_assign', 'labs.unassign',
                'certificates.view', 'certificates.template_view', 'certificates.design', 'certificates.preview', 'certificates.issue', 'certificates.download', 'certificates.revoke',
                'passes.scanner_view', 'passes.scan_checkin', 'passes.checkins_view',
                'expenses.view', 'expenses.attachment_view', 'expenses.export_pdf',
                'reports.view', 'reports.export_csv', 'reports.export_pdf', 'reports.formats_manage',
                'core.view', 'core.members_manage', 'core.tasks_create', 'core.tasks_update', 'core.tasks_templates', 'offline.import',
                'meetings.view', 'meetings.create', 'meetings.join', 'meetings.moderate',
                'audit.logs_view', 'audit.login_view', 'notifications.broadcast',
            ],
            'teacher' => [
                'events.view', 'events.manage_view', 'events.create', 'events.edit', 'events.status', 'events.delete',
                'events.rounds_add', 'events.rounds_edit', 'events.rounds_delete',
                'events.rules_add', 'events.rules_delete', 'events.topics_add', 'events.topics_generate',
                'participants.view', 'participants.kyc_view', 'participants.approve', 'participants.reject',
                'submissions.view', 'submissions.download', 'submissions.lock', 'submissions.reopen',
                'submissions.duplicate_scan', 'submissions.duplicate_resolve', 'submissions.repo_verify',
                'rubrics.view', 'rubrics.create', 'rubrics.criteria_add', 'rubrics.criteria_delete',
                'judges.create', 'judges.assign', 'judges.auto_assign',
                'results.view', 'results.calculate', 'results.reopen_eval', 'results.publish',
                'labs.view', 'labs.create', 'labs.image_analyze', 'labs.structure_edit',
                'labs.seat_toggle', 'labs.seat_type', 'labs.seat_rotate', 'labs.seat_move', 'labs.seat_add',
                'labs.auto_allocate', 'labs.multi_allocate', 'labs.manual_assign', 'labs.unassign',
                'certificates.view', 'certificates.template_view', 'certificates.design', 'certificates.preview', 'certificates.issue', 'certificates.download', 'certificates.revoke',
                'passes.scanner_view', 'passes.scan_checkin', 'passes.checkins_view',
                'expenses.view', 'expenses.attachment_view', 'expenses.export_pdf', 'expenses.create', 'expenses.edit', 'expenses.delete',
                'reports.view', 'reports.export_csv', 'reports.export_pdf', 'reports.formats_manage',
                'core.view', 'core.members_manage', 'core.tasks_create', 'core.tasks_update', 'core.tasks_templates', 'offline.import',
                'meetings.view', 'meetings.create', 'meetings.join', 'meetings.moderate',
                'chatbot.studio', 'notifications.broadcast',
            ],
            'judge'    => ['evaluations.score', 'meetings.view', 'meetings.join'],
            'student'  => [
                'student.events_browse', 'student.event_register', 'student.teams_view', 'student.teams_add_member',
                'student.teams_remove_member', 'student.kyc_submit', 'student.submission_view', 'student.submission_submit',
                'student.passes_view', 'student.results_view', 'student.certificates_view',
                'meetings.view', 'meetings.join',
            ],
            'verifier' => [
                'passes.scanner_view', 'passes.scan_checkin', 'passes.checkins_view',
                'core.view', 'core.tasks_update', 'meetings.view', 'meetings.join', 'reports.view',
                'labs.view', 'labs.create', 'labs.image_analyze', 'labs.structure_edit',
                'labs.seat_toggle', 'labs.seat_type', 'labs.seat_rotate', 'labs.seat_move', 'labs.seat_add',
                'labs.auto_allocate', 'labs.multi_allocate', 'labs.manual_assign', 'labs.unassign',
            ],
        ];

        foreach ($matrix as $roleName => $permNames) {
            $roleId = $roleRows[$roleName] ?? null;
            if (! $roleId) {
                continue;
            }
            foreach ($permNames as $pName) {
                $permId = $permRows[$pName] ?? null;
                if (! $permId) {
                    continue;
                }
                $exists = $this->db->table('role_permissions')
                    ->where(['role_id' => $roleId, 'permission_id' => $permId])
                    ->get()->getRowArray();
                if (! $exists) {
                    $this->db->table('role_permissions')->insert([
                        'role_id'       => $roleId,
                        'permission_id' => $permId,
                        'created_at'    => $now,
                    ]);
                }
            }
        }

        // Default system settings
        $settings = [
            ['setting_key' => 'platform_name',               'setting_value' => 'OUTPLAY',            'setting_type' => 'string', 'description' => 'Platform display title'],
            ['setting_key' => 'inactivity_timeout_minutes',  'setting_value' => '30',                 'setting_type' => 'int',    'description' => 'Auto-logout inactivity timeout in minutes'],
            ['setting_key' => 'max_login_attempts',          'setting_value' => '5',                  'setting_type' => 'int',    'description' => 'Failed login attempts before temporary rate limit'],
            ['setting_key' => 'smtp_enabled',                'setting_value' => '0',                  'setting_type' => 'bool',   'description' => 'Enable optional SMTP email dispatch'],
            ['setting_key' => 'smtp_host',                   'setting_value' => 'smtp.gmail.com',     'setting_type' => 'string', 'description' => 'Gmail SMTP Host (smtp.gmail.com)'],
            ['setting_key' => 'smtp_port',                   'setting_value' => '587',                'setting_type' => 'int',    'description' => 'SMTP Port (587 for TLS)'],
            ['setting_key' => 'smtp_user',                   'setting_value' => '',                   'setting_type' => 'string', 'description' => 'Sender Gmail Address for OTP emails'],
            ['setting_key' => 'smtp_pass',                   'setting_value' => '',                   'setting_type' => 'string', 'description' => '16-char Google App Password (myaccount.google.com/apppasswords)'],
            ['setting_key' => 'allow_student_self_register', 'setting_value' => '1',                  'setting_type' => 'bool',   'description' => 'Allow participants to self-register accounts'],
            ['setting_key' => 'organization_tagline',        'setting_value' => 'Transforming Business Digitally', 'setting_type' => 'string', 'description' => 'Organization tagline for certificates and reports'],
            ['setting_key' => 'ai_provider',                 'setting_value' => 'auto',               'setting_type' => 'string', 'description' => 'Active AI provider: auto | ollama | gemini | openai'],
            ['setting_key' => 'ollama_base_url',             'setting_value' => 'http://127.0.0.1:11434', 'setting_type' => 'string', 'description' => 'Local Ollama server URL (default http://127.0.0.1:11434)'],
            ['setting_key' => 'ollama_model',                'setting_value' => 'gemma3:4b',          'setting_type' => 'string', 'description' => 'Local Ollama model name (e.g. gemma3:4b, llama3.2, qwen2.5)'],
            ['setting_key' => 'gemini_api_key',              'setting_value' => '',                   'setting_type' => 'string', 'description' => 'Server-side Google Gemini API key (leave blank if configured in .env)'],
            ['setting_key' => 'gemini_model',                'setting_value' => 'gemini-3.5-flash-lite', 'setting_type' => 'string', 'description' => 'Gemini model name (e.g. gemini-3.5-flash-lite)'],
            ['setting_key' => 'openai_api_key',              'setting_value' => '',                   'setting_type' => 'string', 'description' => 'Server-side OpenAI API key (optional fallback)'],
        ];

        foreach ($settings as $s) {
            $exists = $this->db->table('system_settings')->where('setting_key', $s['setting_key'])->get()->getRowArray();
            if (! $exists) {
                $s['updated_at'] = $now;
                $this->db->table('system_settings')->insert($s);
            }
        }

        // Essential Event Categories (reference lookup data only)
        $eventCategories = [
            ['name' => 'Hackathon',           'slug' => 'hackathon',           'description' => 'Multi-round software and hardware hackathons', 'icon' => 'bi-cpu'],
            ['name' => 'Project Competition', 'slug' => 'project-competition', 'description' => 'Technical project and prototype showcases',     'icon' => 'bi-lightbulb'],
            ['name' => 'Coding Contest',      'slug' => 'coding-contest',      'description' => 'Algorithmic and problem-solving contests',      'icon' => 'bi-code-slash'],
        ];
        foreach ($eventCategories as $ec) {
            if (! $this->db->table('event_categories')->where('slug', $ec['slug'])->get()->getRowArray()) {
                $ec['is_active']  = 1;
                $ec['created_at'] = $now;
                $ec['updated_at'] = $now;
                $this->db->table('event_categories')->insert($ec);
            }
        }

        // Essential Expense Categories (reference lookup data only)
        $expenseCategories = [
            ['name' => 'Catering & Refreshments', 'slug' => 'catering-refreshments', 'description' => 'Meals and refreshments for participants and guests'],
            ['name' => 'Prizes & Certificates',   'slug' => 'prizes-certificates',   'description' => 'Awards, trophies, and printing expenses'],
            ['name' => 'Infrastructure & Labs',   'slug' => 'infrastructure-labs',   'description' => 'Lab setup, power, networking, and AV'],
            ['name' => 'Marketing & Stationery',  'slug' => 'marketing-stationery',  'description' => 'Banners, badges, and stationery'],
        ];
        foreach ($expenseCategories as $xc) {
            if (! $this->db->table('expense_categories')->where('slug', $xc['slug'])->get()->getRowArray()) {
                $xc['is_active']  = 1;
                $xc['created_at'] = $now;
                $xc['updated_at'] = $now;
                $this->db->table('expense_categories')->insert($xc);
            }
        }

        // Essential Chatbot Help FAQs
        if ($this->db->table('chatbot_faqs')->countAllResults() === 0) {
            $this->db->table('chatbot_faqs')->insertBatch([
                ['category' => 'Registration', 'role_scope' => 'all',     'question' => 'How do I register and verify my Gmail?',         'keywords' => 'register,registration,otp,gmail,google,verify', 'answer' => 'Open Student/User Registration, fill in your complete details, and enter the 6-digit OTP sent to your Gmail (or use Google verification) to activate your account.', 'sort_order' => 1, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['category' => 'Password',     'role_scope' => 'all',     'question' => 'How do I reset a forgotten password?',           'keywords' => 'forgot,password,reset,otp,gmail',               'answer' => 'Click Forgot Password on the Sign In page, enter your registered Gmail, and enter the 6-digit OTP sent to your inbox to set a new password.', 'sort_order' => 2, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['category' => 'Submissions',  'role_scope' => 'student', 'question' => 'How do project submissions and deadlines work?', 'keywords' => 'submit,submission,github,deadline,lock',        'answer' => 'Submit your GitHub repository URL and documentation before the round deadline. Submissions lock automatically once the deadline passes.', 'sort_order' => 3, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['category' => 'Evaluation',   'role_scope' => 'judge',   'question' => 'How does anonymous evaluation work?',             'keywords' => 'judge,anonymous,blind,rubric,score',            'answer' => 'Judges evaluate projects strictly by Anonymous ID without seeing participant, team, or college names. Scores lock upon submission.', 'sort_order' => 4, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['category' => '3D Labs',      'role_scope' => 'all',     'question' => 'How does AI 3D lab allocation work?',            'keywords' => 'lab,3d,ai,image,seat,team,core',                'answer' => 'Coordinators upload a lab photo or floor plan. The AI visibility check verifies desks and layouts, then places Teams, Participants, Judges, and Core Committee into 3D stations.', 'sort_order' => 5, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }
    }
}

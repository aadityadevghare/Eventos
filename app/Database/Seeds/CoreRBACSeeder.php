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
            ['name' => 'users.manage',          'module' => 'users',        'description' => 'Manage all user accounts and roles'],
            ['name' => 'colleges.manage',       'module' => 'colleges',     'description' => 'Create and manage colleges'],
            ['name' => 'settings.manage',       'module' => 'settings',     'description' => 'Configure platform settings'],
            ['name' => 'audit.view',            'module' => 'audit',        'description' => 'View platform and result audit logs'],
            ['name' => 'events.create',         'module' => 'events',       'description' => 'Create and edit events'],
            ['name' => 'events.manage',         'module' => 'events',       'description' => 'Manage rounds, topics, rules, and status'],
            ['name' => 'participants.manage',   'module' => 'registrations','description' => 'Approve registrations and verify KYC'],
            ['name' => 'submissions.manage',    'module' => 'submissions',  'description' => 'Review submissions, duplicates, and repository checks'],
            ['name' => 'rubrics.manage',        'module' => 'evaluations',  'description' => 'Create and manage scoring rubrics'],
            ['name' => 'judges.assign',         'module' => 'evaluations',  'description' => 'Create judge accounts and assign projects'],
            ['name' => 'evaluations.score',     'module' => 'evaluations',  'description' => 'Submit anonymous project evaluations'],
            ['name' => 'results.calculate',     'module' => 'results',      'description' => 'Calculate, approve, and publish results'],
            ['name' => 'labs.manage',           'module' => 'laboratories', 'description' => 'Manage laboratories and seating allocations'],
            ['name' => 'certificates.manage',   'module' => 'certificates', 'description' => 'Design, issue, and revoke certificates'],
            ['name' => 'passes.verify',         'module' => 'passes',       'description' => 'Scan and verify event passes on event day'],
            ['name' => 'expenses.manage',       'module' => 'expenses',     'description' => 'Add, edit, and delete event expenses'],
            ['name' => 'expense_types.manage',  'module' => 'expenses',     'description' => 'Configure platform expense categories'],
            ['name' => 'reports.view',          'module' => 'reports',      'description' => 'View and export event analytics and reports'],
            ['name' => 'chatbot.manage',        'module' => 'chatbot',      'description' => 'Manage chatbot FAQs'],
            ['name' => 'student.participate',   'module' => 'student',      'description' => 'Register, join teams, submit projects, view marks & downloads'],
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
                'events.create', 'events.manage', 'participants.manage', 'submissions.manage',
                'results.calculate', 'reports.view', 'audit.view', 'certificates.manage', 'passes.verify',
            ],
            'teacher' => [
                'events.create', 'events.manage', 'participants.manage', 'submissions.manage',
                'rubrics.manage', 'judges.assign', 'results.calculate', 'labs.manage',
                'certificates.manage', 'passes.verify', 'expenses.manage', 'reports.view', 'chatbot.manage',
            ],
            'judge' => ['evaluations.score'],
            'student' => ['student.participate'],
            'verifier' => ['passes.verify'],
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
            ['setting_key' => 'platform_name',               'setting_value' => 'Drishya EventOS',    'setting_type' => 'string', 'description' => 'Platform display title'],
            ['setting_key' => 'inactivity_timeout_minutes',  'setting_value' => '30',                 'setting_type' => 'int',    'description' => 'Auto-logout inactivity timeout in minutes'],
            ['setting_key' => 'max_login_attempts',          'setting_value' => '5',                  'setting_type' => 'int',    'description' => 'Failed login attempts before temporary rate limit'],
            ['setting_key' => 'smtp_enabled',                'setting_value' => '0',                  'setting_type' => 'bool',   'description' => 'Enable optional SMTP email dispatch'],
            ['setting_key' => 'smtp_host',                   'setting_value' => 'smtp.gmail.com',     'setting_type' => 'string', 'description' => 'Gmail SMTP Host (smtp.gmail.com)'],
            ['setting_key' => 'smtp_port',                   'setting_value' => '587',                'setting_type' => 'int',    'description' => 'SMTP Port (587 for TLS)'],
            ['setting_key' => 'smtp_user',                   'setting_value' => '',                   'setting_type' => 'string', 'description' => 'Sender Gmail Address for OTP emails'],
            ['setting_key' => 'smtp_pass',                   'setting_value' => '',                   'setting_type' => 'string', 'description' => '16-char Google App Password (myaccount.google.com/apppasswords)'],
            ['setting_key' => 'allow_student_self_register', 'setting_value' => '1',                  'setting_type' => 'bool',   'description' => 'Allow participants to self-register accounts'],
            ['setting_key' => 'organization_tagline',        'setting_value' => 'Transforming Business Digitally', 'setting_type' => 'string', 'description' => 'Organization tagline for certificates and reports'],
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

<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Splits merged permissions into individual fine-grained actions,
 * creates per-user permission overrides (`user_permissions`),
 * migrates existing role assignments seamlessly, and locks Super Admin access.
 */
class GranularPermissionsAndUserOverrides extends Migration
{
    public function up()
    {
        // =====================================================================
        // SECTION 1: CREATE USER-SPECIFIC PERMISSION OVERRIDES TABLE
        // =====================================================================
        if (! $this->db->tableExists('user_permissions')) {
            $this->forge->addField([
                'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'user_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'permission_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'effect'        => ['type' => 'ENUM', 'constraint' => ['allow', 'deny'], 'default' => 'allow'],
                'updated_by'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_at'    => ['type' => 'DATETIME', 'null' => true],
                'updated_at'    => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['user_id', 'permission_id']);
            $this->forge->addKey('permission_id');
            $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
            $this->forge->addForeignKey('permission_id', 'permissions', 'id', 'CASCADE', 'CASCADE');
            $this->forge->addForeignKey('updated_by', 'users', 'id', 'SET NULL', 'CASCADE');
            $this->forge->createTable('user_permissions', true, [
                'ENGINE'          => 'InnoDB',
                'DEFAULT CHARSET' => 'utf8mb4',
                'COLLATE'         => 'utf8mb4_unicode_ci',
            ]);
        }

        // =====================================================================
        // SECTION 2: SEED INDIVIDUAL GRANULAR PERMISSIONS
        // =====================================================================
        $now         = date('Y-m-d H:i:s');
        $granularSet = [
            // Certificates (split Design / Issue / Revoke / View)
            ['name' => 'certificates.view',    'module' => 'certificates',  'description' => 'View certificate templates and issued certificates'],
            ['name' => 'certificates.design',  'module' => 'certificates',  'description' => 'Design and preview certificate templates'],
            ['name' => 'certificates.issue',   'module' => 'certificates',  'description' => 'Auto-generate and issue certificates'],
            ['name' => 'certificates.revoke',  'module' => 'certificates',  'description' => 'Revoke issued certificates'],

            // Events (split View / Create / Edit / Delete / Rounds / Topics & Rules)
            ['name' => 'events.view',          'module' => 'events',        'description' => 'View event directory and management workspace'],
            ['name' => 'events.create',        'module' => 'events',        'description' => 'Create new events and upload banners'],
            ['name' => 'events.edit',          'module' => 'events',        'description' => 'Edit event details and update event status'],
            ['name' => 'events.delete',        'module' => 'events',        'description' => 'Delete events'],
            ['name' => 'events.rounds',        'module' => 'events',        'description' => 'Configure, update, and delete evaluation rounds'],
            ['name' => 'events.topics_rules',  'module' => 'events',        'description' => 'Manage event rules and project topics'],

            // Registrations & KYC (split View / Approve / Reject)
            ['name' => 'participants.view',    'module' => 'registrations', 'description' => 'View participant registrations and KYC ID cards'],
            ['name' => 'participants.approve', 'module' => 'registrations', 'description' => 'Approve participant registrations'],
            ['name' => 'participants.reject',  'module' => 'registrations', 'description' => 'Reject participant registrations'],

            // Submissions & Integrity (split View / Lock-Reopen / Integrity Scan)
            ['name' => 'submissions.view',        'module' => 'submissions', 'description' => 'View and download project submissions'],
            ['name' => 'submissions.lock_reopen', 'module' => 'submissions', 'description' => 'Lock or reopen submissions after deadline'],
            ['name' => 'submissions.integrity',   'module' => 'submissions', 'description' => 'Run duplicate scans and verify repository commits'],

            // Evaluations, Rubrics & Judges (split Create-Edit / Delete / Create Judges / Assign Judges / Score)
            ['name' => 'rubrics.create_edit',  'module' => 'evaluations',   'description' => 'Create scoring rubrics and add criteria'],
            ['name' => 'rubrics.delete',       'module' => 'evaluations',   'description' => 'Delete rubric criteria'],
            ['name' => 'judges.create',        'module' => 'evaluations',   'description' => 'Create judge accounts'],
            ['name' => 'judges.assign',        'module' => 'evaluations',   'description' => 'Manually and automatically assign judges to projects'],
            ['name' => 'evaluations.score',    'module' => 'evaluations',   'description' => 'Evaluate assigned projects anonymously (Judge portal)'],

            // Results & Calibration (split View / Calculate / Reopen Eval / Publish)
            ['name' => 'results.view',         'module' => 'results',       'description' => 'View calculated marks, rankings, and calibration monitor'],
            ['name' => 'results.calculate',    'module' => 'results',       'description' => 'Run automated marks calculation and tie-breaking'],
            ['name' => 'results.reopen_eval',  'module' => 'results',       'description' => 'Unlock/reopen locked judge evaluations with audit reason'],
            ['name' => 'results.publish',      'module' => 'results',       'description' => 'Approve and publish official event results'],

            // Laboratories & 3D Seating (split View / Create & AI Image / Structure / Allocate)
            ['name' => 'labs.view',            'module' => 'laboratories',  'description' => 'View 3D laboratories and current seat allocations'],
            ['name' => 'labs.create',          'module' => 'laboratories',  'description' => 'Create laboratories and upload/analyze lab floor images'],
            ['name' => 'labs.structure',       'module' => 'laboratories',  'description' => 'Edit lab seat layout, station types, and chair rotations'],
            ['name' => 'labs.allocate',        'module' => 'laboratories',  'description' => 'Run auto/multi-lab allocation and manual seat assignment'],

            // Event Passes (split QR Scanner / Check-In Logs)
            ['name' => 'passes.scan',          'module' => 'passes',        'description' => 'Scan and verify event QR passes for gate check-in'],
            ['name' => 'passes.checkins_view', 'module' => 'passes',        'description' => 'View gate check-in logs and pass entry history'],

            // Expenses & Categories (split View / Create / Edit / Delete / Categories)
            ['name' => 'expenses.view',        'module' => 'expenses',      'description' => 'View event expenses, bill attachments, and PDF reports'],
            ['name' => 'expenses.create',      'module' => 'expenses',      'description' => 'Add new event expenses and attach bills'],
            ['name' => 'expenses.edit',        'module' => 'expenses',      'description' => 'Edit existing event expenses'],
            ['name' => 'expenses.delete',      'module' => 'expenses',      'description' => 'Delete event expenses'],
            ['name' => 'expense_types.manage', 'module' => 'expenses',      'description' => 'Configure platform expense categories'],

            // Reports (split View Analytics / Export Files)
            ['name' => 'reports.view',         'module' => 'reports',       'description' => 'View analytics charts and event reports'],
            ['name' => 'reports.export',       'module' => 'reports',       'description' => 'Export CSV and PDF analytics reports'],

            // AI Insights & Notifications
            ['name' => 'chatbot.manage',          'module' => 'chatbot',       'description' => 'Access AI Insights Studio and AI report exports'],
            ['name' => 'notifications.broadcast', 'module' => 'notifications', 'description' => 'Broadcast notifications to participants, roles, or events'],

            // Users, Colleges, Audit & Settings (split View / Create / Edit)
            ['name' => 'users.view',           'module' => 'users',         'description' => 'View platform user accounts and roles'],
            ['name' => 'users.create',         'module' => 'users',         'description' => 'Create new user accounts'],
            ['name' => 'users.edit',           'module' => 'users',         'description' => 'Edit user accounts, roles, and active status'],
            ['name' => 'colleges.manage',      'module' => 'colleges',      'description' => 'Add, edit, toggle, delete, and restore colleges'],
            ['name' => 'audit.view',           'module' => 'audit',         'description' => 'View platform audit and login security logs'],
            ['name' => 'settings.manage',      'module' => 'settings',      'description' => 'Configure platform settings and permissions (Super Admin locked)'],

            // Participant Capabilities (split Register & Teams / KYC & Submissions / Passes & Results)
            ['name' => 'student.register',     'module' => 'student',       'description' => 'Browse events, register, and manage teams'],
            ['name' => 'student.submit',       'module' => 'student',       'description' => 'Upload KYC IDs and submit/update projects'],
            ['name' => 'student.records',      'module' => 'student',       'description' => 'Download event passes, certificates, and view results'],
        ];

        foreach ($granularSet as $perm) {
            $existing = $this->db->table('permissions')->where('name', $perm['name'])->get()->getRowArray();
            if ($existing) {
                $this->db->table('permissions')->where('id', $existing['id'])->update([
                    'module'      => $perm['module'],
                    'description' => $perm['description'],
                ]);
            } else {
                $this->db->table('permissions')->insert($perm + ['created_at' => $now]);
            }
        }

        // =====================================================================
        // SECTION 3: EXPAND LEGACY MERGED ROLE_PERMISSIONS & REMOVE LEGACY KEYS
        // =====================================================================
        $permMap = array_column($this->db->table('permissions')->get()->getResultArray(), 'id', 'name');

        $expansionMap = [
            'users.manage'        => ['users.view', 'users.create', 'users.edit'],
            'events.create'       => ['events.view', 'events.create', 'events.edit'],
            'events.manage'       => ['events.view', 'events.edit', 'events.delete', 'events.rounds', 'events.topics_rules'],
            'participants.manage' => ['participants.view', 'participants.approve', 'participants.reject'],
            'submissions.manage'  => ['submissions.view', 'submissions.lock_reopen', 'submissions.integrity'],
            'rubrics.manage'      => ['rubrics.create_edit', 'rubrics.delete'],
            'results.calculate'   => ['results.view', 'results.calculate', 'results.reopen_eval', 'results.publish'],
            'labs.manage'         => ['labs.view', 'labs.create', 'labs.structure', 'labs.allocate'],
            'certificates.manage' => ['certificates.view', 'certificates.design', 'certificates.issue', 'certificates.revoke'],
            'passes.verify'       => ['passes.scan', 'passes.checkins_view'],
            'expenses.manage'     => ['expenses.view', 'expenses.create', 'expenses.edit', 'expenses.delete'],
            'reports.view'        => ['reports.view', 'reports.export'],
            'student.participate' => ['student.register', 'student.submit', 'student.records'],
        ];

        $legacyToDelete = [
            'users.manage',
            'events.manage',
            'participants.manage',
            'submissions.manage',
            'rubrics.manage',
            'labs.manage',
            'certificates.manage',
            'passes.verify',
            'expenses.manage',
            'student.participate',
        ];

        $roles = $this->db->table('roles')->get()->getResultArray();
        foreach ($roles as $r) {
            $roleId   = (int) $r['id'];
            $roleName = (string) $r['name'];

            if ($roleName === 'super_admin') {
                // Super Admin always holds every single permission (locked)
                foreach ($permMap as $pName => $pid) {
                    if (in_array($pName, $legacyToDelete, true)) {
                        continue;
                    }
                    if (! $this->db->table('role_permissions')->where(['role_id' => $roleId, 'permission_id' => $pid])->get()->getRowArray()) {
                        $this->db->table('role_permissions')->insert([
                            'role_id'       => $roleId,
                            'permission_id' => $pid,
                            'created_at'    => $now,
                        ]);
                    }
                }
                continue;
            }

            $currentRows  = $this->db->table('role_permissions')->where('role_id', $roleId)->get()->getResultArray();
            $currentIds   = array_map(static fn ($x) => (int) $x['permission_id'], $currentRows);
            $idToName     = array_flip($permMap);
            $toGrantNames = [];

            foreach ($currentIds as $pid) {
                $oldName = $idToName[$pid] ?? null;
                if ($oldName && isset($expansionMap[$oldName])) {
                    foreach ($expansionMap[$oldName] as $newName) {
                        $toGrantNames[] = $newName;
                    }
                }
            }

            // Preserve operational defaults for verifier & coordinators
            if ($roleName === 'verifier') {
                array_push($toGrantNames, 'labs.view', 'labs.create', 'labs.structure', 'labs.allocate');
            }
            if ($roleName === 'teacher' || $roleName === 'college_president') {
                $toGrantNames[] = 'notifications.broadcast';
            }

            foreach (array_unique($toGrantNames) as $newName) {
                $newPid = $permMap[$newName] ?? null;
                if (! $newPid) {
                    continue;
                }
                if (! in_array((int) $newPid, $currentIds, true)) {
                    $this->db->table('role_permissions')->insert([
                        'role_id'       => $roleId,
                        'permission_id' => (int) $newPid,
                        'created_at'    => $now,
                    ]);
                    $currentIds[] = (int) $newPid;
                }
            }
        }

        // Cleanly remove old merged permission records (cascade removes stale links)
        $this->db->table('permissions')->whereIn('name', $legacyToDelete)->delete();
    }

    public function down()
    {
        $this->forge->dropTable('user_permissions', true);
    }
}

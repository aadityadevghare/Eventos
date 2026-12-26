<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Splits every remaining composite permission into strictly single-action
 * atomic permissions (1 feature action = 1 permission, zero combined "and" rules).
 */
class FullyAtomicPermissions extends Migration
{
    public function up()
    {
        $now = date('Y-m-d H:i:s');

        $atomicPerms = [
            // Audit
            ['name' => 'audit.logs_view',  'module' => 'audit', 'description' => 'View platform audit logs'],
            ['name' => 'audit.login_view', 'module' => 'audit', 'description' => 'View login security logs'],

            // Certificates (7 individual permissions)
            ['name' => 'certificates.view',          'module' => 'certificates', 'description' => 'View issued certificates'],
            ['name' => 'certificates.template_view', 'module' => 'certificates', 'description' => 'View certificate templates'],
            ['name' => 'certificates.design',        'module' => 'certificates', 'description' => 'Create certificate templates'],
            ['name' => 'certificates.preview',       'module' => 'certificates', 'description' => 'Preview certificate templates'],
            ['name' => 'certificates.issue',         'module' => 'certificates', 'description' => 'Generate event certificates'],
            ['name' => 'certificates.download',      'module' => 'certificates', 'description' => 'Download certificate PDFs'],
            ['name' => 'certificates.revoke',        'module' => 'certificates', 'description' => 'Revoke issued certificates'],

            // Colleges (6 individual permissions)
            ['name' => 'colleges.view',    'module' => 'colleges', 'description' => 'View colleges list'],
            ['name' => 'colleges.create',  'module' => 'colleges', 'description' => 'Add new college'],
            ['name' => 'colleges.edit',    'module' => 'colleges', 'description' => 'Edit college details'],
            ['name' => 'colleges.toggle',  'module' => 'colleges', 'description' => 'Toggle college active status'],
            ['name' => 'colleges.delete',  'module' => 'colleges', 'description' => 'Delete college'],
            ['name' => 'colleges.restore', 'module' => 'colleges', 'description' => 'Restore deleted college'],

            // Events (12 individual permissions)
            ['name' => 'events.view',            'module' => 'events', 'description' => 'View events directory'],
            ['name' => 'events.manage_view',     'module' => 'events', 'description' => 'Open event workspace'],
            ['name' => 'events.create',          'module' => 'events', 'description' => 'Create new event'],
            ['name' => 'events.edit',            'module' => 'events', 'description' => 'Edit event details'],
            ['name' => 'events.status',          'module' => 'events', 'description' => 'Update event status'],
            ['name' => 'events.delete',          'module' => 'events', 'description' => 'Delete event'],
            ['name' => 'events.rounds_add',      'module' => 'events', 'description' => 'Add evaluation round'],
            ['name' => 'events.rounds_edit',     'module' => 'events', 'description' => 'Edit evaluation round'],
            ['name' => 'events.rounds_delete',   'module' => 'events', 'description' => 'Delete evaluation round'],
            ['name' => 'events.rules_add',       'module' => 'events', 'description' => 'Add event rule'],
            ['name' => 'events.rules_delete',    'module' => 'events', 'description' => 'Delete event rule'],
            ['name' => 'events.topics_add',      'module' => 'events', 'description' => 'Add project topic'],
            ['name' => 'events.topics_generate', 'module' => 'events', 'description' => 'Generate project topics'],

            // Registrations & KYC (4 individual permissions)
            ['name' => 'participants.view',     'module' => 'registrations', 'description' => 'View participant registrations'],
            ['name' => 'participants.kyc_view', 'module' => 'registrations', 'description' => 'View participant KYC ID'],
            ['name' => 'participants.approve',  'module' => 'registrations', 'description' => 'Approve participant registration'],
            ['name' => 'participants.reject',   'module' => 'registrations', 'description' => 'Reject participant registration'],

            // Submissions & Integrity (7 individual permissions)
            ['name' => 'submissions.view',              'module' => 'submissions', 'description' => 'View project submissions'],
            ['name' => 'submissions.download',          'module' => 'submissions', 'description' => 'Download submission files'],
            ['name' => 'submissions.lock',              'module' => 'submissions', 'description' => 'Lock submission'],
            ['name' => 'submissions.reopen',            'module' => 'submissions', 'description' => 'Reopen locked submission'],
            ['name' => 'submissions.duplicate_scan',    'module' => 'submissions', 'description' => 'Scan submission duplicates'],
            ['name' => 'submissions.duplicate_resolve', 'module' => 'submissions', 'description' => 'Resolve duplicate flag'],
            ['name' => 'submissions.repo_verify',       'module' => 'submissions', 'description' => 'Verify repository commit'],

            // Evaluations, Rubrics & Judges (8 individual permissions)
            ['name' => 'rubrics.view',            'module' => 'evaluations', 'description' => 'View rubrics overview'],
            ['name' => 'rubrics.create',          'module' => 'evaluations', 'description' => 'Create scoring rubric'],
            ['name' => 'rubrics.criteria_add',    'module' => 'evaluations', 'description' => 'Add rubric criterion'],
            ['name' => 'rubrics.criteria_delete', 'module' => 'evaluations', 'description' => 'Delete rubric criterion'],
            ['name' => 'judges.create',           'module' => 'evaluations', 'description' => 'Create judge account'],
            ['name' => 'judges.assign',           'module' => 'evaluations', 'description' => 'Assign judge manually'],
            ['name' => 'judges.auto_assign',      'module' => 'evaluations', 'description' => 'Auto-assign round judges'],
            ['name' => 'evaluations.score',       'module' => 'evaluations', 'description' => 'Evaluate assigned projects'],

            // Results & Calibration (4 individual permissions)
            ['name' => 'results.view',        'module' => 'results', 'description' => 'View rankings overview'],
            ['name' => 'results.calculate',   'module' => 'results', 'description' => 'Run marks calculation'],
            ['name' => 'results.reopen_eval', 'module' => 'results', 'description' => 'Reopen judge evaluation'],
            ['name' => 'results.publish',     'module' => 'results', 'description' => 'Publish official results'],

            // Laboratories & 3D Seating (13 individual permissions)
            ['name' => 'labs.view',           'module' => 'laboratories', 'description' => 'View 3D laboratories'],
            ['name' => 'labs.create',         'module' => 'laboratories', 'description' => 'Create laboratory'],
            ['name' => 'labs.image_analyze',  'module' => 'laboratories', 'description' => 'Analyze uploaded lab photo'],
            ['name' => 'labs.structure_edit', 'module' => 'laboratories', 'description' => 'Edit lab grid layout'],
            ['name' => 'labs.seat_toggle',    'module' => 'laboratories', 'description' => 'Toggle seat availability'],
            ['name' => 'labs.seat_type',      'module' => 'laboratories', 'description' => 'Change seat role type'],
            ['name' => 'labs.seat_rotate',    'module' => 'laboratories', 'description' => 'Rotate seat orientation'],
            ['name' => 'labs.seat_move',      'module' => 'laboratories', 'description' => 'Move seat in 3D'],
            ['name' => 'labs.seat_add',       'module' => 'laboratories', 'description' => 'Add workstation seat'],
            ['name' => 'labs.auto_allocate',  'module' => 'laboratories', 'description' => 'Run single-lab allocation'],
            ['name' => 'labs.multi_allocate', 'module' => 'laboratories', 'description' => 'Run multi-lab allocation'],
            ['name' => 'labs.manual_assign',  'module' => 'laboratories', 'description' => 'Assign seat manually'],
            ['name' => 'labs.unassign',       'module' => 'laboratories', 'description' => 'Clear occupied seat'],

            // Event Passes (3 individual permissions)
            ['name' => 'passes.scanner_view',  'module' => 'passes', 'description' => 'Open QR pass scanner'],
            ['name' => 'passes.scan_checkin',  'module' => 'passes', 'description' => 'Check in scanned pass'],
            ['name' => 'passes.checkins_view', 'module' => 'passes', 'description' => 'View gate check-in logs'],

            // Expenses & Expense Categories (9 individual permissions)
            ['name' => 'expenses.view',            'module' => 'expenses', 'description' => 'View event expenses'],
            ['name' => 'expenses.attachment_view', 'module' => 'expenses', 'description' => 'View expense bill file'],
            ['name' => 'expenses.export_pdf',      'module' => 'expenses', 'description' => 'Export expense PDF report'],
            ['name' => 'expenses.create',          'module' => 'expenses', 'description' => 'Add event expense'],
            ['name' => 'expenses.edit',            'module' => 'expenses', 'description' => 'Edit event expense'],
            ['name' => 'expenses.delete',          'module' => 'expenses', 'description' => 'Delete event expense'],
            ['name' => 'expense_types.view',       'module' => 'expenses', 'description' => 'View expense categories'],
            ['name' => 'expense_types.create',     'module' => 'expenses', 'description' => 'Create expense category'],
            ['name' => 'expense_types.edit',       'module' => 'expenses', 'description' => 'Edit expense category'],

            // Reports (3 individual permissions)
            ['name' => 'reports.view',       'module' => 'reports', 'description' => 'View analytics reports'],
            ['name' => 'reports.export_csv', 'module' => 'reports', 'description' => 'Export CSV reports'],
            ['name' => 'reports.export_pdf', 'module' => 'reports', 'description' => 'Export PDF reports'],

            // AI Insights & Notifications (2 individual permissions)
            ['name' => 'chatbot.studio',          'module' => 'chatbot',       'description' => 'Open AI Insights Studio'],
            ['name' => 'notifications.broadcast', 'module' => 'notifications', 'description' => 'Broadcast platform alerts'],

            // Users & Platform Governance (5 individual permissions)
            ['name' => 'users.view',      'module' => 'users',    'description' => 'View user accounts'],
            ['name' => 'users.create',    'module' => 'users',    'description' => 'Create user account'],
            ['name' => 'users.edit',      'module' => 'users',    'description' => 'Edit user account'],
            ['name' => 'users.toggle',    'module' => 'users',    'description' => 'Toggle user active status'],
            ['name' => 'settings.manage', 'module' => 'settings', 'description' => 'Configure settings (Locked)'],

            // Student / Participant (11 individual permissions)
            ['name' => 'student.events_browse',       'module' => 'student', 'description' => 'Browse available events'],
            ['name' => 'student.event_register',      'module' => 'student', 'description' => 'Register for event'],
            ['name' => 'student.teams_view',          'module' => 'student', 'description' => 'View participant teams'],
            ['name' => 'student.teams_add_member',    'module' => 'student', 'description' => 'Add team member'],
            ['name' => 'student.teams_remove_member', 'module' => 'student', 'description' => 'Remove team member'],
            ['name' => 'student.kyc_submit',          'module' => 'student', 'description' => 'Upload KYC college ID'],
            ['name' => 'student.submission_view',     'module' => 'student', 'description' => 'View own submissions'],
            ['name' => 'student.submission_submit',   'module' => 'student', 'description' => 'Submit project files'],
            ['name' => 'student.passes_view',         'module' => 'student', 'description' => 'View own event passes'],
            ['name' => 'student.results_view',        'module' => 'student', 'description' => 'View published results'],
            ['name' => 'student.certificates_view',   'module' => 'student', 'description' => 'View own certificates'],
        ];

        foreach ($atomicPerms as $perm) {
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

        $permMap  = array_column($this->db->table('permissions')->get()->getResultArray(), 'id', 'name');
        $idToName = array_flip($permMap);

        // Expand any previous composite permissions cleanly across BOTH role_permissions and user_permissions
        $expand = [
            'audit.view'                => ['audit.logs_view', 'audit.login_view'],
            'certificates.view'         => ['certificates.view', 'certificates.template_view', 'certificates.download'],
            'certificates.design'       => ['certificates.design', 'certificates.preview'],
            'events.view'               => ['events.view', 'events.manage_view'],
            'events.edit'               => ['events.edit', 'events.status'],
            'events.rounds'             => ['events.rounds_add', 'events.rounds_edit', 'events.rounds_delete'],
            'events.topics_rules'       => ['events.rules_add', 'events.rules_delete', 'events.topics_add', 'events.topics_generate'],
            'participants.view'         => ['participants.view', 'participants.kyc_view'],
            'submissions.view'          => ['submissions.view', 'submissions.download'],
            'submissions.lock_reopen'   => ['submissions.lock', 'submissions.reopen'],
            'submissions.integrity'     => ['submissions.duplicate_scan', 'submissions.duplicate_resolve', 'submissions.repo_verify'],
            'rubrics.create_edit'       => ['rubrics.view', 'rubrics.create', 'rubrics.criteria_add'],
            'rubrics.delete'            => ['rubrics.criteria_delete'],
            'judges.assign'             => ['judges.assign', 'judges.auto_assign'],
            'labs.create'               => ['labs.create', 'labs.image_analyze'],
            'labs.structure'            => ['labs.structure_edit', 'labs.seat_toggle', 'labs.seat_type', 'labs.seat_rotate', 'labs.seat_move', 'labs.seat_add'],
            'labs.allocate'             => ['labs.auto_allocate', 'labs.multi_allocate', 'labs.manual_assign', 'labs.unassign'],
            'passes.scan'               => ['passes.scanner_view', 'passes.scan_checkin'],
            'expenses.view'             => ['expenses.view', 'expenses.attachment_view', 'expenses.export_pdf'],
            'expense_types.manage'      => ['expense_types.view', 'expense_types.create', 'expense_types.edit'],
            'reports.export'            => ['reports.export_csv', 'reports.export_pdf'],
            'chatbot.manage'            => ['chatbot.studio'],
            'users.edit'                => ['users.edit', 'users.toggle'],
            'colleges.manage'           => ['colleges.view', 'colleges.create', 'colleges.edit', 'colleges.toggle', 'colleges.delete', 'colleges.restore'],
            'student.register'          => ['student.events_browse', 'student.event_register', 'student.teams_view', 'student.teams_add_member', 'student.teams_remove_member'],
            'student.submit'            => ['student.kyc_submit', 'student.submission_view', 'student.submission_submit'],
            'student.records'           => ['student.passes_view', 'student.results_view', 'student.certificates_view'],
        ];

        $obsolete = [
            'audit.view', 'certificates.preview',
            // Keep certificates.preview! Only delete truly merged old keys:
        ];
        $obsolete = [
            'audit.view',
            'events.rounds',
            'events.topics_rules',
            'submissions.lock_reopen',
            'submissions.integrity',
            'rubrics.create_edit',
            'rubrics.delete',
            'labs.structure',
            'labs.allocate',
            'passes.scan',
            'expense_types.manage',
            'reports.export',
            'chatbot.manage',
            'colleges.manage',
            'student.register',
            'student.submit',
            'student.records',
        ];

        // Expand role_permissions
        foreach ($this->db->table('roles')->get()->getResultArray() as $r) {
            $rid      = (int) $r['id'];
            $roleName = (string) $r['name'];

            if ($roleName === 'super_admin') {
                foreach ($permMap as $pName => $pid) {
                    if (in_array($pName, $obsolete, true)) {
                        continue;
                    }
                    if (! $this->db->table('role_permissions')->where(['role_id' => $rid, 'permission_id' => $pid])->get()->getRowArray()) {
                        $this->db->table('role_permissions')->insert(['role_id' => $rid, 'permission_id' => $pid, 'created_at' => $now]);
                    }
                }
                continue;
            }

            $existingIds = array_map(static fn ($x) => (int) $x['permission_id'], $this->db->table('role_permissions')->where('role_id', $rid)->get()->getResultArray());
            foreach ($existingIds as $pid) {
                $oldName = $idToName[$pid] ?? null;
                if ($oldName && isset($expand[$oldName])) {
                    foreach ($expand[$oldName] as $newName) {
                        $newPid = $permMap[$newName] ?? null;
                        if ($newPid && ! in_array((int) $newPid, $existingIds, true)) {
                            $this->db->table('role_permissions')->insert(['role_id' => $rid, 'permission_id' => (int) $newPid, 'created_at' => $now]);
                            $existingIds[] = (int) $newPid;
                        }
                    }
                }
            }
        }

        // Expand any existing user_permissions overrides too
        if ($this->db->tableExists('user_permissions')) {
            foreach ($this->db->table('user_permissions')->get()->getResultArray() as $up) {
                $oldName = $idToName[(int) $up['permission_id']] ?? null;
                if ($oldName && isset($expand[$oldName])) {
                    foreach ($expand[$oldName] as $newName) {
                        $newPid = $permMap[$newName] ?? null;
                        if (! $newPid) {
                            continue;
                        }
                        if (! $this->db->table('user_permissions')->where(['user_id' => $up['user_id'], 'permission_id' => $newPid])->get()->getRowArray()) {
                            $this->db->table('user_permissions')->insert([
                                'user_id'       => (int) $up['user_id'],
                                'permission_id' => (int) $newPid,
                                'effect'        => $up['effect'],
                                'updated_by'    => $up['updated_by'],
                                'created_at'    => $now,
                                'updated_at'    => $now,
                            ]);
                        }
                    }
                }
            }
        }

        // Delete obsolete composite permission keys cleanly
        $this->db->table('permissions')->whereIn('name', $obsolete)->delete();
    }

    public function down()
    {
        // Non-destructive atomic expansion
    }
}

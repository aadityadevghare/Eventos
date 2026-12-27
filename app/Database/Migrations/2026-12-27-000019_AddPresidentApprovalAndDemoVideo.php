<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddPresidentApprovalAndDemoVideo extends Migration
{
    public function up()
    {
        // 1. Event Super Admin Approval Gate fields
        $eventCols = [];
        if (! $this->db->fieldExists('approval_status', 'events')) {
            $eventCols['approval_status'] = [
                'type'       => 'ENUM',
                'constraint' => ['pending_approval', 'approved', 'rejected'],
                'default'    => 'approved',
                'after'      => 'status',
            ];
        }
        if (! $this->db->fieldExists('requested_status', 'events')) {
            $eventCols['requested_status'] = [
                'type'       => 'VARCHAR',
                'constraint' => 40,
                'null'       => true,
                'after'      => 'approval_status',
            ];
        }
        if (! $this->db->fieldExists('approved_by', 'events')) {
            $eventCols['approved_by'] = [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'requested_status',
            ];
        }
        if (! $this->db->fieldExists('approved_at', 'events')) {
            $eventCols['approved_at'] = [
                'type'  => 'DATETIME',
                'null'  => true,
                'after' => 'approved_by',
            ];
        }
        if (! $this->db->fieldExists('approval_remarks', 'events')) {
            $eventCols['approval_remarks'] = [
                'type'  => 'TEXT',
                'null'  => true,
                'after' => 'approved_at',
            ];
        }
        if ($eventCols !== []) {
            $this->forge->addColumn('events', $eventCols);
        }

        // 2. Project Submission Demo Video + College President Verification & Judge Forwarding fields
        $subCols = [];
        if (! $this->db->fieldExists('demo_video_url', 'project_submissions')) {
            $subCols['demo_video_url'] = [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
                'after'      => 'extra_repo_urls',
            ];
        }
        if (! $this->db->fieldExists('president_verification_status', 'project_submissions')) {
            $subCols['president_verification_status'] = [
                'type'       => 'ENUM',
                'constraint' => ['pending', 'verified', 'forwarded_to_judge', 'rejected'],
                'default'    => 'pending',
                'after'      => 'status',
            ];
        }
        if (! $this->db->fieldExists('verified_by', 'project_submissions')) {
            $subCols['verified_by'] = [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'president_verification_status',
            ];
        }
        if (! $this->db->fieldExists('verified_at', 'project_submissions')) {
            $subCols['verified_at'] = [
                'type'  => 'DATETIME',
                'null'  => true,
                'after' => 'verified_by',
            ];
        }
        if (! $this->db->fieldExists('forwarded_to_judge_by', 'project_submissions')) {
            $subCols['forwarded_to_judge_by'] = [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
                'null'       => true,
                'after'      => 'verified_at',
            ];
        }
        if (! $this->db->fieldExists('forwarded_to_judge_at', 'project_submissions')) {
            $subCols['forwarded_to_judge_at'] = [
                'type'  => 'DATETIME',
                'null'  => true,
                'after' => 'forwarded_to_judge_by',
            ];
        }
        if (! $this->db->fieldExists('president_remarks', 'project_submissions')) {
            $subCols['president_remarks'] = [
                'type'  => 'TEXT',
                'null'  => true,
                'after' => 'forwarded_to_judge_at',
            ];
        }
        if ($subCols !== []) {
            $this->forge->addColumn('project_submissions', $subCols);
        }

        // 3. Submission versions demo_video_url
        if (! $this->db->fieldExists('demo_video_url', 'submission_versions')) {
            $this->forge->addColumn('submission_versions', [
                'demo_video_url' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'after'      => 'github_repo_url',
                ],
            ]);
        }

        // 4. Extend submission_files.file_type enum to support 'demo_video' (MySQL/MariaDB)
        if ($this->db->DBDriver === 'MySQLi') {
            $this->db->query(
                "ALTER TABLE submission_files MODIFY COLUMN file_type ENUM('documentation','presentation','source_archive','supporting','demo_video') NOT NULL DEFAULT 'documentation'"
            );
        }

        // Backfill legacy submissions that already have judge assignments as forwarded_to_judge
        if ($this->db->tableExists('judge_assignments') && $this->db->tableExists('project_submissions')) {
            $this->db->query(
                "UPDATE project_submissions ps SET ps.president_verification_status = 'forwarded_to_judge' WHERE EXISTS (SELECT 1 FROM judge_assignments ja WHERE ja.submission_id = ps.id)"
            );
        }

        // 5. Register granular permissions & grant College President judge-forwarding permissions
        $now = date('Y-m-d H:i:s');
        if ($this->db->tableExists('permissions') && $this->db->tableExists('roles') && $this->db->tableExists('role_permissions')) {
            $newPerms = [
                ['name' => 'events.approve',             'module' => 'events',      'description' => 'Approve or reject College President events before public posting'],
                ['name' => 'submissions.verify_forward', 'module' => 'submissions', 'description' => 'Verify participant submissions and forward them to judges'],
            ];
            foreach ($newPerms as $p) {
                if (! $this->db->table('permissions')->where('name', $p['name'])->get()->getRowArray()) {
                    $p['created_at'] = $now;
                    $this->db->table('permissions')->insert($p);
                }
            }

            $roles = array_column($this->db->table('roles')->get()->getResultArray(), 'id', 'name');
            $perms = array_column($this->db->table('permissions')->get()->getResultArray(), 'id', 'name');

            $grants = [
                'super_admin' => ['events.approve', 'submissions.verify_forward'],
                'college_president' => [
                    'submissions.verify_forward',
                    'submissions.lock',
                    'submissions.reopen',
                    'rubrics.view',
                    'judges.assign',
                    'judges.auto_assign',
                ],
            ];

            foreach ($grants as $roleName => $permNames) {
                $rid = $roles[$roleName] ?? null;
                if (! $rid) {
                    continue;
                }
                foreach ($permNames as $pName) {
                    $pid = $perms[$pName] ?? null;
                    if (! $pid) {
                        continue;
                    }
                    $exists = $this->db->table('role_permissions')
                        ->where(['role_id' => $rid, 'permission_id' => $pid])
                        ->get()
                        ->getRowArray();
                    if (! $exists) {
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
        // Non-destructive down migration to preserve audit integrity
    }
}

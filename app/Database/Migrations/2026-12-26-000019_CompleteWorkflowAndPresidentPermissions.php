<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// =============================================================================
// MIGRATION 000019: PRESIDENT JUDGE PERMISSIONS & DEFAULT WORKFLOW TEMPLATES
// =============================================================================
class CompleteWorkflowAndPresidentPermissions extends Migration
{
    public function up()
    {
        $now = date('Y-m-d H:i:s');

        // ---------------------------------------------------------------------
        // 1. Grant College President Role Full Judging, Rubric & Submission Tools
        // ---------------------------------------------------------------------
        if ($this->db->tableExists('roles') && $this->db->tableExists('permissions') && $this->db->tableExists('role_permissions')) {
            $presRole = $this->db->table('roles')->where('name', 'college_president')->get()->getRowArray();
            if ($presRole) {
                $roleId    = (int) $presRole['id'];
                $permNames = [
                    'rubrics.view',
                    'rubrics.create',
                    'rubrics.criteria_add',
                    'rubrics.criteria_delete',
                    'judges.create',
                    'judges.assign',
                    'judges.auto_assign',
                    'submissions.lock',
                    'submissions.reopen',
                    'results.reopen_eval',
                ];

                foreach ($permNames as $pName) {
                    $perm = $this->db->table('permissions')->where('name', $pName)->get()->getRowArray();
                    if (! $perm) {
                        continue;
                    }
                    $exists = $this->db->table('role_permissions')
                        ->where(['role_id' => $roleId, 'permission_id' => (int) $perm['id']])
                        ->countAllResults();
                    if ($exists === 0) {
                        $this->db->table('role_permissions')->insert([
                            'role_id'       => $roleId,
                            'permission_id' => (int) $perm['id'],
                            'created_at'    => $now,
                        ]);
                    }
                }
            }
        }

        // Resolve earliest valid active user ID to satisfy non-null created_by constraints
        $firstUser = $this->db->table('users')->select('id')->orderBy('id', 'ASC')->limit(1)->get()->getRowArray();
        $creatorId = $firstUser ? (int) $firstUser['id'] : 0;

        // ---------------------------------------------------------------------
        // 2. Ensure Default Reusable Scoring Rubric Exists & Link Unassigned Rounds
        // ---------------------------------------------------------------------
        if ($creatorId > 0 && $this->db->tableExists('evaluation_rubrics') && $this->db->tableExists('rubric_criteria')) {
            $existingTpl = $this->db->table('evaluation_rubrics')->where('is_template', 1)->orderBy('id', 'ASC')->get()->getRowArray();
            if (! $existingTpl) {
                $this->db->table('evaluation_rubrics')->insert([
                    'event_id'        => null,
                    'title'           => 'Standard Hackathon & Innovation Evaluation Rubric',
                    'description'     => 'Default 100-point rubric balancing innovation, technical execution, usability, feasibility, and pitch clarity.',
                    'is_template'     => 1,
                    'total_max_marks' => 100.00,
                    'created_by'      => $creatorId,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ]);
                $rubricId = (int) $this->db->insertID();

                $criteria = [
                    ['Innovation & Originality',       'Novelty of idea, creative problem framing, and differentiation.', '20-25 Exceptional novelty · 12-19 Solid approach · 0-11 Derivative', 25.00, 25.00, 1],
                    ['Technical Architecture & Code',  'Code quality, clean MVC/system architecture, security, and scalability.', '20-25 Production grade · 12-19 Functional build · 0-11 Prototype only', 25.00, 25.00, 2],
                    ['Problem Solving & Feasibility',  'Real-world impact, practical deployability, and completeness.', '16-20 Solves core issue cleanly · 9-15 Partial scope · 0-8 Unclear fit', 20.00, 20.00, 3],
                    ['UI / UX & Usability',            'Interface responsiveness, visual clarity, and workflow smoothness.', '12-15 Polished UI · 7-11 Clean layout · 0-6 Rough presentation', 15.00, 15.00, 4],
                    ['Presentation & Demo Clarity',    'Live demonstration stability, documentation, and Q&A articulation.', '12-15 Crisp demo & Q&A · 7-11 Clear summary · 0-6 Incomplete demo', 15.00, 15.00, 5],
                ];

                foreach ($criteria as [$name, $desc, $guide, $max, $weight, $sort]) {
                    $this->db->table('rubric_criteria')->insert([
                        'rubric_id'         => $rubricId,
                        'criterion_name'    => $name,
                        'description'       => $desc,
                        'scoring_guideline' => $guide,
                        'max_marks'         => $max,
                        'weightage'         => $weight,
                        'sort_order'        => $sort,
                        'created_at'        => $now,
                        'updated_at'        => $now,
                    ]);
                }
            } else {
                $rubricId = (int) $existingTpl['id'];
            }

            if ($this->db->tableExists('event_rounds')) {
                $this->db->table('event_rounds')
                    ->where('rubric_id IS NULL', null, false)
                    ->update(['rubric_id' => $rubricId, 'updated_at' => $now]);
            }
        }

        // ---------------------------------------------------------------------
        // 3. Ensure Default Official Certificate Template Exists
        // ---------------------------------------------------------------------
        if ($creatorId > 0 && $this->db->tableExists('certificate_templates')) {
            if ($this->db->table('certificate_templates')->countAllResults() === 0) {
                $this->db->table('certificate_templates')->insert([
                    'event_id'        => null,
                    'title'           => 'OUTPLAY Official Credential Template',
                    'category'        => 'participation',
                    'signatory_name'  => 'College President',
                    'signatory_title' => 'Head of Institution & Event Chair',
                    'header_text'     => 'CERTIFICATE OF ACHIEVEMENT',
                    'body_template'   => 'This is to proudly certify that {{holder_name}} representing {{college_name}} (Team: {{team_name}}) successfully competed in {{event_name}} and achieved {{achievement_title}}.',
                    'primary_color'   => '#0B0B10',
                    'accent_color'    => '#D9222A',
                    'is_default'      => 1,
                    'created_by'      => $creatorId,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ]);
            }
        }
    }

    public function down()
    {
        // Intentionally preserved so active templates and president permissions remain intact.
    }
}

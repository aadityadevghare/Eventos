<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migration: Adds draft saving, shortlist bookmarking, special award
 * nominations, blind recusal, AI copilot cache, and pitch timer notes
 * to judge_assignments.
 */
class EnhanceJudgingWorkflows extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('judge_assignments')) {
            // Add 'recused' state to assignment_status enum
            $this->db->query(
                "ALTER TABLE `judge_assignments` MODIFY COLUMN `assignment_status` ENUM('assigned','in_progress','submitted','reopened','recused') NOT NULL DEFAULT 'assigned'"
            );

            $cols = [];
            if (! $this->db->fieldExists('is_shortlisted', 'judge_assignments')) {
                $cols['is_shortlisted'] = [
                    'type'       => 'TINYINT',
                    'constraint' => 1,
                    'default'    => 0,
                    'after'      => 'assignment_status',
                ];
            }
            if (! $this->db->fieldExists('nomination_tag', 'judge_assignments')) {
                $cols['nomination_tag'] = [
                    'type'       => 'VARCHAR',
                    'constraint' => 80,
                    'null'       => true,
                    'after'      => 'is_shortlisted',
                ];
            }
            if (! $this->db->fieldExists('recusal_reason', 'judge_assignments')) {
                $cols['recusal_reason'] = [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'after'      => 'nomination_tag',
                ];
            }
            if (! $this->db->fieldExists('recused_at', 'judge_assignments')) {
                $cols['recused_at'] = [
                    'type'  => 'DATETIME',
                    'null'  => true,
                    'after' => 'recusal_reason',
                ];
            }
            if (! $this->db->fieldExists('draft_saved_at', 'judge_assignments')) {
                $cols['draft_saved_at'] = [
                    'type'  => 'DATETIME',
                    'null'  => true,
                    'after' => 'recused_at',
                ];
            }
            if (! $this->db->fieldExists('pitch_notes', 'judge_assignments')) {
                $cols['pitch_notes'] = [
                    'type'  => 'TEXT',
                    'null'  => true,
                    'after' => 'draft_saved_at',
                ];
            }
            if (! $this->db->fieldExists('ai_copilot_summary', 'judge_assignments')) {
                $cols['ai_copilot_summary'] = [
                    'type'  => 'LONGTEXT',
                    'null'  => true,
                    'after' => 'pitch_notes',
                ];
            }
            if (! $this->db->fieldExists('ai_generated_at', 'judge_assignments')) {
                $cols['ai_generated_at'] = [
                    'type'  => 'DATETIME',
                    'null'  => true,
                    'after' => 'ai_copilot_summary',
                ];
            }

            if ($cols !== []) {
                $this->forge->addColumn('judge_assignments', $cols);
            }
        }
    }

    public function down()
    {
        if ($this->db->tableExists('judge_assignments')) {
            foreach (['is_shortlisted', 'nomination_tag', 'recusal_reason', 'recused_at', 'draft_saved_at', 'pitch_notes', 'ai_copilot_summary', 'ai_generated_at'] as $col) {
                if ($this->db->fieldExists($col, 'judge_assignments')) {
                    $this->forge->dropColumn('judge_assignments', $col);
                }
            }
        }
    }
}

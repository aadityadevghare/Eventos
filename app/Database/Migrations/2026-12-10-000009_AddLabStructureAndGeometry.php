<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migration: Adds structural layout metadata on laboratories and exact 3D
 * position/facing geometry columns on laboratory_seats.
 */
class AddLabStructureAndGeometry extends Migration
{
    // =========================================================================
    // UP MIGRATION: ADD STRUCTURE LAYOUT & SEAT GEOMETRY COLUMNS
    // =========================================================================
    public function up()
    {
        if (! $this->db->fieldExists('layout_type', 'laboratories')) {
            $this->forge->addColumn('laboratories', [
                'layout_type' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 50,
                    'default'    => 'classroom_rows',
                    'after'      => 'ai_analysis_json',
                ],
                'layout_config' => [
                    'type'  => 'LONGTEXT',
                    'null'  => true,
                    'after' => 'layout_type',
                ],
            ]);
        }

        if (! $this->db->fieldExists('facing', 'laboratory_seats')) {
            $this->forge->addColumn('laboratory_seats', [
                'facing' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 10,
                    'default'    => 'north',
                    'after'      => 'col_num',
                ],
                'pos_x' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '7,2',
                    'null'       => true,
                    'after'      => 'facing',
                ],
                'pos_z' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '7,2',
                    'null'       => true,
                    'after'      => 'pos_x',
                ],
            ]);
        }
    }

    // =========================================================================
    // DOWN MIGRATION: ROLLBACK STRUCTURE & GEOMETRY COLUMNS
    // =========================================================================
    public function down()
    {
        foreach (['layout_type', 'layout_config'] as $col) {
            if ($this->db->fieldExists($col, 'laboratories')) {
                $this->forge->dropColumn('laboratories', $col);
            }
        }

        foreach (['facing', 'pos_x', 'pos_z'] as $col) {
            if ($this->db->fieldExists($col, 'laboratory_seats')) {
                $this->forge->dropColumn('laboratory_seats', $col);
            }
        }
    }
}

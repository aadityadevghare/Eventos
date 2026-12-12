<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class EnhanceLaboratoriesForImagesAndCoreZones extends Migration
{
    public function up()
    {
        if (! $this->db->fieldExists('lab_image_path', 'laboratories')) {
            $this->forge->addColumn('laboratories', [
                'lab_image_path' => [
                    'type'       => 'VARCHAR',
                    'constraint' => 255,
                    'null'       => true,
                    'after'      => 'floor',
                ],
            ]);
        }

        $this->db->query("ALTER TABLE `laboratory_seats` MODIFY `seat_type` ENUM('participant','judge','core_committee','disabled') NOT NULL DEFAULT 'participant'");
        $this->db->query("ALTER TABLE `laboratory_allocations` MODIFY `assignee_type` ENUM('participant','team','judge','core_committee') NOT NULL DEFAULT 'participant'");
    }

    public function down()
    {
        $this->db->query("ALTER TABLE `laboratory_allocations` MODIFY `assignee_type` ENUM('participant','team','judge') NOT NULL DEFAULT 'participant'");
        $this->db->query("ALTER TABLE `laboratory_seats` MODIFY `seat_type` ENUM('participant','judge','disabled') NOT NULL DEFAULT 'participant'");

        if ($this->db->fieldExists('lab_image_path', 'laboratories')) {
            $this->forge->dropColumn('laboratories', 'lab_image_path');
        }
    }
}

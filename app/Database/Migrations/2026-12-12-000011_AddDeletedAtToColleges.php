<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddDeletedAtToColleges extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('colleges') && ! $this->db->fieldExists('deleted_at', 'colleges')) {
            $this->forge->addColumn('colleges', [
                'deleted_at' => [
                    'type'  => 'DATETIME',
                    'null'  => true,
                    'after' => 'updated_at',
                ],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->tableExists('colleges') && $this->db->fieldExists('deleted_at', 'colleges')) {
            $this->forge->dropColumn('colleges', 'deleted_at');
        }
    }
}

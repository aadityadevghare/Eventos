<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// =============================================================================
// MIGRATION 000022: DRAG-AND-DROP LAYOUT COORDINATES FOR CERTIFICATE TEMPLATES
// =============================================================================
class CertificateTemplateLayoutConfig extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('certificate_templates') && ! $this->db->fieldExists('layout_config_json', 'certificate_templates')) {
            $this->forge->addColumn('certificate_templates', [
                'layout_config_json' => ['type' => 'TEXT', 'null' => true, 'after' => 'schema_fields_json'],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->tableExists('certificate_templates') && $this->db->fieldExists('layout_config_json', 'certificate_templates')) {
            $this->forge->dropColumn('certificate_templates', 'layout_config_json');
        }
    }
}

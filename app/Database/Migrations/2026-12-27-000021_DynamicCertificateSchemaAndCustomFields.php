<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

// =============================================================================
// MIGRATION 000021: DYNAMIC DESIGN & CSV CUSTOM FIELDS FOR CERTIFICATES
// =============================================================================
class DynamicCertificateSchemaAndCustomFields extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('certificate_templates') && ! $this->db->fieldExists('schema_fields_json', 'certificate_templates')) {
            $this->forge->addColumn('certificate_templates', [
                'schema_fields_json' => ['type' => 'TEXT', 'null' => true, 'after' => 'body_template'],
            ]);
        }

        if ($this->db->tableExists('certificate_participants') && ! $this->db->fieldExists('custom_fields_json', 'certificate_participants')) {
            $this->forge->addColumn('certificate_participants', [
                'custom_fields_json' => ['type' => 'LONGTEXT', 'null' => true, 'after' => 'achievement_title'],
            ]);
        }

        if ($this->db->tableExists('certificates') && ! $this->db->fieldExists('custom_fields_json', 'certificates')) {
            $this->forge->addColumn('certificates', [
                'custom_fields_json' => ['type' => 'LONGTEXT', 'null' => true, 'after' => 'achievement_title'],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->tableExists('certificates') && $this->db->fieldExists('custom_fields_json', 'certificates')) {
            $this->forge->dropColumn('certificates', 'custom_fields_json');
        }
        if ($this->db->tableExists('certificate_participants') && $this->db->fieldExists('custom_fields_json', 'certificate_participants')) {
            $this->forge->dropColumn('certificate_participants', 'custom_fields_json');
        }
        if ($this->db->tableExists('certificate_templates') && $this->db->fieldExists('schema_fields_json', 'certificate_templates')) {
            $this->forge->dropColumn('certificate_templates', 'schema_fields_json');
        }
    }
}

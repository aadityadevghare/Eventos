<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ReportMediaAndDocuments extends Migration
{
    private array $tableAttrs = [
        'ENGINE'          => 'InnoDB',
        'DEFAULT CHARSET' => 'utf8mb4',
        'COLLATE'         => 'utf8mb4_unicode_ci',
    ];

    public function up()
    {
        if (! $this->db->tableExists('report_media')) {
            $this->forge->addField([
                'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'event_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'media_type'    => ['type' => 'ENUM', 'constraint' => ['photo', 'document'], 'default' => 'photo'],
                'title'         => ['type' => 'VARCHAR', 'constraint' => 180],
                'caption'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'file_path'     => ['type' => 'VARCHAR', 'constraint' => 255],
                'original_name' => ['type' => 'VARCHAR', 'constraint' => 255],
                'mime_type'     => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'file_size_kb'  => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
                'uploaded_by'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'created_at'    => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['event_id', 'media_type']);
            $this->forge->createTable('report_media', true, $this->tableAttrs);
        }

        // Include photo & supporting document blocks in NAAC/IQAC default format if not already present
        if ($this->db->tableExists('report_formats')) {
            $naac = $this->db->table('report_formats')->where('format_style', 'naac_iqac')->get()->getRowArray();
            if ($naac && ! str_contains((string) $naac['body_template'], '{{event_photos_gallery}}')) {
                $updatedBody = (string) $naac['body_template']
                    . "\n\n## 10. Event Photographs & Visual Highlights\n{{event_photos_gallery}}"
                    . "\n\n## 11. Supporting Documents & Annexures\n{{supporting_documents}}";
                $this->db->table('report_formats')->where('id', (int) $naac['id'])->update([
                    'body_template' => $updatedBody,
                    'updated_at'    => date('Y-m-d H:i:s'),
                ]);
            }
        }
    }

    public function down()
    {
        $this->forge->dropTable('report_media', true);
    }
}

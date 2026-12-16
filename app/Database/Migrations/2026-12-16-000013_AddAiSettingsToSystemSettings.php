<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddAiSettingsToSystemSettings extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('system_settings')) {
            return;
        }

        $now      = date('Y-m-d H:i:s');
        $defaults = [
            ['ai_provider', 'gemini', 'string', 'Active AI provider: auto | gemini | openai'],
            ['gemini_api_key', '', 'string', 'Server-side Google Gemini API key (leave blank if configured in .env)'],
            ['gemini_model', 'gemini-3.5-flash-lite', 'string', 'Gemini model name (e.g. gemini-3.5-flash-lite)'],
            ['openai_api_key', '', 'string', 'Optional OpenAI API key (leave blank if configured in .env)'],
        ];

        foreach ($defaults as [$key, $val, $type, $desc]) {
            $exists = $this->db->table('system_settings')->where('setting_key', $key)->countAllResults() > 0;
            if (! $exists) {
                $this->db->table('system_settings')->insert([
                    'setting_key'   => $key,
                    'setting_value' => $val,
                    'setting_type'  => $type,
                    'description'   => $desc,
                    'updated_at'    => $now,
                ]);
            }
        }
    }

    public function down()
    {
        // Keep system_settings keys intact on rollback
    }
}

<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddOllamaSettings extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('system_settings')) {
            return;
        }

        $now = date('Y-m-d H:i:s');

        $this->db->table('system_settings')
            ->where('setting_key', 'ai_provider')
            ->update([
                'description' => 'Active AI provider: auto | ollama | gemini | openai',
                'updated_at'  => $now,
            ]);

        $rows = [
            ['ollama_base_url', 'http://127.0.0.1:11434', 'string', 'Local Ollama API URL (e.g. http://127.0.0.1:11434)'],
            ['ollama_model', 'gemma3:4b', 'string', 'Local Ollama model name (e.g. gemma3:4b, llama3.2, qwen2.5)'],
        ];

        foreach ($rows as [$key, $val, $type, $desc]) {
            if ($this->db->table('system_settings')->where('setting_key', $key)->countAllResults() === 0) {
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
    }
}

<?php

namespace App\Models;

use CodeIgniter\Model;

class SystemSettingModel extends Model
{
    protected $table            = 'system_settings';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'setting_key',
        'setting_value',
        'setting_type',
        'description',
        'updated_by',
        'updated_at',
    ];

    public function getAllOrdered(): array
    {
        return $this->db->table($this->table)->orderBy('setting_key', 'ASC')->get()->getResultArray();
    }

    public function updateSetting(string $key, string $value, ?int $updatedBy = null): bool
    {
        return $this->db->table($this->table)->where('setting_key', $key)->update([
            'setting_value' => $value,
            'updated_by'    => $updatedBy,
            'updated_at'    => date('Y-m-d H:i:s'),
        ]);
    }
}

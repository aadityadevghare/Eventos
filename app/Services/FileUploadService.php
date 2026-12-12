<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Database;

class FileUploadService
{
    protected BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function storePrivate(
        UploadedFile $file,
        string $subDir,
        array $allowedExtensions = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'zip', 'docx', 'pptx'],
        int $maxSizeKb = 10240,
        ?int $userId = null
    ): array {
        if (! $file->isValid() || $file->hasMoved()) {
            return ['ok' => false, 'error' => 'Invalid or already processed file upload.'];
        }

        $ext = strtolower($file->getExtension() ?: pathinfo($file->getClientName(), PATHINFO_EXTENSION));
        if (! in_array($ext, $allowedExtensions, true)) {
            return ['ok' => false, 'error' => 'File type .' . $ext . ' is not allowed.'];
        }

        if ($file->getSizeByUnit('kb') > $maxSizeKb) {
            return ['ok' => false, 'error' => 'File exceeds maximum allowed size (' . round($maxSizeKb / 1024, 1) . ' MB).'];
        }

        $safeDir = trim($subDir, '/');
        $targetDir = WRITEPATH . 'uploads/' . $safeDir;
        if (! is_dir($targetDir)) {
            mkdir($targetDir, 0775, true);
        }

        $mime     = $file->getMimeType();
        $origName = $file->getClientName();
        $size     = (int) $file->getSize();
        $newName  = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $hash     = hash_file('sha256', $file->getTempName());

        $file->move($targetDir, $newName);
        $relPath = $safeDir . '/' . $newName;

        $this->db->table('file_upload_records')->insert([
            'user_id'       => $userId ?? (session()->get('auth_user_id') ? (int) session()->get('auth_user_id') : null),
            'module'        => $safeDir,
            'disk_path'     => $relPath,
            'original_name' => substr($origName, 0, 255),
            'mime_type'     => $mime,
            'file_size'     => $size,
            'sha256_hash'   => $hash,
            'is_public'     => 0,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);

        return [
            'ok'            => true,
            'relative_path' => $relPath,
            'original_name' => $origName,
            'mime_type'     => $mime,
            'file_size'     => $size,
            'sha256_hash'   => $hash,
        ];
    }

    public function storePublic(
        UploadedFile $file,
        string $subDir,
        array $allowedExtensions = ['png', 'jpg', 'jpeg', 'webp'],
        int $maxSizeKb = 5120,
        ?int $userId = null
    ): array {
        if (! $file->isValid() || $file->hasMoved()) {
            return ['ok' => false, 'error' => 'Invalid file upload.'];
        }

        $ext = strtolower($file->getExtension() ?: pathinfo($file->getClientName(), PATHINFO_EXTENSION));
        if (! in_array($ext, $allowedExtensions, true)) {
            return ['ok' => false, 'error' => 'File type .' . $ext . ' is not allowed.'];
        }

        if ($file->getSizeByUnit('kb') > $maxSizeKb) {
            return ['ok' => false, 'error' => 'File exceeds maximum allowed size (' . round($maxSizeKb / 1024, 1) . ' MB).'];
        }

        $safeDir   = trim($subDir, '/');
        $targetDir = FCPATH . 'uploads/' . $safeDir;
        if (! is_dir($targetDir)) {
            mkdir($targetDir, 0775, true);
        }

        $mime     = $file->getMimeType();
        $origName = $file->getClientName();
        $size     = (int) $file->getSize();
        $newName  = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $hash     = hash_file('sha256', $file->getTempName());

        $file->move($targetDir, $newName);
        $relPath = 'uploads/' . $safeDir . '/' . $newName;

        $this->db->table('file_upload_records')->insert([
            'user_id'       => $userId ?? (session()->get('auth_user_id') ? (int) session()->get('auth_user_id') : null),
            'module'        => $safeDir,
            'disk_path'     => $relPath,
            'original_name' => substr($origName, 0, 255),
            'mime_type'     => $mime,
            'file_size'     => $size,
            'sha256_hash'   => $hash,
            'is_public'     => 1,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);

        return [
            'ok'            => true,
            'relative_path' => $relPath,
            'original_name' => $origName,
            'mime_type'     => $mime,
            'file_size'     => $size,
            'sha256_hash'   => $hash,
        ];
    }
}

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

        $guessedExt = strtolower((string) $file->getExtension());
        $clientExt  = strtolower((string) pathinfo($file->getClientName(), PATHINFO_EXTENSION));
        $ext        = ($guessedExt !== '' && $guessedExt !== 'bin') ? $guessedExt : $clientExt;
        if ($ext === '' || ! in_array($ext, $allowedExtensions, true)) {
            if ($clientExt !== '' && in_array($clientExt, $allowedExtensions, true) && in_array($guessedExt, ['', 'bin', 'mkv', 'webm', 'ogg'], true)) {
                $ext = $clientExt;
            } else {
                return ['ok' => false, 'error' => 'File type .' . ($ext ?: 'unknown') . ' is not allowed.'];
            }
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

        $guessedExt = strtolower((string) $file->getExtension());
        $clientExt  = strtolower((string) pathinfo($file->getClientName(), PATHINFO_EXTENSION));
        $ext        = ($guessedExt !== '' && $guessedExt !== 'bin') ? $guessedExt : $clientExt;
        if ($ext === '' || ! in_array($ext, $allowedExtensions, true)) {
            if ($clientExt !== '' && in_array($clientExt, $allowedExtensions, true) && in_array($guessedExt, ['', 'bin', 'mkv', 'webm', 'ogg'], true)) {
                $ext = $clientExt;
            } else {
                return ['ok' => false, 'error' => 'File type .' . ($ext ?: 'unknown') . ' is not allowed.'];
            }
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

        // Mirror public uploads across ROOTPATH/uploads and ROOTPATH/public/uploads so both
        // XAMPP root docroot and `php spark serve` (public/) serve uploaded banners/labs cleanly.
        if (defined('ROOTPATH')) {
            $primaryFile  = rtrim($targetDir, '/') . '/' . $newName;
            $altBases     = [
                rtrim(ROOTPATH, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'uploads',
                rtrim(ROOTPATH, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads',
            ];
            foreach ($altBases as $altBase) {
                $altDir = $altBase . DIRECTORY_SEPARATOR . $safeDir;
                $altFile = $altDir . DIRECTORY_SEPARATOR . $newName;
                if (realpath($altBase) !== realpath(FCPATH . 'uploads')) {
                    if (! is_dir($altDir)) {
                        @mkdir($altDir, 0775, true);
                    }
                    if (is_dir($altDir) && ! is_file($altFile)) {
                        @copy($primaryFile, $altFile);
                    }
                }
            }
        }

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

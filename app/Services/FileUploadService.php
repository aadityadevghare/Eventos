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

    /**
     * Delete a stored public upload from all mirrors (FCPATH, ROOTPATH/uploads, ROOTPATH/public/uploads)
     * and purge its tracking row from `file_upload_records`.
     */
    public function deletePublic(?string $relPath): void
    {
        $clean = ltrim(str_replace('\\', '/', trim((string) $relPath)), '/');
        if ($clean === '' || str_contains($clean, '..')) {
            return;
        }
        if (! str_starts_with($clean, 'uploads/')) {
            return;
        }

        $candidates = [];
        if (defined('FCPATH')) {
            $candidates[] = rtrim(FCPATH, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        }
        if (defined('ROOTPATH')) {
            $root = rtrim(ROOTPATH, '/\\');
            $candidates[] = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
            $candidates[] = $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        }

        foreach (array_unique($candidates) as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        try {
            $this->db->table('file_upload_records')->where('disk_path', $clean)->delete();
        } catch (\Throwable $e) {
            // Keep file cleanup non-blocking if DB row was already removed
        }
    }

    /**
     * Delete a private file stored under WRITEPATH/uploads and purge its tracking row.
     */
    public function deletePrivate(?string $relPath): void
    {
        $clean = ltrim(str_replace('\\', '/', trim((string) $relPath)), '/');
        if ($clean === '' || str_contains($clean, '..')) {
            return;
        }

        $subRel     = str_starts_with($clean, 'uploads/') ? substr($clean, 8) : $clean;
        $candidates = [
            rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $subRel),
            rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean),
        ];

        foreach (array_unique($candidates) as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        try {
            $this->db->table('file_upload_records')
                ->groupStart()
                    ->where('disk_path', $subRel)
                    ->orWhere('disk_path', 'uploads/' . $subRel)
                    ->orWhere('disk_path', $clean)
                ->groupEnd()
                ->delete();
        } catch (\Throwable $e) {
            // Keep cleanup non-blocking
        }
    }
}

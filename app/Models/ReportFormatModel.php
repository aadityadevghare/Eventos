<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Stores College-Specific & Uploaded Example Report Formats for OUTPLAY Reports Studio.
 */
class ReportFormatModel
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function getAllOrdered(): array
    {
        return $this->db->table('report_formats')
            ->orderBy('is_default', 'DESC')
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function find(int $id): ?array
    {
        $row = $this->db->table('report_formats')->where('id', $id)->get()->getRowArray();
        return $row ?: null;
    }

    public function getDefault(): ?array
    {
        $row = $this->db->table('report_formats')
            ->orderBy('is_default', 'DESC')
            ->orderBy('id', 'ASC')
            ->limit(1)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function insert(array $data): int
    {
        $this->db->table('report_formats')->insert($data);
        return (int) $this->db->insertID();
    }

    public function update(int $id, array $data): bool
    {
        return (bool) $this->db->table('report_formats')->where('id', $id)->update($data);
    }

    public function setDefault(int $id): void
    {
        $this->db->table('report_formats')->update(['is_default' => 0]);
        $this->db->table('report_formats')->where('id', $id)->update(['is_default' => 1]);
    }

    public function delete(int $id): bool
    {
        return (bool) $this->db->table('report_formats')->where('id', $id)->delete();
    }

    // =========================================================================
    // REPORT MEDIA: PHOTOS & SUPPORTING DOCUMENTS
    // =========================================================================
    public function getMediaByEvent(int $eventId): array
    {
        if (! $this->db->tableExists('report_media')) {
            return ['photos' => [], 'documents' => []];
        }
        $rows = $this->db->table('report_media')
            ->where('event_id', $eventId)
            ->orderBy('id', 'ASC')
            ->get()
            ->getResultArray();

        $photos = [];
        $docs   = [];
        foreach ($rows as $r) {
            if (($r['media_type'] ?? '') === 'photo') {
                $photos[] = $r;
            } else {
                $docs[] = $r;
            }
        }
        return ['photos' => $photos, 'documents' => $docs];
    }

    public function insertMedia(array $data): int
    {
        $this->db->table('report_media')->insert($data);
        return (int) $this->db->insertID();
    }

    public function findMedia(int $mediaId): ?array
    {
        if (! $this->db->tableExists('report_media')) {
            return null;
        }
        $row = $this->db->table('report_media')->where('id', $mediaId)->get()->getRowArray();
        return $row ?: null;
    }

    public function deleteMedia(int $mediaId): bool
    {
        return (bool) $this->db->table('report_media')->where('id', $mediaId)->delete();
    }
}

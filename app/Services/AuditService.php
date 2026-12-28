<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

class AuditService
{
    protected BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    public function log(
        string $action,
        string $module,
        string $description,
        ?string $entityType = null,
        ?int $entityId = null,
        mixed $oldValues = null,
        mixed $newValues = null,
        ?int $overrideUserId = null,
        ?string $overrideRole = null
    ): void {
        try {
            $request = service('request');
            $session = session();
            $userId  = $overrideUserId ?? ($session->get('auth_user_id') ? (int) $session->get('auth_user_id') : null);
            $role    = $overrideRole ?? ($session->get('auth_role') ?? 'guest');

            $this->db->table('audit_logs')->insert([
                'user_id'         => $userId,
                'role_name'       => $role,
                'action'          => substr($action, 0, 120),
                'module'          => substr($module, 0, 80),
                'entity_type'     => $entityType ? substr($entityType, 0, 80) : null,
                'entity_id'       => $entityId,
                'description'     => $description,
                'old_values_json' => $oldValues !== null ? json_encode($oldValues, JSON_UNESCAPED_UNICODE) : null,
                'new_values_json' => $newValues !== null ? json_encode($newValues, JSON_UNESCAPED_UNICODE) : null,
                'ip_address'      => $request->getIPAddress(),
                'user_agent'      => substr((string) $request->getUserAgent()->getAgentString(), 0, 255),
                'created_at'      => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'AuditService::log failed: ' . $e->getMessage());
        }
    }

    public function logResultChange(
        int $eventId,
        ?int $roundId,
        ?int $submissionId,
        ?int $assignmentId,
        ?int $criterionId,
        string $changeType,
        ?float $previousMarks,
        ?float $updatedMarks,
        string $reason,
        ?int $overrideUserId = null
    ): void {
        $request = service('request');
        $userId  = $overrideUserId ?: ((int) session()->get('auth_user_id'));

        $this->db->table('result_change_logs')->insert([
            'event_id'       => $eventId,
            'round_id'       => $roundId,
            'submission_id'  => $submissionId,
            'assignment_id'  => $assignmentId,
            'criterion_id'   => $criterionId,
            'changed_by'     => $userId > 0 ? $userId : null,
            'change_type'    => $changeType,
            'previous_marks' => $previousMarks,
            'updated_marks'  => $updatedMarks,
            'reason'         => $reason,
            'ip_address'     => $request->getIPAddress(),
            'created_at'     => date('Y-m-d H:i:s'),
        ]);
    }
}

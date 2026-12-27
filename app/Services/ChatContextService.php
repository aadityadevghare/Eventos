<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Provides live schema metadata, role-authorized table/column context,
 * and recent multi-turn conversation memory for the AI assistant.
 */
class ChatContextService
{
    private BaseConnection $db;
    private ChatPermissionService $permissions;

    public function __construct(?BaseConnection $db = null, ?ChatPermissionService $permissions = null)
    {
        $this->db          = $db ?? Database::connect();
        $this->permissions = $permissions ?? new ChatPermissionService();
    }

    /**
     * Build concise, accurate schema documentation strictly limited to tables
     * and columns authorized for the current actor's role.
     */
    public function buildSchemaContext(array $actor, string $userMsg = ''): string
    {
        $policies = $this->permissions->getScopedTablePolicies($actor);
        $role     = (string) ($actor['role'] ?? 'guest');
        $lines    = [];

        // Trim rarely-used governance tables from LLM schema prompt unless specifically asked, keeping SQL planner fast
        $extraAdminTables = ['permissions', 'role_permissions', 'system_settings', 'login_logs', 'audit_logs', 'result_change_logs', 'submission_files', 'kyc_documents', 'notifications', 'project_topics', 'event_settings'];
        $wantsGovernance  = $userMsg === '' || (bool) preg_match('/\b(audit|login|setting|permission|role|kyc|topic|notification|file|video|log|change)\b/i', $userMsg);

        foreach ($policies as $table => $spec) {
            if ($role === 'super_admin' && ! $wantsGovernance && in_array($table, $extraAdminTables, true)) {
                continue;
            }
            $cols = implode(',', $spec['columns']);
            $lines[] = "- {$table}({$cols})";
        }

        $relations = [
            'users.role_id -> roles.id',
            'users.college_id -> colleges.id',
            'events.college_id -> colleges.id',
            'events.category_id -> event_categories.id',
            'events.created_by -> users.id',
            'event_rounds.event_id -> events.id',
            'event_rounds.rubric_id -> evaluation_rubrics.id',
            'rubric_criteria.rubric_id -> evaluation_rubrics.id',
            'registrations.event_id -> events.id',
            'registrations.user_id -> users.id',
            'registrations.team_id -> teams.id',
            'registrations.college_id -> colleges.id',
            'teams.event_id -> events.id',
            'team_members.team_id -> teams.id',
            'team_members.user_id -> users.id',
            'project_submissions.event_id -> events.id',
            'project_submissions.round_id -> event_rounds.id',
            'project_submissions.team_id -> teams.id',
            'project_submissions.user_id -> users.id',
            'judge_assignments.event_id -> events.id',
            'judge_assignments.round_id -> event_rounds.id',
            'judge_assignments.judge_user_id -> users.id',
            'judge_assignments.submission_id -> project_submissions.id',
            'evaluation_scores.assignment_id -> judge_assignments.id',
            'evaluation_scores.criterion_id -> rubric_criteria.id',
            'evaluation_feedback.assignment_id -> judge_assignments.id',
            'result_calculations.event_id -> events.id',
            'published_results.event_id -> events.id',
            'event_expenses.event_id -> events.id',
            'event_expenses.category_id -> expense_categories.id',
            'certificates.event_id -> events.id',
            'event_passes.event_id -> events.id',
            'event_checkins.event_id -> events.id',
            'event_checkins.pass_id -> event_passes.id',
            'laboratory_allocations.event_id -> events.id',
            'laboratory_allocations.laboratory_id -> laboratories.id',
            'laboratory_allocations.seat_id -> laboratory_seats.id',
        ];

        // Only advertise relationships whose both tables exist in the actor's allowlist
        $allowedTables  = array_keys($policies);
        $allowedRelText = [];
        foreach ($relations as $rel) {
            if (preg_match('/^([a-z_]+)\.[a-z_]+ -> ([a-z_]+)\./', $rel, $m)) {
                if (in_array($m[1], $allowedTables, true) && in_array($m[2], $allowedTables, true)) {
                    $allowedRelText[] = '- ' . $rel;
                }
            }
        }

        // Include live active event hints (within actor's allowed event scope) so AI resolves "current event" cleanly
        $eventHints = $this->getActiveEventHints($actor);

        return "AUTHORIZED TABLES & SAFE COLUMNS (MySQL / MariaDB):\n"
            . implode("\n", $lines)
            . ($allowedRelText !== [] ? "\n\nTABLE RELATIONSHIPS:\n" . implode("\n", $allowedRelText) : '')
            . ($eventHints !== '' ? "\n\nCURRENT AUTHORIZED EVENTS SNAPSHOT:\n" . $eventHints : '');
    }

    /**
     * Format stored conversation turns into OpenAI/Gemini chat message arrays
     * for natural multi-turn follow-up understanding.
     *
     * @return list<array{role: string, content: string}>
     */
    public function formatHistoryMessages(array $recentTurns): array
    {
        $messages = [];
        foreach ($recentTurns as $turn) {
            $u     = trim((string) ($turn['user_message'] ?? ''));
            $b     = trim((string) ($turn['bot_reply'] ?? ''));
            $rType = (string) ($turn['response_type'] ?? 'text');

            // Never carry stale error messages or false permission boilerplate forward as few-shot history
            if (
                $rType === 'error'
                || preg_match('/^(Access restricted:|Only College President, Teacher \/ Coordinator|Unable to (reach|connect)|The AI provider)/iu', $b)
            ) {
                continue;
            }

            if ($u !== '') {
                $messages[] = ['role' => 'user', 'content' => $u];
            }
            if ($b !== '') {
                // Keep report HTML out of prompt history, include concise summary + metadata
                $summary = mb_strimwidth($b, 0, 1200, '...');
                $meta    = ! empty($turn['meta_json']) ? json_decode((string) $turn['meta_json'], true) : null;
                if (is_array($meta) && ! empty($meta['context_hint'])) {
                    $summary .= "\n[Context hint: " . $meta['context_hint'] . ']';
                }
                $messages[] = ['role' => 'assistant', 'content' => $summary];
            }
        }

        return $messages;
    }

    private function getActiveEventHints(array $actor): string
    {
        try {
            $filter = $this->permissions->getAuthorizedEventsFilter($actor, 'e');
            $extra  = in_array($actor['role'] ?? 'guest', ['guest', 'student', 'judge'], true)
                ? " AND e.approval_status = 'approved'"
                : '';
            $sql    = 'SELECT e.id, e.title, e.status, e.approval_status, e.start_date, e.end_date, e.registration_deadline, c.name AS college_name '
                . 'FROM events e LEFT JOIN colleges c ON c.id = e.college_id '
                . 'WHERE ' . $filter['where'] . $extra . ' ORDER BY e.start_date DESC LIMIT 8';
            $rows = $this->db->query($sql, $filter['bindings'])->getResultArray();
            if ($rows === []) {
                return '- No events exist yet in the database for this scope.';
            }

            $out = [];
            foreach ($rows as $ev) {
                $out[] = sprintf(
                    '- event_id=%d | "%s" | status=%s | college=%s | start=%s | reg_deadline=%s',
                    (int) $ev['id'],
                    $ev['title'],
                    $ev['status'],
                    $ev['college_name'] ?: 'N/A',
                    $ev['start_date'],
                    $ev['registration_deadline']
                );
            }
            return implode("\n", $out);
        } catch (\Throwable $e) {
            return '';
        }
    }
}

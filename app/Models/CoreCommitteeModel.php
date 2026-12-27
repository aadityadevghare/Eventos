<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Manages Core Committee Members (login-linked + offline CSV),
 * Reusable Common Task Templates, and Pre/On-Day/After Deadlines & Timeliness.
 */
class CoreCommitteeModel
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    // =========================================================================
    // CORE MEMBERS & POST ALLOCATIONS
    // =========================================================================
    public function getMembersByEvent(int $eventId): array
    {
        return $this->db->table('core_members cm')
            ->select('cm.*, u.username AS login_username, u.is_active AS login_active, r.display_name AS role_display')
            ->join('users u', 'u.id = cm.user_id', 'left')
            ->join('roles r', 'r.id = u.role_id', 'left')
            ->where('cm.is_active', 1)
            ->groupStart()
                ->where('cm.event_id', $eventId)
                ->orWhere('cm.event_id IS NULL', null, false)
            ->groupEnd()
            ->orderBy('cm.event_id', 'DESC')
            ->orderBy('cm.post_title', 'ASC')
            ->orderBy('cm.full_name', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function upsertMember(array $data): int
    {
        $now     = date('Y-m-d H:i:s');
        $eventId = ! empty($data['event_id']) ? (int) $data['event_id'] : null;
        $email   = strtolower(trim((string) ($data['email'] ?? '')));
        $name    = trim((string) ($data['full_name'] ?? ''));

        $existing = null;
        if ($email !== '') {
            $b = $this->db->table('core_members')->where('LOWER(email)', $email);
            if ($eventId !== null) {
                $b->where('event_id', $eventId);
            } else {
                $b->where('event_id IS NULL', null, false);
            }
            $existing = $b->get()->getRowArray();
        } elseif ($name !== '') {
            $b = $this->db->table('core_members')->where('LOWER(full_name)', strtolower($name));
            if ($eventId !== null) {
                $b->where('event_id', $eventId);
            }
            $existing = $b->get()->getRowArray();
        }

        $payload = [
            'event_id'      => $eventId,
            'user_id'       => ! empty($data['user_id']) ? (int) $data['user_id'] : ($existing['user_id'] ?? null),
            'full_name'     => $name,
            'email'         => $email !== '' ? $email : null,
            'phone'         => trim((string) ($data['phone'] ?? '')) ?: ($existing['phone'] ?? null),
            'post_title'    => trim((string) ($data['post_title'] ?? 'Core Member')) ?: 'Core Member',
            'department'    => trim((string) ($data['department'] ?? '')) ?: ($existing['department'] ?? null),
            'team_zone'     => trim((string) ($data['team_zone'] ?? '')) ?: ($existing['team_zone'] ?? null),
            'assigned_room' => trim((string) ($data['assigned_room'] ?? '')) ?: ($existing['assigned_room'] ?? null),
            'source'        => $data['source'] ?? ($existing['source'] ?? 'manual'),
            'is_active'     => 1,
            'updated_at'    => $now,
        ];

        if ($existing) {
            $this->db->table('core_members')->where('id', (int) $existing['id'])->update($payload);
            return (int) $existing['id'];
        }

        $payload['created_by'] = $data['created_by'] ?? null;
        $payload['created_at'] = $now;
        $this->db->table('core_members')->insert($payload);
        return (int) $this->db->insertID();
    }

    public function syncStaffUsersIntoCore(int $eventId, int $actorId): int
    {
        $rows = $this->db->table('users u')
            ->select('u.id, u.name, u.email, u.phone, u.department, r.name AS role_name, r.display_name AS role_display')
            ->join('roles r', 'r.id = u.role_id')
            ->whereIn('r.name', ['college_president', 'teacher', 'verifier'])
            ->where('u.is_active', 1)
            ->where('u.deleted_at IS NULL', null, false)
            ->get()
            ->getResultArray();

        $count = 0;
        foreach ($rows as $u) {
            $post = match ($u['role_name']) {
                'college_president' => 'College President / Chair',
                'teacher'           => 'Faculty Event Coordinator',
                'verifier'          => 'Core Committee Member',
                default             => (string) $u['role_display'],
            };
            $this->upsertMember([
                'event_id'   => $eventId,
                'user_id'    => (int) $u['id'],
                'full_name'  => $u['name'],
                'email'      => $u['email'],
                'phone'      => $u['phone'] ?? '',
                'post_title' => $post,
                'department' => $u['department'] ?? '',
                'source'     => 'login',
                'created_by' => $actorId,
            ]);
            $count++;
        }

        return $count;
    }

    public function deleteMember(int $id): bool
    {
        return (bool) $this->db->table('core_members')->where('id', $id)->delete();
    }

    public function findMember(int $id): ?array
    {
        $row = $this->db->table('core_members')->where('id', $id)->get()->getRowArray();
        return $row ?: null;
    }

    // =========================================================================
    // REUSABLE COMMON TASK LIBRARY (ALL EVENT TYPES)
    // =========================================================================
    public function getTaskTemplates(): array
    {
        return $this->db->table('core_task_templates')
            ->where('is_active', 1)
            ->orderBy("FIELD(phase, 'before', 'on_day', 'after')", '', false)
            ->orderBy('offset_hours', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function insertTaskTemplate(array $data): int
    {
        $this->db->table('core_task_templates')->insert($data);
        return (int) $this->db->insertID();
    }

    public function deleteTaskTemplate(int $id): bool
    {
        return (bool) $this->db->table('core_task_templates')->where('id', $id)->delete();
    }

    // =========================================================================
    // EVENT TASKS & TIMELINESS / SLA TRACKING
    // =========================================================================
    public function getTasksByEvent(int $eventId): array
    {
        $rows = $this->db->table('core_tasks ct')
            ->select('ct.*, cm.full_name AS member_name, cm.post_title AS member_post, cm.email AS member_email, u.name AS assigned_user_name')
            ->join('core_members cm', 'cm.id = ct.core_member_id', 'left')
            ->join('users u', 'u.id = ct.assigned_user_id', 'left')
            ->where('ct.event_id', $eventId)
            ->orderBy("FIELD(ct.phase, 'before', 'on_day', 'after')", '', false)
            ->orderBy('ct.due_at', 'ASC')
            ->get()
            ->getResultArray();

        $nowTs = time();
        foreach ($rows as &$r) {
            $r = self::enrichTaskTimeliness($r, $nowTs);
        }

        return $rows;
    }

    public function findTask(int $taskId): ?array
    {
        $row = $this->db->table('core_tasks')->where('id', $taskId)->get()->getRowArray();
        return $row ?: null;
    }

    public function createTask(array $data): int
    {
        $this->db->table('core_tasks')->insert($data);
        return (int) $this->db->insertID();
    }

    public function updateTask(int $taskId, array $data): bool
    {
        return (bool) $this->db->table('core_tasks')->where('id', $taskId)->update($data);
    }

    public function deleteTask(int $taskId): bool
    {
        return (bool) $this->db->table('core_tasks')->where('id', $taskId)->delete();
    }

    /**
     * Loads active reusable templates for an event and matches each to any core
     * member holding that post, avoiding duplicates by task title.
     */
    public function applyStandardChecklist(int $eventId, array $event, int $actorId): int
    {
        $templates = $this->getTaskTemplates();
        $members   = $this->getMembersByEvent($eventId);
        $existing  = array_column(
            $this->db->table('core_tasks')->select('title')->where('event_id', $eventId)->get()->getResultArray(),
            'title'
        );
        $existingMap = array_flip(array_map('strtolower', $existing));

        $startTs = strtotime((string) ($event['start_date'] ?? 'now')) ?: time();
        $endTs   = strtotime((string) ($event['end_date'] ?? 'now')) ?: $startTs;
        $now     = date('Y-m-d H:i:s');
        $added   = 0;

        foreach ($templates as $tpl) {
            if (isset($existingMap[strtolower((string) $tpl['title'])])) {
                continue;
            }
            $baseTs = $tpl['phase'] === 'after' ? $endTs : $startTs;
            $dueTs  = $baseTs + ((int) $tpl['offset_hours'] * 3600);
            $post   = (string) ($tpl['default_post'] ?? 'Core Member');

            // Match core member by keyword overlap in post_title
            $matched = null;
            foreach ($members as $m) {
                if (stripos((string) $m['post_title'], explode(' ', $post)[0]) !== false) {
                    $matched = $m;
                    break;
                }
            }

            $this->createTask([
                'event_id'         => $eventId,
                'core_member_id'   => $matched ? (int) $matched['id'] : null,
                'assigned_user_id' => $matched && ! empty($matched['user_id']) ? (int) $matched['user_id'] : null,
                'assigned_post'    => $post,
                'title'            => $tpl['title'],
                'description'      => $tpl['description'],
                'phase'            => $tpl['phase'],
                'priority'         => $tpl['default_priority'],
                'due_at'           => date('Y-m-d H:i:s', $dueTs),
                'status'           => 'pending',
                'created_by'       => $actorId,
                'created_at'       => $now,
                'updated_at'       => $now,
            ]);
            $added++;
        }

        return $added;
    }

    /**
     * Enriches a single task row with exact SLA / timeliness state.
     */
    public static function enrichTaskTimeliness(array $task, ?int $nowTs = null): array
    {
        $nowTs ??= time();
        $dueTs  = strtotime((string) ($task['due_at'] ?? '')) ?: $nowTs;
        $status = (string) ($task['status'] ?? 'pending');

        if ($status === 'completed') {
            $doneTs = strtotime((string) ($task['completed_at'] ?? '')) ?: $nowTs;
            if ($doneTs <= $dueTs) {
                $task['timeliness_state'] = 'on_time';
                $task['timeliness_label'] = 'Completed On Time';
                $task['delay_hours']      = 0;
            } else {
                $hrs                      = max(1, (int) ceil(($doneTs - $dueTs) / 3600));
                $task['timeliness_state'] = 'late';
                $task['timeliness_label'] = "Completed Late (+{$hrs}h)";
                $task['delay_hours']      = $hrs;
            }
        } elseif ($dueTs < $nowTs) {
            $hrs                      = max(1, (int) ceil(($nowTs - $dueTs) / 3600));
            $task['timeliness_state'] = 'overdue';
            $task['timeliness_label'] = "Overdue by {$hrs}h";
            $task['delay_hours']      = $hrs;
        } elseif (($dueTs - $nowTs) <= 86400) {
            $hrs                      = max(1, (int) ceil(($dueTs - $nowTs) / 3600));
            $task['timeliness_state'] = 'due_soon';
            $task['timeliness_label'] = "Due in {$hrs}h";
            $task['delay_hours']      = 0;
        } else {
            $task['timeliness_state'] = 'on_track';
            $task['timeliness_label'] = 'On Schedule';
            $task['delay_hours']      = 0;
        }

        return $task;
    }

    /**
     * Builds per-phase stats and per-member timeliness scorecard.
     *
     * @return array{summary: array<string, int>, phases: array<string, array<string, int>>, scoreboard: list<array<string, mixed>>}
     */
    public function buildTimelinessAnalytics(int $eventId): array
    {
        $tasks = $this->getTasksByEvent($eventId);
        $summary = [
            'total'     => count($tasks),
            'completed' => 0,
            'on_time'   => 0,
            'late'      => 0,
            'overdue'   => 0,
            'due_soon'  => 0,
            'on_track'  => 0,
        ];
        $phases = [
            'before' => ['total' => 0, 'done' => 0, 'overdue' => 0],
            'on_day' => ['total' => 0, 'done' => 0, 'overdue' => 0],
            'after'  => ['total' => 0, 'done' => 0, 'overdue' => 0],
        ];
        $byPerson = [];

        foreach ($tasks as $t) {
            $st  = (string) $t['timeliness_state'];
            $ph  = (string) $t['phase'];
            if (isset($summary[$st])) {
                $summary[$st]++;
            }
            if ($t['status'] === 'completed') {
                $summary['completed']++;
            }
            if (isset($phases[$ph])) {
                $phases[$ph]['total']++;
                if ($t['status'] === 'completed') {
                    $phases[$ph]['done']++;
                }
                if ($st === 'overdue') {
                    $phases[$ph]['overdue']++;
                }
            }

            $assigneeName = $t['member_name'] ?: ($t['assigned_user_name'] ?: ($t['assigned_post'] ?: 'Unassigned'));
            $assigneePost = $t['member_post'] ?: ($t['assigned_post'] ?: 'Core');
            $key          = strtolower($assigneeName . '|' . $assigneePost);
            if (! isset($byPerson[$key])) {
                $byPerson[$key] = [
                    'name'      => $assigneeName,
                    'post'      => $assigneePost,
                    'total'     => 0,
                    'on_time'   => 0,
                    'late'      => 0,
                    'overdue'   => 0,
                    'pending'   => 0,
                    'on_time_pct' => 100,
                ];
            }
            $byPerson[$key]['total']++;
            if ($st === 'on_time') {
                $byPerson[$key]['on_time']++;
            } elseif ($st === 'late') {
                $byPerson[$key]['late']++;
            } elseif ($st === 'overdue') {
                $byPerson[$key]['overdue']++;
                $byPerson[$key]['pending']++;
            } else {
                $byPerson[$key]['pending']++;
            }
        }

        foreach ($byPerson as &$row) {
            $closed = $row['on_time'] + $row['late'] + $row['overdue'];
            $row['on_time_pct'] = $closed > 0 ? (int) round(($row['on_time'] / $closed) * 100) : 100;
        }

        return [
            'summary'    => $summary,
            'phases'     => $phases,
            'scoreboard' => array_values($byPerson),
        ];
    }
}

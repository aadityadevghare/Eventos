<?php

namespace App\Controllers;

use App\Models\CoreCommitteeModel;
use App\Models\EventModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use App\Services\OfflineImportService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * CoreCommitteeController
 * Dedicated workspace for Organizing Core Team Management:
 * 1) Pre-Event, On-Day & Post-Event Work Planner with strict Deadlines & Timeliness SLA
 * 2) Core Members Directory, Posts, Zone/Room Duty & Login Creation by Post
 * 3) Common Reusable Works Library across ALL event types
 * 4) Offline Data CSV Importer (Participants/Teams, Judges, Core Committee) feeding Labs, Judging & Reports
 */
class CoreCommitteeController extends BaseController
{
    protected EventModel $eventModel;
    protected CoreCommitteeModel $coreModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->eventModel = new EventModel($this->db);
        $this->coreModel  = new CoreCommitteeModel($this->db);
    }

    protected function hubUrl(int $eventId, string $tab = 'timeline'): string
    {
        return base_url('core?event_id=' . $eventId . '&tab=' . $tab);
    }

    public function index(): string
    {
        $events  = $this->eventModel->getAllActiveEvents();
        $eventId = (int) ($this->request->getGet('event_id') ?: ($events[0]['id'] ?? 0));
        $tab     = (string) ($this->request->getGet('tab') ?: 'timeline');
        if (! in_array($tab, ['timeline', 'members', 'offline', 'templates'], true)) {
            $tab = 'timeline';
        }

        $activeEvent = null;
        $members     = [];
        $tasks       = [];
        $analytics   = [
            'summary'    => ['total' => 0, 'completed' => 0, 'on_time' => 0, 'late' => 0, 'overdue' => 0, 'due_soon' => 0, 'on_track' => 0],
            'phases'     => ['before' => ['total' => 0, 'done' => 0, 'overdue' => 0], 'on_day' => ['total' => 0, 'done' => 0, 'overdue' => 0], 'after' => ['total' => 0, 'done' => 0, 'overdue' => 0]],
            'scoreboard' => [],
        ];

        if ($eventId > 0) {
            $activeEvent = $this->eventModel->findActiveWithDetails($eventId);
            $members     = $this->coreModel->getMembersByEvent($eventId);
            $tasks       = $this->coreModel->getTasksByEvent($eventId);
            $analytics   = $this->coreModel->buildTimelinessAnalytics($eventId);
        }

        return $this->appTemplate('core/index', [
            'pageTitle'     => 'Core Committee & Operations Hub',
            'pageSubtitle'  => 'Pre-event, on-day & post-event planning, core posts & logins, deadline SLA tracking, and offline CSV imports',
            'events'        => $events,
            'activeEventId' => $eventId,
            'activeEvent'   => $activeEvent,
            'activeTab'     => $tab,
            'members'       => $members,
            'tasks'         => $tasks,
            'analytics'     => $analytics,
            'templates'     => $this->coreModel->getTaskTemplates(),
        ]);
    }

    // =========================================================================
    // CORE MEMBERS & LOGIN CREATION BY POST
    // =========================================================================
    public function syncMembers(int $eventId)
    {
        $cnt = $this->coreModel->syncStaffUsersIntoCore($eventId, $this->currentUserId());
        $this->audit->log('core.sync_members', 'core', "Synced {$cnt} staff/core logins into event #{$eventId}");
        return redirect()->to($this->hubUrl($eventId, 'members'))
            ->with('success', "Synced {$cnt} existing staff/core login account(s) into the Core Committee list.");
    }

    public function addMember(int $eventId)
    {
        $name = trim((string) $this->request->getPost('full_name'));
        $post = trim((string) $this->request->getPost('post_title')) ?: 'Core Member';
        if ($name === '') {
            return redirect()->to($this->hubUrl($eventId, 'members'))->with('error', 'Core member name is required.');
        }

        $email       = strtolower(trim((string) $this->request->getPost('email')));
        $phone       = trim((string) $this->request->getPost('phone'));
        $dept        = trim((string) $this->request->getPost('department'));
        $zone        = trim((string) $this->request->getPost('team_zone'));
        $room        = trim((string) $this->request->getPost('assigned_room'));
        $createLogin = ! empty($this->request->getPost('create_login'));

        $userId    = null;
        $loginNote = '';
        if ($email !== '') {
            $existingU = $this->db->table('users')->where('LOWER(email)', $email)->where('deleted_at IS NULL', null, false)->get()->getRowArray();
            if ($existingU) {
                $userId    = (int) $existingU['id'];
                $loginNote = " Linked to existing account ({$existingU['username']}).";
            } elseif ($createLogin && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                [$userId, $uname, $tempPass] = $this->provisionCoreLogin($eventId, $name, $email, $post, $dept, $phone);
                $loginNote = " Login created — Username: {$uname} | Password: {$tempPass}";
            }
        }

        $this->coreModel->upsertMember([
            'event_id'      => $eventId,
            'user_id'       => $userId,
            'full_name'     => $name,
            'email'         => $email,
            'phone'         => $phone,
            'post_title'    => $post,
            'department'    => $dept,
            'team_zone'     => $zone,
            'assigned_room' => $room,
            'source'        => 'manual',
            'created_by'    => $this->currentUserId(),
        ]);

        $this->audit->log('core.member_add', 'core', "Added core member {$name} ({$post}) for event #{$eventId}");
        return redirect()->to($this->hubUrl($eventId, 'members'))
            ->with('success', "Added {$name} as {$post}." . $loginNote);
    }

    public function createMemberLogin(int $memberId)
    {
        $member = $this->coreModel->findMember($memberId);
        if (! $member) {
            return redirect()->back()->with('error', 'Core member not found.');
        }
        $eventId = (int) ($member['event_id'] ?? 0);
        if (! empty($member['user_id'])) {
            return redirect()->to($this->hubUrl($eventId, 'members'))->with('warning', 'This core member already has a linked login.');
        }

        $email = strtolower(trim((string) ($member['email'] ?? '')));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $slug  = substr(preg_replace('/[^a-z0-9]/', '', strtolower((string) $member['full_name'])) ?: 'core', 0, 10);
            $email = "{$slug}.core{$memberId}@outplay.local";
        }

        $existingU = $this->db->table('users')->where('LOWER(email)', $email)->where('deleted_at IS NULL', null, false)->get()->getRowArray();
        if ($existingU) {
            $this->db->table('core_members')->where('id', $memberId)->update(['user_id' => (int) $existingU['id'], 'email' => $email]);
            return redirect()->to($this->hubUrl($eventId, 'members'))
                ->with('success', "Linked {$member['full_name']} to existing login ({$existingU['username']}).");
        }

        [$userId, $uname, $tempPass] = $this->provisionCoreLogin(
            $eventId,
            (string) $member['full_name'],
            $email,
            (string) $member['post_title'],
            (string) ($member['department'] ?? ''),
            (string) ($member['phone'] ?? '')
        );
        $this->db->table('core_members')->where('id', $memberId)->update(['user_id' => $userId, 'email' => $email]);

        $this->audit->log('core.member_login_create', 'core', "Provisioned login {$uname} for core member #{$memberId}");
        return redirect()->to($this->hubUrl($eventId, 'members'))
            ->with('success', "Login created for {$member['full_name']} ({$member['post_title']}): Username = {$uname}, Password = {$tempPass}");
    }

    public function deleteMember(int $memberId)
    {
        $member = $this->coreModel->findMember($memberId);
        if (! $member) {
            return redirect()->back()->with('error', 'Core member not found.');
        }
        $eventId = (int) ($member['event_id'] ?? 0);
        $this->coreModel->deleteMember($memberId);
        return redirect()->to($this->hubUrl($eventId, 'members'))->with('success', 'Removed core committee member.');
    }

    // =========================================================================
    // PRE / ON-DAY / POST TASKS & DEADLINE TIMELINESS TRACKER
    // =========================================================================
    public function createTask(int $eventId)
    {
        $title = trim((string) $this->request->getPost('title'));
        $dueAt = trim((string) $this->request->getPost('due_at'));
        if ($title === '' || $dueAt === '') {
            return redirect()->to($this->hubUrl($eventId, 'timeline'))->with('error', 'Task title and deadline are required.');
        }

        $memberId = $this->request->getPost('core_member_id') ? (int) $this->request->getPost('core_member_id') : null;
        $member   = $memberId ? $this->coreModel->findMember($memberId) : null;
        $post     = trim((string) $this->request->getPost('assigned_post')) ?: ($member['post_title'] ?? 'Core Member');
        $phase    = in_array((string) $this->request->getPost('phase'), ['before', 'on_day', 'after'], true)
            ? (string) $this->request->getPost('phase') : 'before';
        $priority = in_array((string) $this->request->getPost('priority'), ['low', 'medium', 'high'], true)
            ? (string) $this->request->getPost('priority') : 'medium';

        $dueSql = date('Y-m-d H:i:s', strtotime($dueAt) ?: time());
        $now    = date('Y-m-d H:i:s');

        $this->coreModel->createTask([
            'event_id'         => $eventId,
            'core_member_id'   => $memberId,
            'assigned_user_id' => $member && ! empty($member['user_id']) ? (int) $member['user_id'] : null,
            'assigned_post'    => $post,
            'title'            => $title,
            'description'      => trim((string) $this->request->getPost('description')),
            'phase'            => $phase,
            'priority'         => $priority,
            'due_at'           => $dueSql,
            'status'           => 'pending',
            'created_by'       => $this->currentUserId(),
            'created_at'       => $now,
            'updated_at'       => $now,
        ]);

        if ($member && ! empty($member['user_id'])) {
            $this->notifier->send(
                (int) $member['user_id'],
                'New Core Task Assigned',
                "{$title} (" . strtoupper(str_replace('_', ' ', $phase)) . ') — Deadline: ' . date('d M, h:i A', strtotime($dueSql)),
                'core_task',
                $eventId,
                '/core?event_id=' . $eventId . '&tab=timeline'
            );
        }

        $this->audit->log('core.task_create', 'core', "Assigned task '{$title}' (due {$dueSql}) for event #{$eventId}");
        return redirect()->to($this->hubUrl($eventId, 'timeline'))->with('success', 'Core work task assigned with deadline.');
    }

    public function loadStandardChecklist(int $eventId)
    {
        $event = $this->eventModel->findActive($eventId);
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }
        $added = $this->coreModel->applyStandardChecklist($eventId, $event, $this->currentUserId());
        $this->audit->log('core.load_checklist', 'core', "Loaded {$added} common Pre/On-Day/After tasks for event #{$eventId}");
        return redirect()->to($this->hubUrl($eventId, 'timeline'))
            ->with('success', $added > 0 ? "Loaded {$added} standard Pre-Event, On-Day & Post-Event works mapped to your Core Posts & event schedule." : 'All standard checklist works are already loaded for this event.');
    }

    public function updateTaskStatus(int $taskId)
    {
        $task = $this->coreModel->findTask($taskId);
        if (! $task) {
            return redirect()->back()->with('error', 'Task not found.');
        }
        $eventId = (int) $task['event_id'];
        $status  = (string) $this->request->getPost('status');
        if (! in_array($status, ['pending', 'in_progress', 'completed'], true)) {
            $status = 'in_progress';
        }
        $now = date('Y-m-d H:i:s');
        $upd = [
            'status'          => $status,
            'completion_note' => trim((string) $this->request->getPost('completion_note')) ?: $task['completion_note'],
            'updated_at'      => $now,
        ];
        if ($status === 'in_progress' && empty($task['started_at'])) {
            $upd['started_at'] = $now;
        }
        if ($status === 'completed') {
            $upd['started_at']   = $task['started_at'] ?: $now;
            $upd['completed_at'] = $now;
        } else {
            $upd['completed_at'] = null;
        }

        $this->coreModel->updateTask($taskId, $upd);
        return redirect()->to($this->hubUrl($eventId, 'timeline'))->with('success', 'Task status updated (' . ucwords(str_replace('_', ' ', $status)) . ').');
    }

    public function deleteTask(int $taskId)
    {
        $task = $this->coreModel->findTask($taskId);
        if (! $task) {
            return redirect()->back()->with('error', 'Task not found.');
        }
        $this->coreModel->deleteTask($taskId);
        return redirect()->to($this->hubUrl((int) $task['event_id'], 'timeline'))->with('success', 'Task removed.');
    }

    // =========================================================================
    // REUSABLE COMMON WORK LIBRARY
    // =========================================================================
    public function addTemplate()
    {
        $eventId = (int) ($this->request->getPost('event_id') ?: 0);
        $title   = trim((string) $this->request->getPost('title'));
        if ($title === '') {
            return redirect()->back()->with('error', 'Template task title is required.');
        }
        $phase = in_array((string) $this->request->getPost('phase'), ['before', 'on_day', 'after'], true)
            ? (string) $this->request->getPost('phase') : 'before';
        $prio  = in_array((string) $this->request->getPost('default_priority'), ['low', 'medium', 'high'], true)
            ? (string) $this->request->getPost('default_priority') : 'medium';

        $this->coreModel->insertTaskTemplate([
            'title'            => $title,
            'description'      => trim((string) $this->request->getPost('description')),
            'phase'            => $phase,
            'default_post'     => trim((string) $this->request->getPost('default_post')) ?: 'Core Member',
            'default_priority' => $prio,
            'offset_hours'     => (int) ($this->request->getPost('offset_hours') ?: ($phase === 'before' ? -48 : ($phase === 'after' ? 24 : 2))),
            'is_active'        => 1,
            'created_by'       => $this->currentUserId(),
            'created_at'       => date('Y-m-d H:i:s'),
        ]);

        return redirect()->to($eventId > 0 ? $this->hubUrl($eventId, 'templates') : base_url('core?tab=templates'))
            ->with('success', 'Saved common work to reusable event library.');
    }

    public function deleteTemplate(int $tplId)
    {
        $eventId = (int) ($this->request->getPost('event_id') ?: 0);
        $this->coreModel->deleteTaskTemplate($tplId);
        return redirect()->to($eventId > 0 ? $this->hubUrl($eventId, 'templates') : base_url('core?tab=templates'))
            ->with('success', 'Deleted common task template.');
    }

    // =========================================================================
    // OFFLINE MODE DATA IMPORT (PARTICIPANTS, JUDGES, CORE LIST)
    // =========================================================================
    public function importOfflineData(int $eventId)
    {
        $event = $this->eventModel->findActive($eventId);
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }

        $importType = (string) ($this->request->getPost('import_type') ?: 'participants');
        $svc        = new OfflineImportService($this->db);
        $parsed     = $svc->parseSpreadsheetInput($this->request->getFile('offline_csv'), (string) $this->request->getPost('bulk_text'));

        if (! $parsed['ok']) {
            return redirect()->to($this->hubUrl($eventId, 'offline'))->with('error', $parsed['error']);
        }

        $rows = $parsed['rows'];
        if ($importType === 'judges') {
            $res = $svc->importJudges($eventId, $rows, $this->currentUserId());
            $this->audit->log('offline.import_judges', 'offline', "Imported {$res['imported']} offline judges for event #{$eventId}");
            return redirect()->to($this->hubUrl($eventId, 'offline'))
                ->with('success', "Imported {$res['imported']} judge(s) into Jury Panel & Lab Judge Allocation (skipped {$res['skipped']}).");
        }

        if ($importType === 'core') {
            $createLogins = ! empty($this->request->getPost('create_core_logins'));
            $res          = $svc->importCoreMembers($eventId, $rows, $this->currentUserId(), $createLogins);
            $credNote     = '';
            if (! empty($res['credentials'])) {
                session()->setFlashdata('generated_core_credentials', $res['credentials']);
                $credNote = ' Created ' . $res['logins_created'] . ' login account(s) by post (shown below).';
            }
            $this->audit->log('offline.import_core', 'offline', "Imported {$res['imported']} core members for event #{$eventId}");
            return redirect()->to($this->hubUrl($eventId, 'members'))
                ->with('success', "Imported {$res['imported']} Core Committee member(s) into directory & lab core zone." . $credNote);
        }

        $res = $svc->importParticipants($eventId, $rows, $this->currentUserId());
        $this->audit->log('offline.import_participants', 'offline', "Imported {$res['imported']} offline participants for event #{$eventId}");
        return redirect()->to($this->hubUrl($eventId, 'offline'))
            ->with('success', "Imported {$res['imported']} participant(s), {$res['teams_created']} team(s), and {$res['submissions_created']} evaluation entry(ies). Ready for 3D Lab Allocation, Judging & Certificates!");
    }

    public function downloadOfflineSample(string $type)
    {
        $samples = [
            'participants' => [
                ['full_name', 'email', 'phone', 'college_name', 'department', 'team_name', 'project_title'],
                ['Aarav Sharma', 'aarav@gmail.com', '9820011223', 'TSEC Mumbai', 'Computer Engineering', 'QuantumX', 'Smart Campus Twin'],
                ['Diya Nair', 'diya@gmail.com', '9820044556', 'VJTI Mumbai', 'IT', 'QuantumX', 'Smart Campus Twin'],
                ['Rohan Kulkarni', 'rohan@gmail.com', '9820077889', 'DJ Sanghvi', 'EXTC', 'Solo Entry', 'Voice Aid System'],
            ],
            'judges' => [
                ['full_name', 'email', 'organization', 'designation', 'expertise'],
                ['Dr. Meera Iyer', 'meera.iyer@college.edu', 'IIT Bombay', 'Associate Professor', 'AI & Systems'],
                ['Karan Malhotra', 'karan.m@techcorp.in', 'TechCorp India', 'Principal Architect', 'Product & Architecture'],
            ],
            'core' => [
                ['full_name', 'email', 'phone', 'post_title', 'department', 'team_zone', 'assigned_room', 'create_login'],
                ['Sonal Tripathi', 'sonal.core@college.edu', '9811122233', 'Event Head', 'Computer Engineering', 'Command Desk', 'Auditorium', 'yes'],
                ['Vikram Joshi', 'vikram.tech@college.edu', '9811144455', 'Technical & Lab Lead', 'IT', 'Lab Wing A', 'Lab 201', 'yes'],
                ['Neha Sawant', 'neha.reg@college.edu', '9811166677', 'Registration Head', 'EXTC', 'Main Gate', 'Foyer Desk 1', 'no'],
            ],
        ];
        $rows = $samples[$type] ?? $samples['participants'];
        $fp   = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($fp, $row);
        }
        rewind($fp);
        $csv = (string) stream_get_contents($fp);
        fclose($fp);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="offline-sample-' . $type . '.csv"')
            ->setBody($csv);
    }

    /**
     * @return array{0: int, 1: string, 2: string}
     */
    private function provisionCoreLogin(int $eventId, string $name, string $email, string $post, string $dept, string $phone): array
    {
        $roleModel  = new RoleModel($this->db);
        $userModel  = new UserModel($this->db);
        $event      = $this->eventModel->findActive($eventId);
        $isLead     = stripos($post, 'coordinator') !== false || stripos($post, 'faculty') !== false || stripos($post, 'head') !== false;
        $role       = $isLead ? $roleModel->findByName('teacher') : $roleModel->findByName('verifier');
        if (! $role) {
            $role = $roleModel->findByName('verifier') ?: $roleModel->findByName('teacher');
        }

        $uname = 'core_' . (substr(preg_replace('/[^a-z0-9]/', '', strtolower($name)) ?: 'mem', 0, 8)) . '_' . random_int(100, 999);
        while ($this->db->table('users')->where('username', $uname)->countAllResults() > 0) {
            $uname = 'core_' . random_int(1000, 9999);
        }
        $tempPass = 'Outplay@' . random_int(1000, 9999);
        $now      = date('Y-m-d H:i:s');

        $uid = $userModel->createUserWithRole([
            'college_id'        => ! empty($event['college_id']) ? (int) $event['college_id'] : $this->currentCollegeId(),
            'role_id'           => (int) ($role['id'] ?? 5),
            'name'              => $name,
            'email'             => $email,
            'username'          => $uname,
            'phone'             => $phone ?: null,
            'department'        => $dept ?: null,
            'password_hash'     => password_hash($tempPass, PASSWORD_BCRYPT),
            'is_active'         => 1,
            'email_verified_at' => $now,
            'created_by'        => $this->currentUserId(),
            'created_at'        => $now,
            'updated_at'        => $now,
        ], $this->currentUserId());

        return [$uid, $uname, $tempPass];
    }
}

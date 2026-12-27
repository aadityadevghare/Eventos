<?php

namespace App\Services;

use App\Models\CollegeModel;
use App\Models\CoreCommitteeModel;
use App\Models\JudgeAssignmentModel;
use App\Models\RoleModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Unified Offline CSV/Sheet Importer for Events running partially or fully offline.
 * Populates Participants (+ Teams & Approved Registrations), Judges, and Core Committee
 * (+ optional login accounts by post) so 3D Lab Allocation, Judging, Passes, Core Tasks,
 * Certificates, and Custom Reports work seamlessly without requiring online pre-signup.
 */
class OfflineImportService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Reads uploaded file or pasted bulk CSV/TSV lines into normalized [headers, rows].
     *
     * @return array{ok: bool, headers?: list<string>, rows?: list<array<string, string>>, error?: string}
     */
    public function parseSpreadsheetInput($uploadedFile, string $bulkText): array
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '512M');

        $handle = null;
        if ($uploadedFile && $uploadedFile->getError() === UPLOAD_ERR_OK && ! $uploadedFile->hasMoved()) {
            $ext = strtolower($uploadedFile->getClientExtension() ?: pathinfo($uploadedFile->getName(), PATHINFO_EXTENSION));
            if ($ext !== '' && ! in_array($ext, ['csv', 'tsv', 'txt'], true)) {
                return ['ok' => false, 'error' => 'Please upload a valid .csv, .tsv, or .txt spreadsheet file.'];
            }
            $handle = @fopen($uploadedFile->getTempName(), 'r');
        } elseif (trim($bulkText) !== '') {
            $handle = fopen('php://temp', 'r+');
            fwrite($handle, trim($bulkText));
            rewind($handle);
        }

        if (! $handle) {
            return ['ok' => false, 'error' => 'Upload a CSV file or paste rows first.'];
        }

        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);
            return ['ok' => false, 'error' => 'Submitted sheet is empty.'];
        }
        $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine) ?? $firstLine;
        $delim     = (substr_count($firstLine, "\t") > substr_count($firstLine, ',')) ? "\t" : ',';
        rewind($handle);

        $headers = null;
        $rows    = [];
        while (($raw = fgetcsv($handle, 0, $delim)) !== false) {
            if ($raw === [null] || count(array_filter($raw, static fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            if ($headers === null) {
                $firstCell = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($raw[0] ?? '')) ?? '';
                $raw[0]    = $firstCell;
                $headers   = array_map(static fn ($h): string => self::normKey((string) $h), $raw);
                continue;
            }
            $assoc = [];
            foreach ($headers as $idx => $hk) {
                if ($hk === '') {
                    continue;
                }
                $assoc[$hk] = trim((string) ($raw[$idx] ?? ''));
            }
            $rows[] = $assoc;
        }
        fclose($handle);

        if ($headers === null || $rows === []) {
            return ['ok' => false, 'error' => 'No data rows found below the header line.'];
        }

        return ['ok' => true, 'headers' => $headers, 'rows' => $rows];
    }

    /**
     * Imports offline participants & teams directly into users, colleges, teams, registrations,
     * and (when project_title is present) round-1 project_submissions so lab & judge allocations work immediately.
     *
     * @return array{imported: int, teams_created: int, submissions_created: int, skipped: int}
     */
    public function importParticipants(int $eventId, array $rows, int $actorId): array
    {
        $roleModel    = new RoleModel($this->db);
        $userModel    = new UserModel($this->db);
        $collegeModel = new CollegeModel($this->db);
        $studentRole  = $roleModel->findByName('student');
        $event        = $this->db->table('events')->where('id', $eventId)->get()->getRowArray();
        $roundOne     = $this->db->table('event_rounds')->where('event_id', $eventId)->orderBy('round_number', 'ASC')->limit(1)->get()->getRowArray();
        $now          = date('Y-m-d H:i:s');

        $imported           = 0;
        $teamsCreated       = 0;
        $submissionsCreated = 0;
        $skipped            = 0;

        foreach ($rows as $r) {
            $name = self::pick($r, ['full_name', 'name', 'participant_name', 'student_name', 'holder_name', 'participant']);
            if ($name === '') {
                $skipped++;
                continue;
            }

            $email = strtolower(self::pick($r, ['email', 'email_address', 'personal_email', 'mail']));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $slug  = substr(preg_replace('/[^a-z0-9]/', '', strtolower($name)) ?: 'guest', 0, 12);
                $email = "offline_{$eventId}_{$slug}_" . substr(md5($name . microtime()), 0, 5) . '@offline.local';
            }

            $phone       = self::pick($r, ['phone', 'mobile', 'contact']);
            $collegeName = self::pick($r, ['college_name', 'college', 'institution']) ?: 'Participating Institution';
            $dept        = self::pick($r, ['department', 'branch', 'dept']);
            $teamName    = self::pick($r, ['team_name', 'team', 'group_name', 'group']);
            $projectName = self::pick($r, ['project_title', 'project', 'topic', 'entry_title']);

            // Resolve college
            $collegeId = ! empty($event['college_id']) ? (int) $event['college_id'] : null;
            $colRow    = $this->db->table('colleges')->where('LOWER(name)', strtolower($collegeName))->where('deleted_at IS NULL', null, false)->get()->getRowArray();
            if ($colRow) {
                $collegeId = (int) $colRow['id'];
            } else {
                $code = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $collegeName) ?: 'COL', 0, 8)) . random_int(10, 99);
                $collegeModel->insert([
                    'name'       => $collegeName,
                    'code'       => $code,
                    'is_active'  => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $collegeId = (int) $this->db->insertID();
            }

            // Resolve or create student user
            $user = $this->db->table('users')->where('LOWER(email)', $email)->where('deleted_at IS NULL', null, false)->get()->getRowArray();
            if (! $user) {
                $uname = 'part_' . random_int(10000, 99999);
                while ($this->db->table('users')->where('username', $uname)->countAllResults() > 0) {
                    $uname = 'part_' . random_int(10000, 99999);
                }
                $userId = $userModel->createUserWithRole([
                    'college_id'        => $collegeId,
                    'role_id'           => (int) ($studentRole['id'] ?? 6),
                    'name'              => $name,
                    'email'             => $email,
                    'username'          => $uname,
                    'phone'             => $phone ?: null,
                    'department'        => $dept ?: null,
                    'password_hash'     => password_hash(bin2hex(random_bytes(8)), PASSWORD_BCRYPT),
                    'is_active'         => 1,
                    'email_verified_at' => $now,
                    'created_by'        => $actorId,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ], $actorId);
            } else {
                $userId = (int) $user['id'];
            }

            // Resolve or create team if team_name provided
            $teamId = null;
            if ($teamName !== '') {
                $teamRow = $this->db->table('teams')->where('event_id', $eventId)->where('LOWER(team_name)', strtolower($teamName))->get()->getRowArray();
                if ($teamRow) {
                    $teamId = (int) $teamRow['id'];
                } else {
                    $tCode = 'TM-' . strtoupper(substr(md5($eventId . $teamName . microtime()), 0, 6));
                    $this->db->table('teams')->insert([
                        'event_id'       => $eventId,
                        'team_name'      => $teamName,
                        'team_code'      => $tCode,
                        'leader_user_id' => $userId,
                        'status'         => 'approved',
                        'created_at'     => $now,
                        'updated_at'     => $now,
                    ]);
                    $teamId = (int) $this->db->insertID();
                    $teamsCreated++;
                }

                $tmExists = $this->db->table('team_members')->where(['team_id' => $teamId, 'user_id' => $userId])->countAllResults();
                if ($tmExists === 0) {
                    $this->db->table('team_members')->insert([
                        'team_id'      => $teamId,
                        'user_id'      => $userId,
                        'role_in_team' => 'member',
                        'joined_at'    => $now,
                    ]);
                }
            }

            // Upsert approved registration
            $reg = $this->db->table('registrations')->where(['event_id' => $eventId, 'user_id' => $userId])->get()->getRowArray();
            if (! $reg) {
                $this->db->table('registrations')->insert([
                    'event_id'          => $eventId,
                    'user_id'           => $userId,
                    'team_id'           => $teamId,
                    'college_id'        => $collegeId,
                    'registration_code' => 'REG-OFF-' . strtoupper(bin2hex(random_bytes(3))),
                    'registration_type' => $teamId ? 'team' : 'individual',
                    'kyc_status'        => 'verified',
                    'approval_status'   => 'approved',
                    'approved_by'       => $actorId,
                    'approved_at'       => $now,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]);
                $imported++;
            } else {
                $this->db->table('registrations')->where('id', (int) $reg['id'])->update([
                    'team_id'         => $teamId ?? $reg['team_id'],
                    'approval_status' => 'approved',
                    'kyc_status'      => 'verified',
                    'updated_at'      => $now,
                ]);
                $imported++;
            }

            // Create Round-1 submission stub if project/entry title is provided so Judge Allocation sees it immediately
            if ($projectName !== '' && $roundOne) {
                $subQ = $this->db->table('project_submissions')
                    ->where(['event_id' => $eventId, 'round_id' => (int) $roundOne['id']]);
                if ($teamId) {
                    $subQ->where('team_id', $teamId);
                } else {
                    $subQ->where('user_id', $userId);
                }
                if ($subQ->countAllResults() === 0) {
                    $this->db->table('project_submissions')->insert([
                        'event_id'            => $eventId,
                        'round_id'            => (int) $roundOne['id'],
                        'team_id'             => $teamId,
                        'user_id'             => $userId,
                        'submission_code'     => 'SUB-' . strtoupper(bin2hex(random_bytes(3))),
                        'anonymous_eval_code' => 'ANON-' . strtoupper(substr(md5($eventId . $projectName . microtime()), 0, 5)),
                        'project_title'       => $projectName,
                        'project_description' => 'Imported via Offline Event Roster (' . ($teamName !== '' ? $teamName : $name) . ').',
                        'github_repo_url'     => self::pick($r, ['submission_link', 'github_repo_url', 'link']) ?: 'N/A (Offline / In-Person Entry)',
                        'status'              => 'locked',
                        'is_locked'           => 1,
                        'locked_at'           => $now,
                        'submitted_at'        => $now,
                        'created_at'          => $now,
                        'updated_at'          => $now,
                    ]);
                    $submissionsCreated++;
                }
            }
        }

        return [
            'imported'            => $imported,
            'teams_created'       => $teamsCreated,
            'submissions_created' => $submissionsCreated,
            'skipped'             => $skipped,
        ];
    }

    /**
     * Imports offline judges into users + judge_profiles.
     *
     * @return array{imported: int, skipped: int}
     */
    public function importJudges(int $eventId, array $rows, int $actorId): array
    {
        $roleModel     = new RoleModel($this->db);
        $userModel     = new UserModel($this->db);
        $judgeAssign   = new JudgeAssignmentModel($this->db);
        $judgeRole     = $roleModel->findByName('judge');
        $event         = $this->db->table('events')->where('id', $eventId)->get()->getRowArray();
        $now           = date('Y-m-d H:i:s');
        $imported      = 0;
        $skipped       = 0;

        foreach ($rows as $r) {
            $name = self::pick($r, ['full_name', 'name', 'judge_name']);
            if ($name === '') {
                $skipped++;
                continue;
            }
            $email = strtolower(self::pick($r, ['email', 'email_address', 'mail']));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $slug  = substr(preg_replace('/[^a-z0-9]/', '', strtolower($name)) ?: 'judge', 0, 10);
                $email = "judge_{$eventId}_{$slug}_" . substr(md5($name . microtime()), 0, 4) . '@offline.local';
            }

            $org       = self::pick($r, ['organization', 'college', 'company', 'org']) ?: 'External Jury';
            $desig     = self::pick($r, ['designation', 'title', 'post']) ?: 'Judge / Evaluator';
            $expertise = self::pick($r, ['expertise', 'expertise_area', 'domain', 'track']) ?: 'General Evaluation';

            $user = $this->db->table('users')->where('LOWER(email)', $email)->where('deleted_at IS NULL', null, false)->get()->getRowArray();
            if (! $user) {
                $uname = 'judge_' . random_int(1000, 9999);
                while ($this->db->table('users')->where('username', $uname)->countAllResults() > 0) {
                    $uname = 'judge_' . random_int(1000, 9999);
                }
                $userId = $userModel->createUserWithRole([
                    'college_id'        => ! empty($event['college_id']) ? (int) $event['college_id'] : null,
                    'role_id'           => (int) ($judgeRole['id'] ?? 4),
                    'name'              => $name,
                    'email'             => $email,
                    'username'          => $uname,
                    'password_hash'     => password_hash(bin2hex(random_bytes(8)), PASSWORD_BCRYPT),
                    'is_active'         => 1,
                    'email_verified_at' => $now,
                    'created_by'        => $actorId,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ], $actorId);
            } else {
                $userId = (int) $user['id'];
            }

            $hasProf = $this->db->table('judge_profiles')->where('user_id', $userId)->countAllResults();
            if ($hasProf === 0) {
                $judgeAssign->createJudgeProfile([
                    'user_id'        => $userId,
                    'event_id'       => $eventId,
                    'organization'   => $org,
                    'designation'    => $desig,
                    'expertise_area' => $expertise,
                    'created_by'     => $actorId,
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ]);
            }
            $imported++;
        }

        return ['imported' => $imported, 'skipped' => $skipped];
    }

    /**
     * Imports Core Committee / Organizing Team members with their post titles and zone/room duty,
     * and optionally creates login accounts by post when requested.
     *
     * @return array{imported: int, logins_created: int, skipped: int, credentials: list<array{name: string, email: string, username: string, post: string, temp_password: string}>}
     */
    public function importCoreMembers(int $eventId, array $rows, int $actorId, bool $createLogins = false): array
    {
        $coreModel   = new CoreCommitteeModel($this->db);
        $roleModel   = new RoleModel($this->db);
        $userModel   = new UserModel($this->db);
        $verifierRol = $roleModel->findByName('verifier');
        $teacherRol  = $roleModel->findByName('teacher');
        $event       = $this->db->table('events')->where('id', $eventId)->get()->getRowArray();
        $now         = date('Y-m-d H:i:s');

        $imported      = 0;
        $loginsCreated = 0;
        $skipped       = 0;
        $creds         = [];

        foreach ($rows as $r) {
            $name = self::pick($r, ['full_name', 'name', 'member_name']);
            if ($name === '') {
                $skipped++;
                continue;
            }
            $email = strtolower(self::pick($r, ['email', 'email_address', 'mail']));
            $post  = self::pick($r, ['post', 'post_title', 'designation', 'role', 'duty']) ?: 'Core Member';
            $dept  = self::pick($r, ['department', 'dept', 'branch']);
            $phone = self::pick($r, ['phone', 'mobile', 'contact']);
            $zone  = self::pick($r, ['team_zone', 'zone', 'committee', 'team']);
            $room  = self::pick($r, ['assigned_room', 'room', 'lab', 'hall', 'venue']);
            $wantL = $createLogins || in_array(strtolower(self::pick($r, ['create_login', 'login'])), ['1', 'yes', 'true'], true);

            $userId = null;
            if ($email !== '') {
                $u = $this->db->table('users')->where('LOWER(email)', $email)->where('deleted_at IS NULL', null, false)->get()->getRowArray();
                if ($u) {
                    $userId = (int) $u['id'];
                } elseif ($wantL && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $isLeadRole = stripos($post, 'coordinator') !== false || stripos($post, 'faculty') !== false || stripos($post, 'head') !== false;
                    $targetRole = $isLeadRole && $teacherRol ? $teacherRol : ($verifierRol ?: $teacherRol);
                    $uname      = 'core_' . substr(preg_replace('/[^a-z0-9]/', '', strtolower($name)) ?: 'mem', 0, 8) . '_' . random_int(100, 999);
                    $tempPass   = 'Outplay@' . random_int(1000, 9999);
                    $userId     = $userModel->createUserWithRole([
                        'college_id'        => ! empty($event['college_id']) ? (int) $event['college_id'] : null,
                        'role_id'           => (int) ($targetRole['id'] ?? 5),
                        'name'              => $name,
                        'email'             => $email,
                        'username'          => $uname,
                        'phone'             => $phone ?: null,
                        'department'        => $dept ?: null,
                        'password_hash'     => password_hash($tempPass, PASSWORD_BCRYPT),
                        'is_active'         => 1,
                        'email_verified_at' => $now,
                        'created_by'        => $actorId,
                        'created_at'        => $now,
                        'updated_at'        => $now,
                    ], $actorId);
                    $loginsCreated++;
                    $creds[] = [
                        'name'          => $name,
                        'email'         => $email,
                        'username'      => $uname,
                        'post'          => $post,
                        'temp_password' => $tempPass,
                    ];
                }
            }

            $coreModel->upsertMember([
                'event_id'      => $eventId,
                'user_id'       => $userId,
                'full_name'     => $name,
                'email'         => $email,
                'phone'         => $phone,
                'post_title'    => $post,
                'department'    => $dept,
                'team_zone'     => $zone,
                'assigned_room' => $room,
                'source'        => 'offline_csv',
                'created_by'    => $actorId,
            ]);
            $imported++;
        }

        return [
            'imported'       => $imported,
            'logins_created' => $loginsCreated,
            'skipped'        => $skipped,
            'credentials'    => $creds,
        ];
    }

    public static function normKey(string $s): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(trim($s))), '_');
    }

    private static function pick(array $row, array $candidates): string
    {
        foreach ($candidates as $c) {
            if (! empty($row[$c])) {
                return trim((string) $row[$c]);
            }
        }
        return '';
    }
}

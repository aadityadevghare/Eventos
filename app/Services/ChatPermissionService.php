<?php

namespace App\Services;

/**
 * Enforces server-side RBAC, table/column allowlists, sensitive-field redaction,
 * and row-level SQL subquery scoping for all chatbot queries and reports.
 * Never trusts role or identity values supplied by the browser.
 */
class ChatPermissionService
{
    /**
     * Sensitive columns that must never be returned or queried by the chatbot.
     *
     * @var list<string>
     */
    private array $blockedColumns = [
        'password_hash',
        'password_reset_token',
        'password_reset_expires_at',
        'email_otp_hash',
        'email_otp_expires_at',
        'email_otp_attempts',
        'google_id',
        'group_login_code',
        'file_path',
        'qr_code_path',
        'pdf_path',
        'qr_token',
        'verification_token',
        'smtp_pass',
        'raw_metadata',
        'snapshot_json',
        'old_values_json',
        'new_values_json',
        'ai_analysis_json',
        'layout_config',
        'email_or_username',
    ];

    /**
     * Build the authoritative actor context strictly from the server session.
     */
    public function resolveActorFromSession(): array
    {
        $session  = session();
        $loggedIn = (bool) $session->get('auth_logged_in');
        if (! $loggedIn) {
            return [
                'logged_in'    => false,
                'user_id'      => 0,
                'name'         => 'Guest',
                'email'        => '',
                'role'         => 'guest',
                'role_display' => 'Guest Visitor',
                'college_id'   => null,
                'college_name' => '',
                'permissions'  => [],
            ];
        }

        $collegeId = $session->get('auth_college_id');

        return [
            'logged_in'    => true,
            'user_id'      => (int) ($session->get('auth_user_id') ?? 0),
            'name'         => (string) ($session->get('auth_name') ?? 'User'),
            'email'        => (string) ($session->get('auth_email') ?? ''),
            'role'         => (string) ($session->get('auth_role') ?? 'guest'),
            'role_display' => (string) ($session->get('auth_role_display') ?? 'User'),
            'college_id'   => $collegeId ? (int) $collegeId : null,
            'college_name' => (string) ($session->get('auth_college_name') ?? ''),
            'permissions'  => (array) ($session->get('auth_permissions') ?? []),
        ];
    }

    public function getBlockedColumns(): array
    {
        return $this->blockedColumns;
    }

    /**
     * Returns the allowlisted table specs with parameterized row-level SQL scopes
     * for the given actor. Any table not listed here is strictly forbidden.
     *
     * Each entry:
     * - columns: list<string> safe selectable columns
     * - sql: string|null (null = direct table SELECT of safe columns, or subquery SQL with ? bindings)
     * - bindings: list<mixed>
     * - notes: string schema hint for the LLM
     *
     * @return array<string, array{columns: list<string>, sql: ?string, bindings: list<mixed>, notes: string}>
     */
    public function getScopedTablePolicies(array $actor): array
    {
        $role      = $actor['role'] ?? 'guest';
        $userId    = (int) ($actor['user_id'] ?? 0);
        $collegeId = ! empty($actor['college_id']) ? (int) $actor['college_id'] : null;

        if ($role === 'guest' || $userId <= 0) {
            return $this->guestPolicies();
        }

        return match ($role) {
            'student'           => $this->studentPolicies($userId),
            'judge'             => $this->judgePolicies($userId),
            'teacher'           => $this->teacherOrPresidentPolicies($userId, $collegeId, 'teacher'),
            'college_president' => $this->teacherOrPresidentPolicies($userId, $collegeId, 'college_president'),
            'verifier'          => $this->verifierPolicies($userId, $collegeId),
            'super_admin'       => $this->superAdminPolicies(),
            default             => $this->guestPolicies(),
        };
    }

    public function canGenerateReportType(array $actor, string $reportType): bool
    {
        $role = $actor['role'] ?? 'guest';
        return in_array($role, ['super_admin', 'college_president', 'teacher'], true);
    }

    public function canGenerateImages(array $actor): bool
    {
        if (empty($actor['logged_in'])) {
            return false;
        }

        return in_array((string) ($actor['role'] ?? ''), ['super_admin', 'college_president', 'teacher'], true);
    }

    /**
     * Returns an SQL filter clause (`e.deleted_at IS NULL ...`) and bindings
     * for scoping `events` queries by role.
     *
     * @return array{where: string, bindings: list<mixed>}
     */
    public function getAuthorizedEventsFilter(array $actor, string $alias = 'e'): array
    {
        $role      = $actor['role'] ?? 'guest';
        $userId    = (int) ($actor['user_id'] ?? 0);
        $collegeId = ! empty($actor['college_id']) ? (int) $actor['college_id'] : null;
        $p         = $alias !== '' ? $alias . '.' : '';

        if ($role === 'super_admin') {
            return ['where' => "{$p}deleted_at IS NULL", 'bindings' => []];
        }

        if ($role === 'college_president') {
            if ($collegeId) {
                return ['where' => "{$p}deleted_at IS NULL AND {$p}college_id = ?", 'bindings' => [$collegeId]];
            }
            return ['where' => "{$p}deleted_at IS NULL", 'bindings' => []];
        }

        if ($role === 'teacher') {
            if ($collegeId) {
                return [
                    'where'    => "{$p}deleted_at IS NULL AND ({$p}college_id = ? OR {$p}created_by = ? OR {$p}id IN (SELECT ep.event_id FROM event_permissions ep WHERE ep.user_id = ? AND ep.is_active = 1))",
                    'bindings' => [$collegeId, $userId, $userId],
                ];
            }
            return ['where' => "{$p}deleted_at IS NULL", 'bindings' => []];
        }

        if ($role === 'judge') {
            return [
                'where'    => "{$p}deleted_at IS NULL AND {$p}id IN (SELECT DISTINCT ja.event_id FROM judge_assignments ja WHERE ja.judge_user_id = ?)",
                'bindings' => [$userId],
            ];
        }

        if ($role === 'student') {
            return [
                'where'    => "{$p}deleted_at IS NULL AND {$p}approval_status = 'approved' AND {$p}status != 'draft'",
                'bindings' => [],
            ];
        }

        return [
            'where'    => "{$p}deleted_at IS NULL AND {$p}approval_status = 'approved' AND {$p}status IN ('upcoming','registration_open','registration_closed','ongoing','evaluation','results_published','completed')",
            'bindings' => [],
        ];
    }

    private function guestPolicies(): array
    {
        return [
            'colleges' => [
                'columns'  => ['id', 'name', 'code', 'city', 'state', 'website', 'is_active'],
                'sql'      => 'SELECT id, name, code, city, state, website, is_active FROM colleges WHERE is_active = 1',
                'bindings' => [],
                'notes'    => 'Active participating colleges.',
            ],
            'event_categories' => [
                'columns'  => ['id', 'name', 'slug', 'description', 'is_active'],
                'sql'      => 'SELECT id, name, slug, description, is_active FROM event_categories WHERE is_active = 1',
                'bindings' => [],
                'notes'    => 'Event categories (Hackathon, Coding Contest, etc.).',
            ],
            'events' => [
                'columns'  => ['id', 'college_id', 'category_id', 'title', 'slug', 'description', 'event_type', 'organizing_department', 'venue', 'start_date', 'end_date', 'registration_start', 'registration_deadline', 'max_participants', 'is_team_event', 'min_team_size', 'max_team_size', 'registration_fee', 'total_rounds', 'status', 'results_published_at', 'marks_revealed'],
                'sql'      => "SELECT id, college_id, category_id, title, slug, description, event_type, organizing_department, venue, start_date, end_date, registration_start, registration_deadline, max_participants, is_team_event, min_team_size, max_team_size, registration_fee, total_rounds, status, results_published_at, marks_revealed FROM events WHERE deleted_at IS NULL AND approval_status = 'approved' AND status IN ('upcoming','registration_open','registration_closed','ongoing','evaluation','results_published','completed')",
                'bindings' => [],
                'notes'    => 'Published public events and registration timelines.',
            ],
            'event_rounds' => [
                'columns'  => ['id', 'event_id', 'round_number', 'round_name', 'description', 'start_date', 'end_date', 'submission_deadline', 'max_marks', 'is_final_round', 'status'],
                'sql'      => "SELECT er.id, er.event_id, er.round_number, er.round_name, er.description, er.start_date, er.end_date, er.submission_deadline, er.max_marks, er.is_final_round, er.status FROM event_rounds er INNER JOIN events e ON e.id = er.event_id WHERE e.deleted_at IS NULL AND e.approval_status = 'approved' AND e.status IN ('upcoming','registration_open','registration_closed','ongoing','evaluation','results_published','completed')",
                'bindings' => [],
                'notes'    => 'Rounds and submission deadlines for public events.',
            ],
            'event_rules' => [
                'columns'  => ['id', 'event_id', 'rule_title', 'rule_description', 'sort_order'],
                'sql'      => "SELECT r.id, r.event_id, r.rule_title, r.rule_description, r.sort_order FROM event_rules r INNER JOIN events e ON e.id = r.event_id WHERE e.deleted_at IS NULL AND e.approval_status = 'approved' AND e.status IN ('upcoming','registration_open','registration_closed','ongoing','evaluation','results_published','completed')",
                'bindings' => [],
                'notes'    => 'Official rules of public events.',
            ],
        ];
    }

    private function studentPolicies(int $userId): array
    {
        return [
            'colleges' => [
                'columns'  => ['id', 'name', 'code', 'city', 'state', 'website', 'is_active'],
                'sql'      => 'SELECT id, name, code, city, state, website, is_active FROM colleges WHERE is_active = 1',
                'bindings' => [],
                'notes'    => 'Participating colleges (use events.college_id or users.college_id).',
            ],
            'event_categories' => [
                'columns'  => ['id', 'name', 'slug', 'description', 'is_active'],
                'sql'      => 'SELECT id, name, slug, description, is_active FROM event_categories WHERE is_active = 1',
                'bindings' => [],
                'notes'    => 'Event categories.',
            ],
            'events' => [
                'columns'  => ['id', 'college_id', 'category_id', 'title', 'slug', 'description', 'event_type', 'organizing_department', 'venue', 'start_date', 'end_date', 'registration_start', 'registration_deadline', 'max_participants', 'is_team_event', 'min_team_size', 'max_team_size', 'registration_fee', 'total_rounds', 'status', 'results_published_at', 'marks_revealed'],
                'sql'      => "SELECT id, college_id, category_id, title, slug, description, event_type, organizing_department, venue, start_date, end_date, registration_start, registration_deadline, max_participants, is_team_event, min_team_size, max_team_size, registration_fee, total_rounds, status, results_published_at, marks_revealed FROM events WHERE deleted_at IS NULL AND approval_status = 'approved' AND status != 'draft'",
                'bindings' => [],
                'notes'    => 'Approved public events. status = "registration_open" means open for registration.',
            ],
            'event_rounds' => [
                'columns'  => ['id', 'event_id', 'round_number', 'round_name', 'description', 'start_date', 'end_date', 'submission_deadline', 'max_marks', 'weightage', 'is_final_round', 'rubric_id', 'status'],
                'sql'      => "SELECT er.id, er.event_id, er.round_number, er.round_name, er.description, er.start_date, er.end_date, er.submission_deadline, er.max_marks, er.weightage, er.is_final_round, er.rubric_id, er.status FROM event_rounds er INNER JOIN events e ON e.id = er.event_id WHERE e.deleted_at IS NULL AND e.approval_status = 'approved' AND e.status != 'draft'",
                'bindings' => [],
                'notes'    => 'Rounds, dates, and submission deadlines for events.',
            ],
            'event_rules' => [
                'columns'  => ['id', 'event_id', 'rule_title', 'rule_description', 'sort_order'],
                'sql'      => "SELECT r.id, r.event_id, r.rule_title, r.rule_description, r.sort_order FROM event_rules r INNER JOIN events e ON e.id = r.event_id WHERE e.deleted_at IS NULL AND e.approval_status = 'approved' AND e.status != 'draft'",
                'bindings' => [],
                'notes'    => 'Event rules.',
            ],
            'evaluation_rubrics' => [
                'columns'  => ['id', 'event_id', 'title', 'description', 'total_max_marks'],
                'sql'      => 'SELECT id, event_id, title, description, total_max_marks FROM evaluation_rubrics',
                'bindings' => [],
                'notes'    => 'Evaluation rubric titles and max marks.',
            ],
            'rubric_criteria' => [
                'columns'  => ['id', 'rubric_id', 'criterion_name', 'description', 'scoring_guideline', 'max_marks', 'weightage', 'sort_order'],
                'sql'      => 'SELECT id, rubric_id, criterion_name, description, scoring_guideline, max_marks, weightage, sort_order FROM rubric_criteria',
                'bindings' => [],
                'notes'    => 'Criteria within evaluation rubrics.',
            ],
            'users' => [
                'columns'  => ['id', 'college_id', 'name', 'email', 'username', 'department', 'academic_year', 'created_at'],
                'sql'      => 'SELECT id, college_id, name, email, username, department, academic_year, created_at FROM users WHERE id = ? AND deleted_at IS NULL',
                'bindings' => [$userId],
                'notes'    => 'STRICTLY scoped to ONLY the logged-in student own row (other users are hidden).',
            ],
            'participant_profiles' => [
                'columns'  => ['id', 'user_id', 'college_id', 'roll_number', 'department', 'academic_year', 'github_url', 'portfolio_url', 'skills'],
                'sql'      => 'SELECT id, user_id, college_id, roll_number, department, academic_year, github_url, portfolio_url, skills FROM participant_profiles WHERE user_id = ?',
                'bindings' => [$userId],
                'notes'    => 'Logged-in student own participant profile only.',
            ],
            'registrations' => [
                'columns'  => ['id', 'registration_code', 'event_id', 'user_id', 'team_id', 'college_id', 'registration_type', 'kyc_status', 'approval_status', 'rejection_reason', 'approved_at', 'created_at'],
                'sql'      => 'SELECT id, registration_code, event_id, user_id, team_id, college_id, registration_type, kyc_status, approval_status, rejection_reason, approved_at, created_at FROM registrations WHERE user_id = ?',
                'bindings' => [$userId],
                'notes'    => 'ONLY the logged-in student own event registrations.',
            ],
            'teams' => [
                'columns'  => ['id', 'event_id', 'team_code', 'team_name', 'leader_user_id', 'topic_id', 'status', 'created_at'],
                'sql'      => 'SELECT id, event_id, team_code, team_name, leader_user_id, topic_id, status, created_at FROM teams WHERE leader_user_id = ? OR id IN (SELECT team_id FROM team_members WHERE user_id = ?)',
                'bindings' => [$userId, $userId],
                'notes'    => 'ONLY teams the student leads or belongs to.',
            ],
            'team_members' => [
                'columns'  => ['id', 'team_id', 'user_id', 'role_in_team', 'joined_at'],
                'sql'      => 'SELECT id, team_id, user_id, role_in_team, joined_at FROM team_members WHERE team_id IN (SELECT team_id FROM team_members WHERE user_id = ?)',
                'bindings' => [$userId],
                'notes'    => 'Memberships in the student own teams.',
            ],
            'project_submissions' => [
                'columns'  => ['id', 'submission_code', 'event_id', 'round_id', 'team_id', 'user_id', 'project_title', 'project_description', 'problem_statement', 'proposed_solution', 'github_repo_url', 'demo_video_url', 'current_version', 'status', 'president_verification_status', 'president_remarks', 'is_locked', 'submitted_at', 'updated_at'],
                'sql'      => 'SELECT id, submission_code, event_id, round_id, team_id, user_id, project_title, project_description, problem_statement, proposed_solution, github_repo_url, demo_video_url, current_version, status, president_verification_status, president_remarks, is_locked, submitted_at, updated_at FROM project_submissions WHERE user_id = ? OR team_id IN (SELECT team_id FROM team_members WHERE user_id = ?)',
                'bindings' => [$userId, $userId],
                'notes'    => 'ONLY the student own or team submissions (including verification status).',
            ],
            'evaluation_scores' => [
                'columns'  => ['id', 'event_id', 'round_id', 'submission_id', 'criterion_id', 'marks_awarded', 'max_marks', 'remarks'],
                'sql'      => "SELECT es.id, es.event_id, es.round_id, es.submission_id, es.criterion_id, es.marks_awarded, es.max_marks, es.remarks FROM evaluation_scores es INNER JOIN events e ON e.id = es.event_id WHERE e.deleted_at IS NULL AND (e.marks_revealed = 1 OR e.status = 'results_published') AND es.submission_id IN (SELECT ps.id FROM project_submissions ps WHERE ps.user_id = ? OR ps.team_id IN (SELECT tm.team_id FROM team_members tm WHERE tm.user_id = ?))",
                'bindings' => [$userId, $userId],
                'notes'    => 'Student own criterion marks, visible ONLY after marks are revealed/published.',
            ],
            'evaluation_feedback' => [
                'columns'  => ['id', 'submission_id', 'round_id', 'overall_feedback', 'suggestions', 'strengths', 'improvements', 'total_score', 'submitted_at'],
                'sql'      => "SELECT ef.id, ef.submission_id, ef.round_id, ef.overall_feedback, ef.suggestions, ef.strengths, ef.improvements, ef.total_score, ef.submitted_at FROM evaluation_feedback ef INNER JOIN event_rounds er ON er.id = ef.round_id INNER JOIN events e ON e.id = er.event_id WHERE e.deleted_at IS NULL AND (e.marks_revealed = 1 OR e.status = 'results_published') AND ef.submission_id IN (SELECT ps.id FROM project_submissions ps WHERE ps.user_id = ? OR ps.team_id IN (SELECT tm.team_id FROM team_members tm WHERE tm.user_id = ?))",
                'bindings' => [$userId, $userId],
                'notes'    => 'Judge feedback and total_score on student own submission ONLY after marks are revealed/published.',
            ],
            'result_calculations' => [
                'columns'  => ['id', 'event_id', 'round_id', 'submission_id', 'team_id', 'user_id', 'raw_total', 'weighted_score', 'max_possible_score', 'percentage', 'rank_position', 'award_title', 'is_qualified'],
                'sql'      => "SELECT rc.id, rc.event_id, rc.round_id, rc.submission_id, rc.team_id, rc.user_id, rc.raw_total, rc.weighted_score, rc.max_possible_score, rc.percentage, rc.rank_position, rc.award_title, rc.is_qualified FROM result_calculations rc INNER JOIN events e ON e.id = rc.event_id WHERE e.deleted_at IS NULL AND (e.marks_revealed = 1 OR e.status = 'results_published') AND (rc.user_id = ? OR rc.team_id IN (SELECT tm.team_id FROM team_members tm WHERE tm.user_id = ?))",
                'bindings' => [$userId, $userId],
                'notes'    => 'Student own calculated rank/score after marks are revealed/published.',
            ],
            'published_results' => [
                'columns'  => ['id', 'event_id', 'submission_id', 'team_id', 'user_id', 'final_score', 'percentage', 'final_rank', 'award_category', 'published_at'],
                'sql'      => "SELECT pr.id, pr.event_id, pr.submission_id, pr.team_id, pr.user_id, pr.final_score, pr.percentage, pr.final_rank, pr.award_category, pr.published_at FROM published_results pr INNER JOIN events e ON e.id = pr.event_id WHERE e.deleted_at IS NULL AND (e.marks_revealed = 1 OR e.status = 'results_published') AND (pr.user_id = ? OR pr.team_id IN (SELECT tm.team_id FROM team_members tm WHERE tm.user_id = ?))",
                'bindings' => [$userId, $userId],
                'notes'    => 'Student own final published result and award category.',
            ],
            'certificates' => [
                'columns'  => ['id', 'certificate_uid', 'event_id', 'user_id', 'team_id', 'category', 'holder_name', 'team_name', 'college_name', 'event_name', 'achievement_title', 'status', 'issued_at'],
                'sql'      => 'SELECT id, certificate_uid, event_id, user_id, team_id, category, holder_name, team_name, college_name, event_name, achievement_title, status, issued_at FROM certificates WHERE user_id = ?',
                'bindings' => [$userId],
                'notes'    => 'ONLY the logged-in student certificates. Download URL is /student/certificates or /certificates/download/{id}.',
            ],
            'event_passes' => [
                'columns'  => ['id', 'pass_uid', 'event_id', 'registration_id', 'user_id', 'team_id', 'holder_name', 'college_name', 'team_name', 'venue', 'event_date_label', 'status', 'generated_at'],
                'sql'      => 'SELECT id, pass_uid, event_id, registration_id, user_id, team_id, holder_name, college_name, team_name, venue, event_date_label, status, generated_at FROM event_passes WHERE user_id = ?',
                'bindings' => [$userId],
                'notes'    => 'ONLY the logged-in student QR event passes. View/download at /student/passes or /passes/download/{id}.',
            ],
            'laboratories' => [
                'columns'  => ['id', 'college_id', 'name', 'room_code', 'building', 'floor', 'total_capacity'],
                'sql'      => 'SELECT id, college_id, name, room_code, building, floor, total_capacity FROM laboratories WHERE is_active = 1',
                'bindings' => [],
                'notes'    => 'Laboratory rooms.',
            ],
            'laboratory_seats' => [
                'columns'  => ['id', 'laboratory_id', 'seat_label', 'row_num', 'col_num', 'system_code', 'seat_type'],
                'sql'      => 'SELECT id, laboratory_id, seat_label, row_num, col_num, system_code, seat_type FROM laboratory_seats',
                'bindings' => [],
                'notes'    => 'Lab seat labels and system codes.',
            ],
            'laboratory_allocations' => [
                'columns'  => ['id', 'event_id', 'laboratory_id', 'seat_id', 'assignee_type', 'user_id', 'team_id', 'status', 'allocated_at'],
                'sql'      => 'SELECT id, event_id, laboratory_id, seat_id, assignee_type, user_id, team_id, status, allocated_at FROM laboratory_allocations WHERE user_id = ? OR team_id IN (SELECT team_id FROM team_members WHERE user_id = ?) OR team_id IN (SELECT id FROM teams WHERE leader_user_id = ?)',
                'bindings' => [$userId, $userId, $userId],
                'notes'    => 'ONLY the logged-in student or their team lab/seat allocation (join laboratories and laboratory_seats for room, floor, seat_label, system_code).',
            ],
            'notifications' => [
                'columns'  => ['id', 'user_id', 'event_id', 'type', 'title', 'message', 'action_url', 'is_read', 'created_at'],
                'sql'      => 'SELECT id, user_id, event_id, type, title, message, action_url, is_read, created_at FROM notifications WHERE user_id = ?',
                'bindings' => [$userId],
                'notes'    => 'Student own notifications.',
            ],
        ];
    }

    private function judgePolicies(int $userId): array
    {
        return [
            'events' => [
                'columns'  => ['id', 'category_id', 'title', 'description', 'event_type', 'venue', 'start_date', 'end_date', 'total_rounds', 'status'],
                'sql'      => 'SELECT id, category_id, title, description, event_type, venue, start_date, end_date, total_rounds, status FROM events WHERE deleted_at IS NULL AND id IN (SELECT DISTINCT event_id FROM judge_assignments WHERE judge_user_id = ?)',
                'bindings' => [$userId],
                'notes'    => 'ONLY events where this judge has assigned evaluations.',
            ],
            'event_rounds' => [
                'columns'  => ['id', 'event_id', 'round_number', 'round_name', 'description', 'start_date', 'end_date', 'submission_deadline', 'max_marks', 'weightage', 'is_final_round', 'rubric_id', 'status'],
                'sql'      => 'SELECT id, event_id, round_number, round_name, description, start_date, end_date, submission_deadline, max_marks, weightage, is_final_round, rubric_id, status FROM event_rounds WHERE event_id IN (SELECT DISTINCT event_id FROM judge_assignments WHERE judge_user_id = ?)',
                'bindings' => [$userId],
                'notes'    => 'Rounds and evaluation deadlines (end_date) for assigned events.',
            ],
            'evaluation_rubrics' => [
                'columns'  => ['id', 'event_id', 'title', 'description', 'total_max_marks'],
                'sql'      => 'SELECT id, event_id, title, description, total_max_marks FROM evaluation_rubrics WHERE event_id IS NULL OR event_id IN (SELECT DISTINCT event_id FROM judge_assignments WHERE judge_user_id = ?)',
                'bindings' => [$userId],
                'notes'    => 'Scoring rubrics for assigned events.',
            ],
            'rubric_criteria' => [
                'columns'  => ['id', 'rubric_id', 'criterion_name', 'description', 'scoring_guideline', 'max_marks', 'weightage', 'sort_order'],
                'sql'      => 'SELECT id, rubric_id, criterion_name, description, scoring_guideline, max_marks, weightage, sort_order FROM rubric_criteria',
                'bindings' => [],
                'notes'    => 'Rubric criteria, scoring guidelines, and max_marks.',
            ],
            'judge_assignments' => [
                'columns'  => ['id', 'event_id', 'round_id', 'judge_user_id', 'submission_id', 'assignment_status', 'assigned_at', 'completed_at'],
                'sql'      => 'SELECT id, event_id, round_id, judge_user_id, submission_id, assignment_status, assigned_at, completed_at FROM judge_assignments WHERE judge_user_id = ?',
                'bindings' => [$userId],
                'notes'    => 'ONLY this judge own assignments. Pending statuses: assigned, in_progress, reopened. Completed: submitted.',
            ],
            'project_submissions' => [
                'columns'  => ['id', 'submission_code', 'anonymous_eval_code', 'event_id', 'round_id', 'project_title', 'project_description', 'problem_statement', 'proposed_solution', 'github_repo_url', 'current_version', 'status', 'submitted_at'],
                'sql'      => 'SELECT id, submission_code, anonymous_eval_code, event_id, round_id, project_title, project_description, problem_statement, proposed_solution, github_repo_url, current_version, status, submitted_at FROM project_submissions WHERE id IN (SELECT submission_id FROM judge_assignments WHERE judge_user_id = ?)',
                'bindings' => [$userId],
                'notes'    => 'BLIND EVALUATION: ONLY anonymous_eval_code and project details for assigned projects. Participant/team/college identities are NEVER exposed.',
            ],
            'evaluation_scores' => [
                'columns'  => ['id', 'assignment_id', 'event_id', 'round_id', 'submission_id', 'judge_user_id', 'criterion_id', 'marks_awarded', 'max_marks', 'remarks', 'created_at', 'updated_at'],
                'sql'      => 'SELECT id, assignment_id, event_id, round_id, submission_id, judge_user_id, criterion_id, marks_awarded, max_marks, remarks, created_at, updated_at FROM evaluation_scores WHERE judge_user_id = ?',
                'bindings' => [$userId],
                'notes'    => 'ONLY scores submitted by this judge.',
            ],
            'evaluation_feedback' => [
                'columns'  => ['id', 'assignment_id', 'submission_id', 'round_id', 'judge_user_id', 'overall_feedback', 'suggestions', 'strengths', 'improvements', 'total_score', 'submitted_at'],
                'sql'      => 'SELECT id, assignment_id, submission_id, round_id, judge_user_id, overall_feedback, suggestions, strengths, improvements, total_score, submitted_at FROM evaluation_feedback WHERE judge_user_id = ?',
                'bindings' => [$userId],
                'notes'    => 'ONLY feedback/totals submitted by this judge.',
            ],
            'evaluation_locks' => [
                'columns'  => ['id', 'assignment_id', 'is_locked', 'locked_at', 'reopen_reason', 'reopened_at'],
                'sql'      => 'SELECT id, assignment_id, is_locked, locked_at, reopen_reason, reopened_at FROM evaluation_locks WHERE assignment_id IN (SELECT id FROM judge_assignments WHERE judge_user_id = ?)',
                'bindings' => [$userId],
                'notes'    => 'Lock status of this judge evaluations.',
            ],
        ];
    }

    private function teacherOrPresidentPolicies(int $userId, ?int $collegeId, string $role): array
    {
        if ($collegeId) {
            if ($role === 'teacher') {
                $evSub = 'SELECT id FROM events WHERE deleted_at IS NULL AND (college_id = ? OR created_by = ? OR id IN (SELECT ep.event_id FROM event_permissions ep WHERE ep.user_id = ? AND ep.is_active = 1))';
                $evBinds = [$collegeId, $userId, $userId];
            } else {
                $evSub = 'SELECT id FROM events WHERE deleted_at IS NULL AND college_id = ?';
                $evBinds = [$collegeId];
            }
        } else {
            $evSub = 'SELECT id FROM events WHERE deleted_at IS NULL';
            $evBinds = [];
        }

        $policies = [
            'colleges' => [
                'columns'  => ['id', 'name', 'code', 'city', 'state', 'contact_email', 'is_active'],
                'sql'      => 'SELECT id, name, code, city, state, contact_email, is_active FROM colleges WHERE is_active = 1',
                'bindings' => [],
                'notes'    => 'Colleges participating in events.',
            ],
            'roles' => [
                'columns'  => ['id', 'name', 'display_name'],
                'sql'      => 'SELECT id, name, display_name FROM roles',
                'bindings' => [],
                'notes'    => 'User roles (student, teacher, judge, college_president, super_admin, verifier).',
            ],
            'users' => [
                'columns'  => ['id', 'college_id', 'role_id', 'name', 'email', 'username', 'department', 'academic_year', 'is_active', 'created_at'],
                'sql'      => 'SELECT id, college_id, role_id, name, email, username, department, academic_year, is_active, created_at FROM users WHERE deleted_at IS NULL AND (id = ? OR id IN (SELECT r.user_id FROM registrations r WHERE r.event_id IN (' . $evSub . ')) OR id IN (SELECT ja.judge_user_id FROM judge_assignments ja WHERE ja.event_id IN (' . $evSub . '))' . ($collegeId ? ' OR college_id = ?' : '') . ')',
                'bindings' => array_merge([$userId], $evBinds, $evBinds, $collegeId ? [$collegeId] : []),
                'notes'    => 'Users belonging to authorized college/events (no passwords or secrets).',
            ],
            'event_categories' => [
                'columns'  => ['id', 'name', 'slug', 'description', 'is_active'],
                'sql'      => 'SELECT id, name, slug, description, is_active FROM event_categories',
                'bindings' => [],
                'notes'    => 'Event categories.',
            ],
            'events' => [
                'columns'  => ['id', 'college_id', 'category_id', 'created_by', 'title', 'slug', 'description', 'event_type', 'organizing_department', 'venue', 'start_date', 'end_date', 'registration_start', 'registration_deadline', 'max_participants', 'is_team_event', 'min_team_size', 'max_team_size', 'registration_fee', 'total_rounds', 'status', 'approval_status', 'requested_status', 'approved_by', 'approved_at', 'approval_remarks', 'results_published_at', 'marks_revealed', 'created_at'],
                'sql'      => 'SELECT id, college_id, category_id, created_by, title, slug, description, event_type, organizing_department, venue, start_date, end_date, registration_start, registration_deadline, max_participants, is_team_event, min_team_size, max_team_size, registration_fee, total_rounds, status, approval_status, requested_status, approved_by, approved_at, approval_remarks, results_published_at, marks_revealed, created_at FROM events WHERE id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Authorized events including Super Admin approval status.',
            ],
            'event_rounds' => [
                'columns'  => ['id', 'event_id', 'round_number', 'round_name', 'description', 'start_date', 'end_date', 'submission_deadline', 'max_marks', 'weightage', 'judges_required', 'qualification_type', 'qualification_value', 'is_final_round', 'rubric_id', 'status'],
                'sql'      => 'SELECT id, event_id, round_number, round_name, description, start_date, end_date, submission_deadline, max_marks, weightage, judges_required, qualification_type, qualification_value, is_final_round, rubric_id, status FROM event_rounds WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Rounds in authorized events.',
            ],
            'event_rules' => [
                'columns'  => ['id', 'event_id', 'rule_title', 'rule_description', 'sort_order'],
                'sql'      => 'SELECT id, event_id, rule_title, rule_description, sort_order FROM event_rules WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Rules for authorized events.',
            ],
            'evaluation_rubrics' => [
                'columns'  => ['id', 'event_id', 'title', 'description', 'is_template', 'total_max_marks', 'created_by'],
                'sql'      => 'SELECT id, event_id, title, description, is_template, total_max_marks, created_by FROM evaluation_rubrics WHERE event_id IS NULL OR event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Evaluation rubrics.',
            ],
            'rubric_criteria' => [
                'columns'  => ['id', 'rubric_id', 'criterion_name', 'description', 'scoring_guideline', 'max_marks', 'weightage', 'sort_order'],
                'sql'      => 'SELECT id, rubric_id, criterion_name, description, scoring_guideline, max_marks, weightage, sort_order FROM rubric_criteria',
                'bindings' => [],
                'notes'    => 'Rubric criteria.',
            ],
            'teams' => [
                'columns'  => ['id', 'event_id', 'team_code', 'team_name', 'leader_user_id', 'topic_id', 'status', 'created_at'],
                'sql'      => 'SELECT id, event_id, team_code, team_name, leader_user_id, topic_id, status, created_at FROM teams WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Teams in authorized events.',
            ],
            'team_members' => [
                'columns'  => ['id', 'team_id', 'user_id', 'role_in_team', 'joined_at'],
                'sql'      => 'SELECT tm.id, tm.team_id, tm.user_id, tm.role_in_team, tm.joined_at FROM team_members tm INNER JOIN teams t ON t.id = tm.team_id WHERE t.event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Team members in authorized events.',
            ],
            'registrations' => [
                'columns'  => ['id', 'registration_code', 'event_id', 'user_id', 'team_id', 'college_id', 'registration_type', 'kyc_status', 'approval_status', 'rejection_reason', 'approved_by', 'approved_at', 'created_at'],
                'sql'      => 'SELECT id, registration_code, event_id, user_id, team_id, college_id, registration_type, kyc_status, approval_status, rejection_reason, approved_by, approved_at, created_at FROM registrations WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Event registrations (kyc_status, approval_status, college_id, user_id, team_id).',
            ],
            'project_submissions' => [
                'columns'  => ['id', 'submission_code', 'anonymous_eval_code', 'event_id', 'round_id', 'team_id', 'user_id', 'project_title', 'project_description', 'github_repo_url', 'demo_video_url', 'latest_commit_hash', 'current_version', 'status', 'president_verification_status', 'verified_by', 'verified_at', 'forwarded_to_judge_by', 'forwarded_to_judge_at', 'president_remarks', 'is_locked', 'submitted_at'],
                'sql'      => 'SELECT id, submission_code, anonymous_eval_code, event_id, round_id, team_id, user_id, project_title, project_description, github_repo_url, demo_video_url, latest_commit_hash, current_version, status, president_verification_status, verified_by, verified_at, forwarded_to_judge_by, forwarded_to_judge_at, president_remarks, is_locked, submitted_at FROM project_submissions WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Submissions in authorized events including President verification & judge forwarding status.',
            ],
            'duplicate_detection_logs' => [
                'columns'  => ['id', 'event_id', 'submission_id', 'matched_submission_id', 'match_type', 'similarity_score', 'details', 'review_status', 'reviewed_by', 'reviewed_at', 'detected_at'],
                'sql'      => 'SELECT id, event_id, submission_id, matched_submission_id, match_type, similarity_score, details, review_status, reviewed_by, reviewed_at, detected_at FROM duplicate_detection_logs WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Duplicate submission flags/logs.',
            ],
            'submission_flags' => [
                'columns'  => ['id', 'submission_id', 'flag_type', 'severity', 'description', 'status', 'flagged_by', 'resolved_by', 'created_at', 'resolved_at'],
                'sql'      => 'SELECT sf.id, sf.submission_id, sf.flag_type, sf.severity, sf.description, sf.status, sf.flagged_by, sf.resolved_by, sf.created_at, sf.resolved_at FROM submission_flags sf INNER JOIN project_submissions ps ON ps.id = sf.submission_id WHERE ps.event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Submission integrity flags (duplicate, post_deadline_commit, late_attempt, rule_violation).',
            ],
            'judge_profiles' => [
                'columns'  => ['id', 'user_id', 'event_id', 'organization', 'designation', 'expertise_area'],
                'sql'      => 'SELECT id, user_id, event_id, organization, designation, expertise_area FROM judge_profiles WHERE event_id IS NULL OR event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Judge profiles.',
            ],
            'judge_assignments' => [
                'columns'  => ['id', 'event_id', 'round_id', 'judge_user_id', 'submission_id', 'assignment_status', 'assigned_at', 'completed_at'],
                'sql'      => 'SELECT id, event_id, round_id, judge_user_id, submission_id, assignment_status, assigned_at, completed_at FROM judge_assignments WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Judge assignments (submitted = completed; assigned/in_progress/reopened = pending).',
            ],
            'evaluation_scores' => [
                'columns'  => ['id', 'assignment_id', 'event_id', 'round_id', 'submission_id', 'judge_user_id', 'criterion_id', 'marks_awarded', 'max_marks', 'remarks'],
                'sql'      => 'SELECT id, assignment_id, event_id, round_id, submission_id, judge_user_id, criterion_id, marks_awarded, max_marks, remarks FROM evaluation_scores WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Criterion-level evaluation marks.',
            ],
            'evaluation_feedback' => [
                'columns'  => ['id', 'assignment_id', 'submission_id', 'round_id', 'judge_user_id', 'overall_feedback', 'suggestions', 'strengths', 'improvements', 'total_score', 'submitted_at'],
                'sql'      => 'SELECT ef.id, ef.assignment_id, ef.submission_id, ef.round_id, ef.judge_user_id, ef.overall_feedback, ef.suggestions, ef.strengths, ef.improvements, ef.total_score, ef.submitted_at FROM evaluation_feedback ef INNER JOIN event_rounds er ON er.id = ef.round_id WHERE er.event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Judge overall score and feedback per submission/round.',
            ],
            'result_calculations' => [
                'columns'  => ['id', 'event_id', 'round_id', 'submission_id', 'team_id', 'user_id', 'judges_count', 'raw_total', 'weighted_score', 'max_possible_score', 'percentage', 'rank_position', 'award_title', 'is_qualified', 'calculated_at'],
                'sql'      => 'SELECT id, event_id, round_id, submission_id, team_id, user_id, judges_count, raw_total, weighted_score, max_possible_score, percentage, rank_position, award_title, is_qualified, calculated_at FROM result_calculations WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Calculated ranks, percentages, and qualification flags (round_id IS NULL = overall event ranking).',
            ],
            'result_approvals' => [
                'columns'  => ['id', 'event_id', 'round_id', 'approval_status', 'approved_by', 'approved_at', 'published_by', 'published_at', 'remarks'],
                'sql'      => 'SELECT id, event_id, round_id, approval_status, approved_by, approved_at, published_by, published_at, remarks FROM result_approvals WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Result approval/publish workflow status.',
            ],
            'published_results' => [
                'columns'  => ['id', 'event_id', 'submission_id', 'team_id', 'user_id', 'final_score', 'percentage', 'final_rank', 'award_category', 'published_at'],
                'sql'      => 'SELECT id, event_id, submission_id, team_id, user_id, final_score, percentage, final_rank, award_category, published_at FROM published_results WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Published winners and final ranks.',
            ],
            'expense_categories' => [
                'columns'  => ['id', 'name', 'slug', 'description', 'is_active'],
                'sql'      => 'SELECT id, name, slug, description, is_active FROM expense_categories',
                'bindings' => [],
                'notes'    => 'Expense categories.',
            ],
            'event_expenses' => [
                'columns'  => ['id', 'event_id', 'category_id', 'title', 'description', 'amount', 'expense_date', 'vendor_name', 'payment_mode', 'created_by', 'created_at'],
                'sql'      => 'SELECT id, event_id, category_id, title, description, amount, expense_date, vendor_name, payment_mode, created_by, created_at FROM event_expenses WHERE deleted_at IS NULL AND event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Non-deleted expenses for authorized events.',
            ],
            'certificates' => [
                'columns'  => ['id', 'certificate_uid', 'event_id', 'user_id', 'team_id', 'category', 'holder_name', 'team_name', 'college_name', 'event_name', 'achievement_title', 'status', 'issued_at'],
                'sql'      => 'SELECT id, certificate_uid, event_id, user_id, team_id, category, holder_name, team_name, college_name, event_name, achievement_title, status, issued_at FROM certificates WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Issued certificates.',
            ],
            'event_passes' => [
                'columns'  => ['id', 'pass_uid', 'event_id', 'registration_id', 'user_id', 'team_id', 'holder_name', 'college_name', 'team_name', 'venue', 'event_date_label', 'status', 'generated_at'],
                'sql'      => 'SELECT id, pass_uid, event_id, registration_id, user_id, team_id, holder_name, college_name, team_name, venue, event_date_label, status, generated_at FROM event_passes WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Event passes (status: active, checked_in, cancelled).',
            ],
            'event_checkins' => [
                'columns'  => ['id', 'pass_id', 'event_id', 'user_id', 'verified_by', 'verification_method', 'checkin_status', 'checked_in_at', 'notes'],
                'sql'      => 'SELECT id, pass_id, event_id, user_id, verified_by, verification_method, checkin_status, checked_in_at, notes FROM event_checkins WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Gate check-in attendance records.',
            ],
            'laboratories' => [
                'columns'  => ['id', 'college_id', 'name', 'room_code', 'building', 'floor', 'total_capacity', 'available_systems', 'is_active'],
                'sql'      => 'SELECT id, college_id, name, room_code, building, floor, total_capacity, available_systems, is_active FROM laboratories WHERE is_active = 1',
                'bindings' => [],
                'notes'    => 'Laboratories.',
            ],
            'laboratory_seats' => [
                'columns'  => ['id', 'laboratory_id', 'seat_label', 'row_num', 'col_num', 'system_code', 'seat_type', 'is_available'],
                'sql'      => 'SELECT id, laboratory_id, seat_label, row_num, col_num, system_code, seat_type, is_available FROM laboratory_seats',
                'bindings' => [],
                'notes'    => 'Workstation seats inside laboratories.',
            ],
            'laboratory_allocations' => [
                'columns'  => ['id', 'event_id', 'laboratory_id', 'seat_id', 'assignee_type', 'user_id', 'team_id', 'allocation_mode', 'status', 'allocated_at'],
                'sql'      => 'SELECT id, event_id, laboratory_id, seat_id, assignee_type, user_id, team_id, allocation_mode, status, allocated_at FROM laboratory_allocations WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Lab seat allocations for authorized events.',
            ],
        ];

        return $policies;
    }

    private function verifierPolicies(int $userId, ?int $collegeId): array
    {
        $evSub   = $collegeId ? 'SELECT id FROM events WHERE deleted_at IS NULL AND college_id = ?' : 'SELECT id FROM events WHERE deleted_at IS NULL';
        $evBinds = $collegeId ? [$collegeId] : [];

        return [
            'events' => [
                'columns'  => ['id', 'college_id', 'title', 'venue', 'start_date', 'end_date', 'status'],
                'sql'      => 'SELECT id, college_id, title, venue, start_date, end_date, status FROM events WHERE id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Events.',
            ],
            'event_passes' => [
                'columns'  => ['id', 'pass_uid', 'event_id', 'user_id', 'team_id', 'holder_name', 'college_name', 'team_name', 'venue', 'status', 'generated_at'],
                'sql'      => 'SELECT id, pass_uid, event_id, user_id, team_id, holder_name, college_name, team_name, venue, status, generated_at FROM event_passes WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Event passes.',
            ],
            'event_checkins' => [
                'columns'  => ['id', 'pass_id', 'event_id', 'user_id', 'verification_method', 'checkin_status', 'checked_in_at'],
                'sql'      => 'SELECT id, pass_id, event_id, user_id, verification_method, checkin_status, checked_in_at FROM event_checkins WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Gate check-ins.',
            ],
            'laboratories' => [
                'columns'  => ['id', 'name', 'room_code', 'building', 'floor', 'total_capacity'],
                'sql'      => 'SELECT id, name, room_code, building, floor, total_capacity FROM laboratories WHERE is_active = 1',
                'bindings' => [],
                'notes'    => 'Laboratories.',
            ],
            'laboratory_allocations' => [
                'columns'  => ['id', 'event_id', 'laboratory_id', 'seat_id', 'assignee_type', 'status'],
                'sql'      => 'SELECT id, event_id, laboratory_id, seat_id, assignee_type, status FROM laboratory_allocations WHERE event_id IN (' . $evSub . ')',
                'bindings' => $evBinds,
                'notes'    => 'Laboratory allocations.',
            ],
        ];
    }

    private function superAdminPolicies(): array
    {
        $policies = $this->teacherOrPresidentPolicies(0, null, 'super_admin');

        // Replace users & add governance tables (still strictly blocking password/OTP/token secrets!)
        $policies['users'] = [
            'columns'  => ['id', 'college_id', 'role_id', 'name', 'email', 'username', 'phone', 'department', 'academic_year', 'is_active', 'email_verified_at', 'last_login_at', 'created_at'],
            'sql'      => 'SELECT id, college_id, role_id, name, email, username, phone, department, academic_year, is_active, email_verified_at, last_login_at, created_at FROM users WHERE deleted_at IS NULL',
            'bindings' => [],
            'notes'    => 'All active/non-deleted users (passwords/OTPs/reset tokens excluded).',
        ];
        $policies['audit_logs'] = [
            'columns'  => ['id', 'user_id', 'role_name', 'action', 'module', 'entity_type', 'entity_id', 'description', 'created_at'],
            'sql'      => 'SELECT id, user_id, role_name, action, module, entity_type, entity_id, description, created_at FROM audit_logs',
            'bindings' => [],
            'notes'    => 'Platform activity and security audit logs.',
        ];
        $policies['login_logs'] = [
            'columns'  => ['id', 'user_id', 'status', 'failure_reason', 'created_at'],
            'sql'      => 'SELECT id, user_id, status, failure_reason, created_at FROM login_logs',
            'bindings' => [],
            'notes'    => 'Login attempt summaries (success, failed, locked).',
        ];
        $policies['result_change_logs'] = [
            'columns'  => ['id', 'event_id', 'round_id', 'submission_id', 'changed_by', 'change_type', 'previous_marks', 'updated_marks', 'reason', 'created_at'],
            'sql'      => 'SELECT id, event_id, round_id, submission_id, changed_by, change_type, previous_marks, updated_marks, reason, created_at FROM result_change_logs',
            'bindings' => [],
            'notes'    => 'Immutable log of result modifications and reopenings.',
        ];
        $policies['participant_profiles'] = [
            'columns'  => ['id', 'user_id', 'college_id', 'roll_number', 'department', 'academic_year', 'skills'],
            'sql'      => 'SELECT id, user_id, college_id, roll_number, department, academic_year, skills FROM participant_profiles',
            'bindings' => [],
            'notes'    => 'Participant academic profiles.',
        ];
        $policies['project_topics'] = [
            'columns'  => ['id', 'event_id', 'title', 'domain', 'difficulty', 'description', 'suggested_tech_stack', 'created_by', 'created_at'],
            'sql'      => 'SELECT id, event_id, title, domain, difficulty, description, suggested_tech_stack, created_by, created_at FROM project_topics',
            'bindings' => [],
            'notes'    => 'Project problem statements and topics across events.',
        ];
        $policies['event_settings'] = [
            'columns'  => ['id', 'event_id', 'auto_approve_registration', 'require_kyc', 'auto_generate_pass', 'anonymous_evaluation', 'score_aggregation_method', 'tie_breaker_rule', 'allow_late_submission', 'generate_group_credentials'],
            'sql'      => 'SELECT id, event_id, auto_approve_registration, require_kyc, auto_generate_pass, anonymous_evaluation, score_aggregation_method, tie_breaker_rule, allow_late_submission, generate_group_credentials FROM event_settings',
            'bindings' => [],
            'notes'    => 'Per-event workflow configuration flags.',
        ];
        $policies['kyc_documents'] = [
            'columns'  => ['id', 'registration_id', 'user_id', 'document_type', 'verification_status', 'verified_by', 'verified_at', 'remarks', 'created_at'],
            'sql'      => 'SELECT id, registration_id, user_id, document_type, verification_status, verified_by, verified_at, remarks, created_at FROM kyc_documents',
            'bindings' => [],
            'notes'    => 'KYC verification records across registrations.',
        ];
        $policies['submission_files'] = [
            'columns'  => ['id', 'submission_id', 'version_number', 'file_type', 'original_filename', 'mime_type', 'file_size', 'uploaded_by', 'created_at'],
            'sql'      => 'SELECT id, submission_id, version_number, file_type, original_filename, mime_type, file_size, uploaded_by, created_at FROM submission_files',
            'bindings' => [],
            'notes'    => 'Uploaded submission documents and website demo videos (metadata only).',
        ];
        $policies['notifications'] = [
            'columns'  => ['id', 'user_id', 'event_id', 'type', 'title', 'message', 'is_read', 'created_at'],
            'sql'      => 'SELECT id, user_id, event_id, type, title, message, is_read, created_at FROM notifications',
            'bindings' => [],
            'notes'    => 'Platform notification records.',
        ];
        $policies['permissions'] = [
            'columns'  => ['id', 'name', 'module', 'description'],
            'sql'      => 'SELECT id, name, module, description FROM permissions',
            'bindings' => [],
            'notes'    => 'RBAC permission definitions.',
        ];
        $policies['role_permissions'] = [
            'columns'  => ['id', 'role_id', 'permission_id'],
            'sql'      => 'SELECT id, role_id, permission_id FROM role_permissions',
            'bindings' => [],
            'notes'    => 'Role-to-permission assignments.',
        ];
        $policies['roles'] = [
            'columns'  => ['id', 'name', 'display_name', 'description'],
            'sql'      => 'SELECT id, name, display_name, description FROM roles',
            'bindings' => [],
            'notes'    => 'Platform user roles.',
        ];
        $policies['user_roles'] = [
            'columns'  => ['id', 'user_id', 'role_id', 'created_at'],
            'sql'      => 'SELECT id, user_id, role_id, created_at FROM user_roles',
            'bindings' => [],
            'notes'    => 'User-to-role assignments.',
        ];
        $policies['system_settings'] = [
            'columns'  => ['id', 'setting_key', 'setting_value', 'setting_type', 'description', 'updated_at'],
            'sql'      => "SELECT id, setting_key, setting_value, setting_type, description, updated_at FROM system_settings WHERE setting_key NOT IN ('smtp_pass','gemini_api_key','openai_api_key')",
            'bindings' => [],
            'notes'    => 'Non-secret platform settings (API keys and passwords redacted).',
        ];

        return $policies;
    }
}

<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Generates structured, role-scoped HTML & printable/PDF reports backed
 * exclusively by real MySQL aggregations (never AI-invented figures).
 */
class ReportGenerationService
{
    private BaseConnection $db;
    private ChatPermissionService $permissions;

    public function __construct(?BaseConnection $db = null, ?ChatPermissionService $permissions = null)
    {
        $this->db          = $db ?? Database::connect();
        $this->permissions = $permissions ?? new ChatPermissionService();
    }

    /**
     * Build a structured report based on report type and optional filters.
     *
     * @param array{type?: string, event_id?: ?int, event_name_hint?: ?string, college_id?: ?int, min_competitions?: ?int} $request
     * @return array{ok: bool, title?: string, html?: string, summary?: array<string, mixed>, error?: string, unauthorized?: bool}
     */
    public function generateReport(array $request, array $actor): array
    {
        $type = strtolower(trim((string) ($request['type'] ?? 'event_full')));
        if ($type === '') {
            $type = 'event_full';
        }

        if (! $this->permissions->canGenerateReportType($actor, $type)) {
            return [
                'ok'           => false,
                'unauthorized' => true,
                'error'        => 'Your current role (' . ($actor['role_display'] ?? $actor['role']) . ') is not authorized to generate administrative or cross-event reports.',
            ];
        }

        try {
            return match ($type) {
                'event_full'            => $this->generateFullEventReport($request, $actor),
                'participation'         => $this->generateParticipationReport($request, $actor),
                'expenses'              => $this->generateExpenseReport($request, $actor),
                'college_participation' => $this->generateCollegeParticipationReport($request, $actor),
                'multi_competition'     => $this->generateMultiCompetitionReport($request, $actor),
                default                 => $this->generateFullEventReport($request, $actor),
            };
        } catch (\Throwable $e) {
            log_message('error', 'Chatbot ReportGenerationService error: ' . $e->getMessage());
            return [
                'ok'    => false,
                'error' => 'Report generation failed: ' . $e->getMessage(),
            ];
        }
    }

    private function resolveTargetEvent(array $request, array $actor): ?array
    {
        $filter   = $this->permissions->getAuthorizedEventsFilter($actor, 'e');
        $eventId  = ! empty($request['event_id']) ? (int) $request['event_id'] : 0;
        $nameHint = trim((string) ($request['event_name_hint'] ?? ''));

        if ($eventId > 0) {
            $sql = 'SELECT e.*, c.name AS college_name, ec.name AS category_name FROM events e '
                . 'LEFT JOIN colleges c ON c.id = e.college_id '
                . 'LEFT JOIN event_categories ec ON ec.id = e.category_id '
                . 'WHERE e.id = ? AND ' . $filter['where'] . ' LIMIT 1';
            $row = $this->db->query($sql, array_merge([$eventId], $filter['bindings']))->getRowArray();
            if ($row) {
                return $row;
            }
        }

        if ($nameHint !== '') {
            $sql = 'SELECT e.*, c.name AS college_name, ec.name AS category_name FROM events e '
                . 'LEFT JOIN colleges c ON c.id = e.college_id '
                . 'LEFT JOIN event_categories ec ON ec.id = e.category_id '
                . 'WHERE e.title LIKE ? AND ' . $filter['where'] . ' ORDER BY e.start_date DESC LIMIT 1';
            $row = $this->db->query($sql, array_merge(['%' . $nameHint . '%'], $filter['bindings']))->getRowArray();
            if ($row) {
                return $row;
            }
        }

        // Default to the most recent active/current authorized event
        $sql = "SELECT e.*, c.name AS college_name, ec.name AS category_name FROM events e "
            . "LEFT JOIN colleges c ON c.id = e.college_id "
            . "LEFT JOIN event_categories ec ON ec.id = e.category_id "
            . "WHERE " . $filter['where'] . " "
            . "ORDER BY CASE WHEN e.status IN ('ongoing','evaluation','registration_open','upcoming') THEN 0 ELSE 1 END, e.start_date DESC LIMIT 1";

        $row = $this->db->query($sql, $filter['bindings'])->getRowArray();

        return $row ?: null;
    }

    private function generateFullEventReport(array $request, array $actor): array
    {
        $event = $this->resolveTargetEvent($request, $actor);
        if (! $event) {
            return [
                'ok'    => false,
                'error' => 'No authorized event records were found in the database to generate an event report.',
            ];
        }

        $eventId = (int) $event['id'];

        $regRow = $this->db->query(
            "SELECT COUNT(*) AS total_reg,
                    SUM(CASE WHEN approval_status = 'approved' THEN 1 ELSE 0 END) AS approved_participants,
                    SUM(CASE WHEN kyc_status = 'pending' THEN 1 ELSE 0 END) AS pending_kyc,
                    COUNT(DISTINCT college_id) AS college_count
             FROM registrations WHERE event_id = ?",
            [$eventId]
        )->getRowArray() ?: [];

        $teamCount = (int) ($this->db->query('SELECT COUNT(*) AS c FROM teams WHERE event_id = ?', [$eventId])->getRowArray()['c'] ?? 0);

        $roundStats = $this->db->query(
            "SELECT er.round_number, er.round_name, er.submission_deadline, er.status,
                    COUNT(ps.id) AS total_submissions,
                    SUM(CASE WHEN ps.status IN ('submitted','locked','qualified') THEN 1 ELSE 0 END) AS active_submissions
             FROM event_rounds er
             LEFT JOIN project_submissions ps ON ps.round_id = er.id
             WHERE er.event_id = ?
             GROUP BY er.id, er.round_number, er.round_name, er.submission_deadline, er.status
             ORDER BY er.round_number ASC",
            [$eventId]
        )->getResultArray();

        $evalRow = $this->db->query(
            "SELECT COUNT(*) AS total_assignments,
                    SUM(CASE WHEN assignment_status = 'submitted' THEN 1 ELSE 0 END) AS completed_assignments,
                    COUNT(DISTINCT judge_user_id) AS judge_count
             FROM judge_assignments WHERE event_id = ?",
            [$eventId]
        )->getRowArray() ?: [];

        $judgeRows = $this->db->query(
            "SELECT u.name AS judge_name, COUNT(ja.id) AS assigned_count,
                    SUM(CASE WHEN ja.assignment_status = 'submitted' THEN 1 ELSE 0 END) AS completed_count
             FROM judge_assignments ja
             INNER JOIN users u ON u.id = ja.judge_user_id
             WHERE ja.event_id = ?
             GROUP BY ja.judge_user_id, u.name
             ORDER BY u.name ASC",
            [$eventId]
        )->getResultArray();

        $winners = [];
        if ((int) ($event['marks_revealed'] ?? 0) === 1 || ($event['status'] ?? '') === 'results_published') {
            $winners = $this->db->query(
                "SELECT pr.final_rank, pr.award_category, pr.final_score, pr.percentage,
                        ps.project_title, t.team_name, u.name AS participant_name
                 FROM published_results pr
                 INNER JOIN project_submissions ps ON ps.id = pr.submission_id
                 LEFT JOIN teams t ON t.id = pr.team_id
                 INNER JOIN users u ON u.id = pr.user_id
                 WHERE pr.event_id = ?
                 ORDER BY pr.final_rank ASC LIMIT 10",
                [$eventId]
            )->getResultArray();
        }

        $expenseRows = $this->db->query(
            "SELECT ec.name AS category_name, COUNT(ee.id) AS entries, COALESCE(SUM(ee.amount), 0) AS total_amount
             FROM event_expenses ee
             INNER JOIN expense_categories ec ON ec.id = ee.category_id
             WHERE ee.event_id = ? AND ee.deleted_at IS NULL
             GROUP BY ee.category_id, ec.name
             ORDER BY total_amount DESC",
            [$eventId]
        )->getResultArray();
        $totalExpense = array_sum(array_map(static fn ($r) => (float) $r['total_amount'], $expenseRows));

        $certRows = $this->db->query(
            "SELECT category, status, COUNT(*) AS total FROM certificates WHERE event_id = ? GROUP BY category, status",
            [$eventId]
        )->getResultArray();

        $passRow = $this->db->query(
            "SELECT COUNT(*) AS total_passes,
                    SUM(CASE WHEN status = 'checked_in' THEN 1 ELSE 0 END) AS checked_in_passes
             FROM event_passes WHERE event_id = ?",
            [$eventId]
        )->getRowArray() ?: [];
        $checkinCount = (int) ($this->db->query('SELECT COUNT(*) AS c FROM event_checkins WHERE event_id = ?', [$eventId])->getRowArray()['c'] ?? 0);

        $labRows = $this->db->query(
            "SELECT l.name AS lab_name, l.room_code, l.total_capacity, COUNT(la.id) AS allocated_count
             FROM laboratory_allocations la
             INNER JOIN laboratories l ON l.id = la.laboratory_id
             WHERE la.event_id = ?
             GROUP BY la.laboratory_id, l.name, l.room_code, l.total_capacity
             ORDER BY l.name ASC",
            [$eventId]
        )->getResultArray();

        $title = 'Complete Event Report — ' . $event['title'];

        $summary = [
            'event'                 => $event['title'],
            'status'                => $event['status'],
            'dates'                 => ($event['start_date'] ?? '') . ' to ' . ($event['end_date'] ?? ''),
            'total_registrations'   => (int) ($regRow['total_reg'] ?? 0),
            'approved_participants' => (int) ($regRow['approved_participants'] ?? 0),
            'total_teams'           => $teamCount,
            'participating_colleges'=> (int) ($regRow['college_count'] ?? 0),
            'total_evaluations'     => (int) ($evalRow['total_assignments'] ?? 0),
            'completed_evaluations' => (int) ($evalRow['completed_assignments'] ?? 0),
            'total_expenses'        => round($totalExpense, 2),
            'checked_in_count'      => $checkinCount,
            'rounds'                => $roundStats,
            'winners_published'     => count($winners),
            'expense_categories'    => $expenseRows,
            'certificates'          => $certRows,
            'laboratories'          => $labRows,
        ];

        $html = $this->renderEventReportHtml(
            $title,
            $event,
            $regRow,
            $teamCount,
            $roundStats,
            $evalRow,
            $judgeRows,
            $winners,
            $totalExpense,
            $expenseRows,
            $certRows,
            $passRow,
            $checkinCount,
            $labRows
        );

        return [
            'ok'      => true,
            'title'   => $title,
            'html'    => $html,
            'summary' => $summary,
        ];
    }

    private function generateParticipationReport(array $request, array $actor): array
    {
        $filter   = $this->permissions->getAuthorizedEventsFilter($actor, 'e');
        $eventId  = ! empty($request['event_id']) ? (int) $request['event_id'] : 0;
        $bindings = $filter['bindings'];
        $where    = $filter['where'];

        if ($actor['role'] === 'student') {
            $rows = $this->db->query(
                "SELECT e.title AS event_title, e.status AS event_status, e.start_date,
                        r.registration_code, r.registration_type, r.kyc_status, r.approval_status, t.team_name
                 FROM registrations r
                 INNER JOIN events e ON e.id = r.event_id
                 LEFT JOIN teams t ON t.id = r.team_id
                 WHERE r.user_id = ?
                 ORDER BY e.start_date DESC",
                [$actor['user_id']]
            )->getResultArray();

            $title = 'My Event Participation Report';
            $html  = $this->wrapHtmlReport($title, [
                ['label' => 'Events Registered', 'value' => (string) count($rows)],
                ['label' => 'Approved', 'value' => (string) count(array_filter($rows, static fn ($x) => $x['approval_status'] === 'approved'))],
            ], $this->buildHtmlTable(
                'Registration History',
                ['Event', 'Code', 'Type', 'Team', 'KYC', 'Approval', 'Event Status'],
                array_map(static fn ($r) => [
                    $r['event_title'],
                    $r['registration_code'],
                    $r['registration_type'],
                    $r['team_name'] ?: 'Individual',
                    $r['kyc_status'],
                    $r['approval_status'],
                    $r['event_status'],
                ], $rows)
            ));

            return ['ok' => true, 'title' => $title, 'html' => $html, 'summary' => ['rows' => $rows]];
        }

        if ($eventId > 0) {
            $where    .= ' AND e.id = ?';
            $bindings[] = $eventId;
        }

        $rows = $this->db->query(
            "SELECT e.id, e.title, e.status, e.start_date,
                    COUNT(r.id) AS total_registrations,
                    SUM(CASE WHEN r.approval_status = 'approved' THEN 1 ELSE 0 END) AS approved_participants,
                    SUM(CASE WHEN r.approval_status = 'pending' THEN 1 ELSE 0 END) AS pending_approvals,
                    COUNT(DISTINCT r.team_id) AS teams_count,
                    COUNT(DISTINCT r.college_id) AS colleges_count
             FROM events e
             LEFT JOIN registrations r ON r.event_id = e.id
             WHERE {$where}
             GROUP BY e.id, e.title, e.status, e.start_date
             ORDER BY e.start_date DESC",
            $bindings
        )->getResultArray();

        $totalReg  = array_sum(array_map(static fn ($r) => (int) $r['total_registrations'], $rows));
        $totalApp  = array_sum(array_map(static fn ($r) => (int) $r['approved_participants'], $rows));
        $totalPend = array_sum(array_map(static fn ($r) => (int) $r['pending_approvals'], $rows));

        $title = 'Event Participation Report';
        $html  = $this->wrapHtmlReport($title, [
            ['label' => 'Events Covered', 'value' => (string) count($rows)],
            ['label' => 'Total Registrations', 'value' => (string) $totalReg],
            ['label' => 'Approved Participants', 'value' => (string) $totalApp],
            ['label' => 'Pending Approval', 'value' => (string) $totalPend],
        ], $this->buildHtmlTable(
            'Participation Breakdown by Event',
            ['Event', 'Status', 'Total Reg.', 'Approved', 'Pending', 'Teams', 'Colleges'],
            array_map(static fn ($r) => [
                $r['title'],
                ucwords(str_replace('_', ' ', (string) $r['status'])),
                (string) $r['total_registrations'],
                (string) (int) $r['approved_participants'],
                (string) (int) $r['pending_approvals'],
                (string) $r['teams_count'],
                (string) $r['colleges_count'],
            ], $rows)
        ));

        return ['ok' => true, 'title' => $title, 'html' => $html, 'summary' => ['events' => $rows, 'total_registrations' => $totalReg]];
    }

    private function generateExpenseReport(array $request, array $actor): array
    {
        $filter   = $this->permissions->getAuthorizedEventsFilter($actor, 'e');
        $eventId  = ! empty($request['event_id']) ? (int) $request['event_id'] : 0;
        $where    = $filter['where'] . ' AND ee.deleted_at IS NULL';
        $bindings = $filter['bindings'];

        if ($eventId > 0) {
            $where    .= ' AND e.id = ?';
            $bindings[] = $eventId;
        }

        $byEvent = $this->db->query(
            "SELECT e.title AS event_title, COUNT(ee.id) AS entries, COALESCE(SUM(ee.amount), 0) AS total_amount
             FROM events e
             INNER JOIN event_expenses ee ON ee.event_id = e.id
             WHERE {$where}
             GROUP BY e.id, e.title
             ORDER BY total_amount DESC",
            $bindings
        )->getResultArray();

        $byCategory = $this->db->query(
            "SELECT ec.name AS category_name, COUNT(ee.id) AS entries, COALESCE(SUM(ee.amount), 0) AS total_amount
             FROM event_expenses ee
             INNER JOIN events e ON e.id = ee.event_id
             INNER JOIN expense_categories ec ON ec.id = ee.category_id
             WHERE {$where}
             GROUP BY ec.id, ec.name
             ORDER BY total_amount DESC",
            $bindings
        )->getResultArray();

        $grandTotal = array_sum(array_map(static fn ($r) => (float) $r['total_amount'], $byEvent));
        $topCat     = $byCategory[0]['category_name'] ?? 'None';

        $title = 'Event Expense Report';
        $sections = $this->buildHtmlTable(
            'Event-Wise Expenditure Summary',
            ['Event', 'Entries', 'Total Expenditure'],
            array_map(static fn ($r) => [$r['event_title'], (string) $r['entries'], '₹' . number_format((float) $r['total_amount'], 2)], $byEvent)
        ) . $this->buildHtmlTable(
            'Category-Wise Breakdown',
            ['Expense Category', 'Entries', 'Total Amount'],
            array_map(static fn ($r) => [$r['category_name'], (string) $r['entries'], '₹' . number_format((float) $r['total_amount'], 2)], $byCategory)
        );

        $html = $this->wrapHtmlReport($title, [
            ['label' => 'Total Expenditure', 'value' => '₹' . number_format($grandTotal, 2)],
            ['label' => 'Events With Expenses', 'value' => (string) count($byEvent)],
            ['label' => 'Top Expense Category', 'value' => (string) $topCat],
        ], $sections);

        return [
            'ok'      => true,
            'title'   => $title,
            'html'    => $html,
            'summary' => ['grand_total' => $grandTotal, 'by_event' => $byEvent, 'by_category' => $byCategory],
        ];
    }

    private function generateCollegeParticipationReport(array $request, array $actor): array
    {
        $filter   = $this->permissions->getAuthorizedEventsFilter($actor, 'e');
        $eventId  = ! empty($request['event_id']) ? (int) $request['event_id'] : 0;
        $where    = $filter['where'];
        $bindings = $filter['bindings'];

        if ($eventId > 0) {
            $where    .= ' AND e.id = ?';
            $bindings[] = $eventId;
        }

        $rows = $this->db->query(
            "SELECT COALESCE(c.name, 'Unspecified') AS college_name,
                    COUNT(r.id) AS total_registrations,
                    SUM(CASE WHEN r.approval_status = 'approved' THEN 1 ELSE 0 END) AS approved_participants,
                    COUNT(DISTINCT r.user_id) AS unique_students,
                    COUNT(DISTINCT r.event_id) AS events_participated
             FROM registrations r
             INNER JOIN events e ON e.id = r.event_id
             LEFT JOIN colleges c ON c.id = r.college_id
             WHERE {$where}
             GROUP BY c.id, c.name
             ORDER BY total_registrations DESC",
            $bindings
        )->getResultArray();

        $title = 'College-Wise Participation Report';
        $html  = $this->wrapHtmlReport($title, [
            ['label' => 'Participating Colleges', 'value' => (string) count($rows)],
            ['label' => 'Total Registrations', 'value' => (string) array_sum(array_map(static fn ($r) => (int) $r['total_registrations'], $rows))],
            ['label' => 'Unique Students', 'value' => (string) array_sum(array_map(static fn ($r) => (int) $r['unique_students'], $rows))],
        ], $this->buildHtmlTable(
            'Participation by College',
            ['College', 'Registrations', 'Approved', 'Unique Students', 'Events'],
            array_map(static fn ($r) => [
                $r['college_name'],
                (string) $r['total_registrations'],
                (string) (int) $r['approved_participants'],
                (string) $r['unique_students'],
                (string) $r['events_participated'],
            ], $rows)
        ));

        return ['ok' => true, 'title' => $title, 'html' => $html, 'summary' => ['colleges' => $rows]];
    }

    private function generateMultiCompetitionReport(array $request, array $actor): array
    {
        $filter   = $this->permissions->getAuthorizedEventsFilter($actor, 'e');
        $minComp  = max(1, (int) ($request['min_competitions'] ?? 2));
        $where    = $filter['where'];
        $bindings = $filter['bindings'];

        if (! empty($request['college_id'])) {
            $where     .= ' AND COALESCE(r.college_id, u.college_id) = ?';
            $bindings[] = (int) $request['college_id'];
        }

        $rows = $this->db->query(
            "SELECT u.name AS student_name, u.email, COALESCE(c.name, 'Unspecified') AS college_name,
                    COUNT(DISTINCT r.event_id) AS competitions_count,
                    GROUP_CONCAT(DISTINCT e.title ORDER BY e.start_date ASC SEPARATOR ' | ') AS competition_names
             FROM registrations r
             INNER JOIN users u ON u.id = r.user_id
             INNER JOIN events e ON e.id = r.event_id
             LEFT JOIN colleges c ON c.id = COALESCE(r.college_id, u.college_id)
             WHERE {$where}
             GROUP BY u.id, u.name, u.email, c.name
             HAVING COUNT(DISTINCT r.event_id) >= ?
             ORDER BY competitions_count DESC, u.name ASC
             LIMIT 100",
            array_merge($bindings, [$minComp])
        )->getResultArray();

        $title = 'Multi-Competition Participation Report' . ($minComp > 2 ? " ({$minComp}+ Events)" : '');
        $html  = $this->wrapHtmlReport($title, [
            ['label' => 'Students Found', 'value' => (string) count($rows)],
            ['label' => 'Threshold', 'value' => $minComp . '+ competitions'],
        ], $this->buildHtmlTable(
            'Students Participating Across Multiple Competitions',
            ['Student', 'College', 'Competitions', 'Competition Names'],
            array_map(static fn ($r) => [
                $r['student_name'],
                $r['college_name'],
                (string) $r['competitions_count'],
                (string) $r['competition_names'],
            ], $rows)
        ));

        return ['ok' => true, 'title' => $title, 'html' => $html, 'summary' => ['students' => $rows, 'threshold' => $minComp]];
    }

    private function renderEventReportHtml(
        string $title,
        array $event,
        array $regRow,
        int $teamCount,
        array $roundStats,
        array $evalRow,
        array $judgeRows,
        array $winners,
        float $totalExpense,
        array $expenseRows,
        array $certRows,
        array $passRow,
        int $checkinCount,
        array $labRows
    ): string {
        $cards = [
            ['label' => 'Registrations', 'value' => (string) (int) ($regRow['total_reg'] ?? 0)],
            ['label' => 'Approved Participants', 'value' => (string) (int) ($regRow['approved_participants'] ?? 0)],
            ['label' => 'Participating Teams', 'value' => (string) $teamCount],
            ['label' => 'Participating Colleges', 'value' => (string) (int) ($regRow['college_count'] ?? 0)],
            ['label' => 'Evaluations Done', 'value' => (int) ($evalRow['completed_assignments'] ?? 0) . ' / ' . (int) ($evalRow['total_assignments'] ?? 0)],
            ['label' => 'Total Expenses', 'value' => '₹' . number_format($totalExpense, 2)],
            ['label' => 'Check-Ins / Passes', 'value' => $checkinCount . ' / ' . (int) ($passRow['total_passes'] ?? 0)],
            ['label' => 'Labs Allocated', 'value' => (string) count($labRows)],
        ];

        $overviewHtml = '<div class="rpt-section">'
            . '<h4>Event Overview</h4>'
            . '<p><strong>Event:</strong> ' . esc($event['title']) . '<br>'
            . '<strong>Status:</strong> ' . esc(ucwords(str_replace('_', ' ', (string) $event['status']))) . ' | '
            . '<strong>Venue:</strong> ' . esc($event['venue'] ?? 'N/A') . '<br>'
            . '<strong>Dates:</strong> ' . esc((string) $event['start_date']) . ' to ' . esc((string) $event['end_date']) . '<br>'
            . '<strong>Description:</strong> ' . esc((string) ($event['description'] ?: 'No data available.')) . '</p>'
            . '</div>';

        $roundsHtml = $this->buildHtmlTable(
            'Round-Wise Submission Statistics',
            ['Round', 'Name', 'Submission Deadline', 'Status', 'Total Submissions', 'Active'],
            array_map(static fn ($r) => [
                'Round ' . $r['round_number'],
                $r['round_name'],
                $r['submission_deadline'] ?: '—',
                ucwords(str_replace('_', ' ', (string) $r['status'])),
                (string) $r['total_submissions'],
                (string) (int) $r['active_submissions'],
            ], $roundStats)
        );

        $judgesHtml = $this->buildHtmlTable(
            'Judge Participation & Evaluation Completion (' . (int) ($evalRow['judge_count'] ?? 0) . ' Judges)',
            ['Judge', 'Assigned', 'Completed', 'Pending'],
            array_map(static fn ($j) => [
                $j['judge_name'],
                (string) $j['assigned_count'],
                (string) (int) $j['completed_count'],
                (string) ((int) $j['assigned_count'] - (int) $j['completed_count']),
            ], $judgeRows)
        );

        $winnersHtml = $this->buildHtmlTable(
            'Final Results & Winners',
            ['Rank', 'Award', 'Participant / Team', 'Project', 'Score', '%'],
            array_map(static fn ($w) => [
                '#' . $w['final_rank'],
                ucwords(str_replace('_', ' ', (string) $w['award_category'])),
                $w['team_name'] ? ($w['team_name'] . ' (' . $w['participant_name'] . ')') : $w['participant_name'],
                $w['project_title'],
                (string) $w['final_score'],
                $w['percentage'] . '%',
            ], $winners),
            ((int) ($event['marks_revealed'] ?? 0) === 1 || ($event['status'] ?? '') === 'results_published')
                ? 'No data available.'
                : 'No data available (results have not been published yet).'
        );

        $expensesHtml = $this->buildHtmlTable(
            'Expense Category Breakdown (Total: ₹' . number_format($totalExpense, 2) . ')',
            ['Category', 'Entries', 'Amount'],
            array_map(static fn ($x) => [$x['category_name'], (string) $x['entries'], '₹' . number_format((float) $x['total_amount'], 2)], $expenseRows)
        );

        $certsHtml = $this->buildHtmlTable(
            'Certificate Issuance Statistics',
            ['Category', 'Status', 'Count'],
            array_map(static fn ($c) => [ucwords(str_replace('_', ' ', (string) $c['category'])), ucfirst((string) $c['status']), (string) $c['total']], $certRows)
        );

        $passesHtml = '<div class="rpt-section"><h4>Event Pass &amp; Check-In Statistics</h4>'
            . '<p>Total Passes Issued: <strong>' . (int) ($passRow['total_passes'] ?? 0) . '</strong> | '
            . 'Passes Checked In: <strong>' . (int) ($passRow['checked_in_passes'] ?? 0) . '</strong> | '
            . 'Gate Check-In Logs: <strong>' . $checkinCount . '</strong></p></div>';

        $labsHtml = $this->buildHtmlTable(
            'Laboratory Allocation Statistics',
            ['Laboratory', 'Room Code', 'Capacity', 'Allocated'],
            array_map(static fn ($l) => [$l['lab_name'], $l['room_code'], (string) $l['total_capacity'], (string) $l['allocated_count']], $labRows)
        );

        return $this->wrapHtmlReport(
            $title,
            $cards,
            $overviewHtml . $roundsHtml . $judgesHtml . $winnersHtml . $expensesHtml . $certsHtml . $passesHtml . $labsHtml
        );
    }

    private function buildHtmlTable(string $heading, array $headers, array $rows, string $emptyText = 'No data available.'): string
    {
        $html = '<div class="rpt-section"><h4>' . esc($heading) . '</h4>';
        if ($rows === []) {
            return $html . '<p class="rpt-empty">' . esc($emptyText) . '</p></div>';
        }

        $html .= '<table class="rpt-table"><thead><tr>';
        foreach ($headers as $h) {
            $html .= '<th>' . esc($h) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($row as $cell) {
                $html .= '<td>' . esc((string) $cell) . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table></div>';

        return $html;
    }

    private function wrapHtmlReport(string $title, array $cards, string $bodyHtml): string
    {
        $cardHtml = '<div class="rpt-cards">';
        foreach ($cards as $c) {
            $cardHtml .= '<div class="rpt-card"><div class="rpt-card-label">' . esc($c['label']) . '</div><div class="rpt-card-val">' . esc($c['value']) . '</div></div>';
        }
        $cardHtml .= '</div>';

        return '<div class="ds-ai-report">'
            . '<div class="rpt-header">'
            . '<div class="rpt-brand">Drishya EventOS — Platform Report</div>'
            . '<h3 class="rpt-title">' . esc($title) . '</h3>'
            . '<div class="rpt-meta">Generated on ' . date('d M Y, h:i A') . '</div>'
            . '</div>'
            . $cardHtml
            . $bodyHtml
            . '</div>';
    }
}

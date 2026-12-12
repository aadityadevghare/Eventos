<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;
use App\Services\QrAndPdfService;

class ReportController extends BaseController
{
    public function index(): string
    {
        $events  = $this->db->table('events')->where('deleted_at IS NULL', null, false)->orderBy('created_at', 'DESC')->get()->getResultArray();
        $eventId = (int) ($this->request->getGet('event_id') ?: ($events[0]['id'] ?? 0));
        $tab     = (string) ($this->request->getGet('tab') ?: 'evaluations');

        $rounds             = [];
        $roundMarks         = [];
        $winners            = [];
        $collegeStats       = [];
        $multiEventTrace    = [];
        $judgeStats         = [];
        $expenseSummary     = [];
        $labSummary         = [];
        $certStats          = [];
        $passStats          = [];
        $auditSummary       = [];
        $attendanceRows     = [];

        if ($eventId > 0) {
            $rounds = $this->db->table('event_rounds')->where('event_id', $eventId)->orderBy('round_number', 'ASC')->get()->getResultArray();

            foreach ($rounds as $rd) {
                $roundMarks[(int) $rd['id']] = $this->db->table('evaluation_feedback ef')
                    ->select('ef.total_score, ef.submitted_at, ps.submission_code, ps.anonymous_eval_code, ps.project_title, t.team_name, u.name AS judge_name')
                    ->join('project_submissions ps', 'ps.id = ef.submission_id')
                    ->join('teams t', 't.id = ps.team_id', 'left')
                    ->join('users u', 'u.id = ef.judge_user_id')
                    ->where('ef.round_id', $rd['id'])
                    ->orderBy('ef.total_score', 'DESC')
                    ->get()
                    ->getResultArray();
            }

            $winners = $this->db->table('result_calculations rc')
                ->select('rc.*, ps.project_title, ps.submission_code, t.team_name, u.name AS participant_name, c.name AS college_name')
                ->join('project_submissions ps', 'ps.id = rc.submission_id')
                ->join('teams t', 't.id = rc.team_id', 'left')
                ->join('users u', 'u.id = rc.user_id')
                ->join('colleges c', 'c.id = u.college_id', 'left')
                ->where('rc.event_id', $eventId)
                ->where('rc.round_id IS NULL', null, false)
                ->orderBy('rc.rank_position', 'ASC')
                ->get()
                ->getResultArray();

            $collegeStats = $this->db->table('registrations r')
                ->select('COALESCE(c.name, "Unspecified") AS college_name, COUNT(r.id) AS total_participants, SUM(CASE WHEN r.approval_status = "approved" THEN 1 ELSE 0 END) AS approved_count')
                ->join('colleges c', 'c.id = r.college_id', 'left')
                ->where('r.event_id', $eventId)
                ->groupBy('c.id, c.name')
                ->orderBy('total_participants', 'DESC')
                ->get()
                ->getResultArray();

            $judgeStats = $this->db->table('judge_assignments ja')
                ->select('u.name AS judge_name, COUNT(ja.id) AS assigned_count, SUM(CASE WHEN ja.assignment_status = "submitted" THEN 1 ELSE 0 END) AS completed_count, AVG(ef.total_score) AS avg_given')
                ->join('users u', 'u.id = ja.judge_user_id')
                ->join('evaluation_feedback ef', 'ef.assignment_id = ja.id', 'left')
                ->where('ja.event_id', $eventId)
                ->groupBy('ja.judge_user_id, u.name')
                ->get()
                ->getResultArray();

            $expenseSummary = $this->db->table('event_expenses ee')
                ->select('ec.name AS category_name, COUNT(ee.id) AS entries, SUM(ee.amount) AS total_amount')
                ->join('expense_categories ec', 'ec.id = ee.category_id')
                ->where('ee.event_id', $eventId)
                ->where('ee.deleted_at IS NULL', null, false)
                ->groupBy('ee.category_id, ec.name')
                ->get()
                ->getResultArray();

            $labSummary = $this->db->table('laboratory_allocations la')
                ->select('l.name AS lab_name, l.room_code, l.total_capacity, COUNT(la.id) AS allocated_count')
                ->join('laboratories l', 'l.id = la.laboratory_id')
                ->where('la.event_id', $eventId)
                ->groupBy('la.laboratory_id, l.name, l.room_code, l.total_capacity')
                ->get()
                ->getResultArray();

            $certStats = $this->db->table('certificates')
                ->select('category, status, COUNT(id) AS total')
                ->where('event_id', $eventId)
                ->groupBy('category, status')
                ->get()
                ->getResultArray();

            $passStats = $this->db->table('event_passes')
                ->select('status, COUNT(id) AS total')
                ->where('event_id', $eventId)
                ->groupBy('status')
                ->get()
                ->getResultArray();

            $attendanceRows = $this->db->table('event_checkins ec')
                ->select('ec.checked_in_at, ec.verification_method, ep.pass_uid, ep.holder_name, ep.college_name, ep.team_name')
                ->join('event_passes ep', 'ep.id = ec.pass_id')
                ->where('ec.event_id', $eventId)
                ->orderBy('ec.checked_in_at', 'DESC')
                ->get()
                ->getResultArray();

            $auditSummary = $this->db->table('result_change_logs rcl')
                ->select('rcl.*, u.name AS actor_name')
                ->join('users u', 'u.id = rcl.changed_by')
                ->where('rcl.event_id', $eventId)
                ->orderBy('rcl.created_at', 'DESC')
                ->get()
                ->getResultArray();
        }

        // Multi-event participation trace across entire platform
        $multiEventTrace = $this->db->table('registrations r')
            ->select('u.name AS student_name, u.email, c.name AS college_name, COUNT(DISTINCT r.event_id) AS events_count, GROUP_CONCAT(DISTINCT e.title SEPARATOR " | ") AS event_list')
            ->join('users u', 'u.id = r.user_id')
            ->join('events e', 'e.id = r.event_id')
            ->join('colleges c', 'c.id = r.college_id', 'left')
            ->groupBy('r.user_id, u.name, u.email, c.name')
            ->orderBy('events_count', 'DESC')
            ->limit(50)
            ->get()
            ->getResultArray();

        return $this->render('reports/index', [
            'pageTitle'       => 'Comprehensive Reports & Analytics',
            'pageSubtitle'    => 'Real-time evaluation, participation, multi-event trace, expense, certificate, and audit reports',
            'events'          => $events,
            'activeEventId'   => $eventId,
            'activeTab'       => $tab,
            'rounds'          => $rounds,
            'roundMarks'      => $roundMarks,
            'winners'         => $winners,
            'collegeStats'    => $collegeStats,
            'multiEventTrace' => $multiEventTrace,
            'judgeStats'      => $judgeStats,
            'expenseSummary'  => $expenseSummary,
            'labSummary'      => $labSummary,
            'certStats'       => $certStats,
            'passStats'       => $passStats,
            'attendanceRows'  => $attendanceRows,
            'auditSummary'    => $auditSummary,
        ]);
    }

    public function exportCsv(int $eventId, string $type)
    {
        [$headers, $rows, $title] = $this->buildExportDataset($eventId, $type);

        $fp = fopen('php://temp', 'r+');
        fputcsv($fp, $headers);
        foreach ($rows as $r) {
            fputcsv($fp, $r);
        }
        rewind($fp);
        $csv = (string) stream_get_contents($fp);
        fclose($fp);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="report-' . $type . '-event-' . $eventId . '.csv"')
            ->setBody($csv);
    }

    public function exportPdf(int $eventId, string $type)
    {
        [$headers, $rows, $title] = $this->buildExportDataset($eventId, $type);
        $event = $this->db->table('events')->where('id', $eventId)->get()->getRowArray();

        $html = view('reports/pdf_export', [
            'title'   => $title,
            'event'   => $event,
            'headers' => $headers,
            'rows'    => $rows,
        ]);

        return (new QrAndPdfService())->streamPdf($html, 'report-' . $type . '-event-' . $eventId . '.pdf', 'A4', 'landscape', true);
    }

    protected function buildExportDataset(int $eventId, string $type): array
    {
        return match ($type) {
            'winners' => [
                ['Rank', 'Submission Code', 'Project Title', 'Team / Participant', 'College', 'Score', 'Percentage', 'Award'],
                array_map(
                    static fn ($r) => [$r['rank_position'], $r['submission_code'], $r['project_title'], $r['team_name'] ?? $r['participant_name'], $r['college_name'] ?? '—', $r['weighted_score'], $r['percentage'] . '%', $r['award_title']],
                    $this->db->table('result_calculations rc')
                        ->select('rc.*, ps.project_title, ps.submission_code, t.team_name, u.name AS participant_name, c.name AS college_name')
                        ->join('project_submissions ps', 'ps.id = rc.submission_id')
                        ->join('teams t', 't.id = rc.team_id', 'left')
                        ->join('users u', 'u.id = rc.user_id')
                        ->join('colleges c', 'c.id = u.college_id', 'left')
                        ->where('rc.event_id', $eventId)
                        ->where('rc.round_id IS NULL', null, false)
                        ->orderBy('rc.rank_position', 'ASC')
                        ->get()->getResultArray()
                ),
                'Final Rankings & Winners Report',
            ],
            'participants' => [
                ['Reg Code', 'Participant', 'Email', 'College', 'Team', 'KYC Status', 'Approval'],
                array_map(
                    static fn ($r) => [$r['registration_code'], $r['name'], $r['email'], $r['college_name'] ?? '—', $r['team_name'] ?? 'Individual', $r['kyc_status'], $r['approval_status']],
                    $this->db->table('registrations r')
                        ->select('r.*, u.name, u.email, c.name AS college_name, t.team_name')
                        ->join('users u', 'u.id = r.user_id')
                        ->join('colleges c', 'c.id = r.college_id', 'left')
                        ->join('teams t', 't.id = r.team_id', 'left')
                        ->where('r.event_id', $eventId)
                        ->get()->getResultArray()
                ),
                'Participant Registration Report',
            ],
            'certificates' => [
                ['Cert UID', 'Holder Name', 'College', 'Team', 'Category', 'Achievement', 'Status', 'Issued At'],
                array_map(
                    static fn ($r) => [$r['certificate_uid'], $r['holder_name'], $r['college_name'], $r['team_name'] ?? 'Individual', $r['category'], $r['achievement_title'], $r['status'], $r['issued_at']],
                    $this->db->table('certificates')->where('event_id', $eventId)->get()->getResultArray()
                ),
                'Issued Certificates Report',
            ],
            default => [
                ['Date', 'Title', 'Category', 'Vendor', 'Mode', 'Amount'],
                array_map(
                    static fn ($r) => [$r['expense_date'], $r['title'], $r['category_name'], $r['vendor_name'] ?? '—', $r['payment_mode'], $r['amount']],
                    $this->db->table('event_expenses ee')
                        ->select('ee.*, ec.name AS category_name')
                        ->join('expense_categories ec', 'ec.id = ee.category_id')
                        ->where('ee.event_id', $eventId)
                        ->where('ee.deleted_at IS NULL', null, false)
                        ->get()->getResultArray()
                ),
                'Event Expense Report',
            ],
        };
    }
}

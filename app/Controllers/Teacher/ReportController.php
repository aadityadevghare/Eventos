<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;
use App\Models\AuditLogModel;
use App\Models\CertificateModel;
use App\Models\EventModel;
use App\Models\EventPassModel;
use App\Models\EventRoundModel;
use App\Models\ExpenseModel;
use App\Models\JudgeAssignmentModel;
use App\Models\LaboratoryModel;
use App\Models\RegistrationModel;
use App\Models\ResultModel;
use App\Services\QrAndPdfService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class ReportController extends BaseController
{
    protected EventModel $eventModel;
    protected EventRoundModel $roundModel;
    protected JudgeAssignmentModel $assignmentModel;
    protected ResultModel $resultModel;
    protected RegistrationModel $registrationModel;
    protected ExpenseModel $expenseModel;
    protected LaboratoryModel $labModel;
    protected CertificateModel $certificateModel;
    protected EventPassModel $passModel;
    protected AuditLogModel $auditModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->eventModel        = new EventModel($this->db);
        $this->roundModel        = new EventRoundModel($this->db);
        $this->assignmentModel   = new JudgeAssignmentModel($this->db);
        $this->resultModel       = new ResultModel($this->db);
        $this->registrationModel = new RegistrationModel($this->db);
        $this->expenseModel      = new ExpenseModel($this->db);
        $this->labModel          = new LaboratoryModel($this->db);
        $this->certificateModel  = new CertificateModel($this->db);
        $this->passModel         = new EventPassModel($this->db);
        $this->auditModel        = new AuditLogModel($this->db);
    }

    public function index(): string
    {
        $events  = $this->eventModel->getAllActiveEvents();
        $eventId = (int) ($this->request->getGet('event_id') ?: ($events[0]['id'] ?? 0));
        $tab     = (string) ($this->request->getGet('tab') ?: 'evaluations');

        $rounds          = [];
        $roundMarks      = [];
        $winners         = [];
        $collegeStats    = [];
        $judgeStats      = [];
        $expenseSummary  = [];
        $labSummary      = [];
        $certStats       = [];
        $passStats       = [];
        $auditSummary    = [];
        $attendanceRows  = [];

        if ($eventId > 0) {
            $rounds = $this->roundModel->getByEvent($eventId);
            foreach ($rounds as $rd) {
                $roundMarks[(int) $rd['id']] = $this->assignmentModel->getRoundMarksForEvent((int) $rd['id']);
            }

            $winners        = $this->resultModel->getCalculatedWinnersForEvent($eventId);
            $collegeStats   = $this->registrationModel->getCollegeParticipationStats($eventId);
            $judgeStats     = $this->assignmentModel->getJudgeStatsForEvent($eventId);
            $expenseSummary = $this->expenseModel->getCategorySummaryByEvent($eventId);
            $labSummary     = $this->labModel->getSummaryByEvent($eventId);
            $certStats      = $this->certificateModel->getStatsByEvent($eventId);
            $passStats      = $this->passModel->getStatsByEvent($eventId);
            $attendanceRows = $this->passModel->getCheckinRowsForReport($eventId);
            $auditSummary   = $this->auditModel->getResultChangesByEvent($eventId);
        }

        return $this->appTemplate('reports/index', [
            'pageTitle'       => 'Comprehensive Reports & Analytics',
            'pageSubtitle'    => 'Real-time evaluation, participation, multi-event trace, expense, certificate, and audit reports',
            'events'          => $events,
            'activeEventId'   => $eventId,
            'activeTab'       => $tab,
            'rounds'          => $rounds,
            'roundMarks'      => $roundMarks,
            'winners'         => $winners,
            'collegeStats'    => $collegeStats,
            'multiEventTrace' => $this->registrationModel->getMultiEventParticipationTrace(50),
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
        $event = $this->eventModel->find($eventId);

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
                    $this->resultModel->getCalculatedWinnersForEvent($eventId)
                ),
                'Final Rankings & Winners Report',
            ],
            'participants' => [
                ['Reg Code', 'Participant', 'Email', 'College', 'Team', 'KYC Status', 'Approval'],
                array_map(
                    static fn ($r) => [$r['registration_code'], $r['name'], $r['email'], $r['college_name'] ?? '—', $r['team_name'] ?? 'Individual', $r['kyc_status'], $r['approval_status']],
                    $this->registrationModel->getByEventForExport($eventId)
                ),
                'Participant Registration Report',
            ],
            'certificates' => [
                ['Cert UID', 'Holder Name', 'College', 'Team', 'Category', 'Achievement', 'Status', 'Issued At'],
                array_map(
                    static fn ($r) => [$r['certificate_uid'], $r['holder_name'], $r['college_name'], $r['team_name'] ?? 'Individual', $r['category'], $r['achievement_title'], $r['status'], $r['issued_at']],
                    $this->certificateModel->getByEvent($eventId)
                ),
                'Issued Certificates Report',
            ],
            default => [
                ['Date', 'Title', 'Category', 'Vendor', 'Mode', 'Amount'],
                array_map(
                    static fn ($r) => [$r['expense_date'], $r['title'], $r['category_name'], $r['vendor_name'] ?? '—', $r['payment_mode'], $r['amount']],
                    $this->expenseModel->getByEvent($eventId)
                ),
                'Event Expense Report',
            ],
        };
    }
}

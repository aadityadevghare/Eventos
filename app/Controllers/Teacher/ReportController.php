<?php

namespace App\Controllers\Teacher;

use App\Controllers\BaseController;
use App\Models\AuditLogModel;
use App\Models\CertificateModel;
use App\Models\CoreCommitteeModel;
use App\Models\EventModel;
use App\Models\EventPassModel;
use App\Models\EventRoundModel;
use App\Models\ExpenseModel;
use App\Models\JudgeAssignmentModel;
use App\Models\LaboratoryModel;
use App\Models\MeetingModel;
use App\Models\RegistrationModel;
use App\Models\ReportFormatModel;
use App\Models\ResultModel;
use App\Services\CustomReportService;
use App\Services\FileUploadService;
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
    protected ReportFormatModel $formatModel;
    protected CoreCommitteeModel $coreModel;
    protected MeetingModel $meetingModel;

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
        $this->formatModel       = new ReportFormatModel($this->db);
        $this->coreModel         = new CoreCommitteeModel($this->db);
        $this->meetingModel      = new MeetingModel($this->db);
    }

    public function index(): string
    {
        $events   = $this->eventModel->getAllActiveEvents();
        $eventId  = (int) ($this->request->getGet('event_id') ?: ($events[0]['id'] ?? 0));
        $tab      = (string) ($this->request->getGet('tab') ?: 'custom_format');
        $formats  = $this->formatModel->getAllOrdered();
        $formatId = (int) ($this->request->getGet('format_id') ?: ($formats[0]['id'] ?? 0));

        $activeFormat = null;
        foreach ($formats as $f) {
            if ((int) $f['id'] === $formatId) {
                $activeFormat = $f;
                break;
            }
        }
        if (! $activeFormat && ! empty($formats)) {
            $activeFormat = $formats[0];
            $formatId     = (int) $activeFormat['id'];
        }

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
        $coreStats       = ['summary' => ['total' => 0, 'completed' => 0, 'on_time' => 0, 'late' => 0, 'overdue' => 0], 'scoreboard' => []];
        $meetings        = [];
        $reportMedia     = ['photos' => [], 'documents' => []];
        $compiledPreview = null;

        $overrides = [
            'objective'  => (string) ($this->request->getGet('objective') ?? ''),
            'highlights' => (string) ($this->request->getGet('highlights') ?? ''),
            'outcomes'   => (string) ($this->request->getGet('outcomes') ?? ''),
        ];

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
            $coreStats      = $this->coreModel->buildTimelinessAnalytics($eventId);
            $meetings       = $this->meetingModel->getMeetingsSummaryForEvent($eventId);
            $reportMedia    = $this->formatModel->getMediaByEvent($eventId);

            if ($activeFormat) {
                $compiledPreview = (new CustomReportService($this->db))->renderFormattedReport($eventId, $activeFormat, $overrides);
            }
        }

        return $this->appTemplate('reports/index', [
            'pageTitle'       => 'Comprehensive Reports & Custom College Formats',
            'pageSubtitle'    => 'Upload your college example report format, photos & docs, preview full multi-page report, and export PDF / Word / CSV',
            'events'          => $events,
            'activeEventId'   => $eventId,
            'activeTab'       => $tab,
            'formats'         => $formats,
            'activeFormat'    => $activeFormat,
            'activeFormatId'  => $formatId,
            'compiledPreview' => $compiledPreview,
            'overrides'       => $overrides,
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
            'coreStats'       => $coreStats,
            'meetings'        => $meetings,
            'reportPhotos'    => $reportMedia['photos'],
            'reportDocuments' => $reportMedia['documents'],
        ]);
    }

    // =========================================================================
    // CUSTOM COLLEGE REPORT FORMAT MANAGEMENT & EXAMPLE UPLOADER
    // =========================================================================
    public function uploadFormat()
    {
        $eventId    = (int) ($this->request->getPost('event_id') ?: 0);
        $customName = trim((string) $this->request->getPost('format_name'));
        $orient     = (string) $this->request->getPost('orientation') === 'landscape' ? 'landscape' : 'portrait';
        $pasteText  = trim((string) $this->request->getPost('example_text'));
        $exFile     = $this->request->getFile('example_file');

        $svc = new CustomReportService($this->db);
        $now = date('Y-m-d H:i:s');

        if ($exFile && $exFile->getError() === UPLOAD_ERR_OK && ! $exFile->hasMoved()) {
            $parsed   = $svc->parseUploadedExample($exFile->getTempName(), $exFile->getName());
            $srcFile  = $exFile->getName();
        } elseif ($pasteText !== '') {
            $tmp = tempnam(sys_get_temp_dir(), 'rptfmt_');
            file_put_contents($tmp, $pasteText);
            $parsed  = $svc->parseUploadedExample($tmp, ($customName ?: 'Pasted College Format') . '.txt');
            @unlink($tmp);
            $srcFile = 'Pasted Example Structure';
        } else {
            return redirect()->to(base_url('reports?event_id=' . $eventId . '&tab=custom_format'))
                ->with('error', 'Upload an example college report (.txt, .md, .docx, .html, .pdf) or paste its headings/layout.');
        }

        if (! $parsed['ok']) {
            return redirect()->to(base_url('reports?event_id=' . $eventId . '&tab=custom_format'))
                ->with('error', $parsed['error']);
        }

        $newId = $this->formatModel->insert([
            'college_id'      => $this->currentCollegeId(),
            'name'            => $customName !== '' ? $customName : $parsed['name'],
            'format_style'    => 'custom_uploaded',
            'header_html'     => $parsed['header_html'],
            'body_template'   => $parsed['body_template'],
            'footer_html'     => $parsed['footer_html'],
            'source_filename' => $srcFile,
            'source_excerpt'  => $parsed['excerpt'],
            'orientation'     => $orient,
            'is_default'      => 1,
            'created_by'      => $this->currentUserId(),
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);
        $this->formatModel->setDefault($newId);

        $this->audit->log('reports.format_upload', 'reports', 'Created custom college report format #' . $newId . ' from ' . $srcFile);
        return redirect()->to(base_url('reports?event_id=' . $eventId . '&tab=custom_format&format_id=' . $newId))
            ->with('success', 'Parsed your college example report structure and generated a reusable report format!');
    }

    public function updateFormat(int $formatId)
    {
        $fmt     = $this->formatModel->find($formatId);
        $eventId = (int) ($this->request->getPost('event_id') ?: 0);
        if (! $fmt) {
            return redirect()->back()->with('error', 'Report format not found.');
        }

        $this->formatModel->update($formatId, [
            'name'          => trim((string) $this->request->getPost('name')) ?: $fmt['name'],
            'orientation'   => (string) $this->request->getPost('orientation') === 'landscape' ? 'landscape' : 'portrait',
            'header_html'   => (string) $this->request->getPost('header_html'),
            'body_template' => (string) $this->request->getPost('body_template'),
            'footer_html'   => (string) $this->request->getPost('footer_html'),
            'updated_at'    => date('Y-m-d H:i:s'),
        ]);
        if (! empty($this->request->getPost('set_default'))) {
            $this->formatModel->setDefault($formatId);
        }

        return redirect()->to(base_url('reports?event_id=' . $eventId . '&tab=custom_format&format_id=' . $formatId))
            ->with('success', 'Saved custom college report format layout.');
    }

    public function deleteFormat(int $formatId)
    {
        $eventId = (int) ($this->request->getPost('event_id') ?: 0);
        $this->formatModel->delete($formatId);
        return redirect()->to(base_url('reports?event_id=' . $eventId . '&tab=custom_format'))
            ->with('success', 'Removed report format.');
    }

    // =========================================================================
    // REPORT PHOTO GALLERY & SUPPORTING DOCUMENT UPLOADS
    // =========================================================================
    public function uploadPhotos(int $eventId)
    {
        $formatId = (int) ($this->request->getPost('format_id') ?: 0);
        $title    = trim((string) $this->request->getPost('photo_title')) ?: 'Event Photograph';
        $caption  = trim((string) $this->request->getPost('photo_caption'));
        $upload   = new FileUploadService($this->db);

        $files = $this->request->getFileMultiple('photos');
        if (empty($files)) {
            $single = $this->request->getFile('photo');
            if ($single) {
                $files = [$single];
            }
        }

        $saved  = 0;
        $errors = [];
        $now    = date('Y-m-d H:i:s');
        foreach ($files as $idx => $file) {
            if (! $file || $file->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if (! $file->isValid() || $file->hasMoved()) {
                $errors[] = $file->getErrorString();
                continue;
            }
            $up = $upload->storePublic($file, 'reports/photos', ['png', 'jpg', 'jpeg', 'webp'], 20480);
            if (! $up['ok']) {
                $errors[] = (string) ($up['error'] ?? 'Photo upload failed');
                continue;
            }
            $this->formatModel->insertMedia([
                'event_id'      => $eventId,
                'media_type'    => 'photo',
                'title'         => count($files) > 1 ? ($title . ' #' . ($idx + 1)) : $title,
                'caption'       => $caption ?: null,
                'file_path'     => $up['relative_path'],
                'original_name' => $up['original_name'],
                'mime_type'     => $up['mime_type'],
                'file_size_kb'  => max(1, (int) round(((int) ($up['file_size'] ?? 0)) / 1024)),
                'uploaded_by'   => $this->currentUserId(),
                'created_at'    => $now,
            ]);
            $saved++;
        }

        $redir = base_url("reports?event_id={$eventId}&tab=custom_format&format_id={$formatId}");
        if ($saved === 0) {
            return redirect()->to($redir)->with('error', $errors !== [] ? implode(' ', $errors) : 'Select one or more PNG/JPG/WEBP event photos first.');
        }

        return redirect()->to($redir)->with('success', "Uploaded {$saved} event photo(s) into the report gallery.");
    }

    public function uploadDocuments(int $eventId)
    {
        $formatId = (int) ($this->request->getPost('format_id') ?: 0);
        $docTitle = trim((string) $this->request->getPost('doc_title'));
        $docNote  = trim((string) $this->request->getPost('doc_note'));
        $upload   = new FileUploadService($this->db);

        $files = $this->request->getFileMultiple('documents');
        if (empty($files)) {
            $single = $this->request->getFile('document');
            if ($single) {
                $files = [$single];
            }
        }

        $saved  = 0;
        $errors = [];
        $now    = date('Y-m-d H:i:s');
        foreach ($files as $file) {
            if (! $file || $file->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if (! $file->isValid() || $file->hasMoved()) {
                $errors[] = $file->getErrorString();
                continue;
            }
            $up = $upload->storePublic($file, 'reports/docs', ['pdf', 'doc', 'docx', 'txt', 'csv', 'xlsx', 'xls', 'png', 'jpg', 'jpeg'], 30720);
            if (! $up['ok']) {
                $errors[] = (string) ($up['error'] ?? 'Document upload failed');
                continue;
            }
            $this->formatModel->insertMedia([
                'event_id'      => $eventId,
                'media_type'    => 'document',
                'title'         => $docTitle !== '' ? $docTitle : pathinfo((string) $up['original_name'], PATHINFO_FILENAME),
                'caption'       => $docNote ?: null,
                'file_path'     => $up['relative_path'],
                'original_name' => $up['original_name'],
                'mime_type'     => $up['mime_type'],
                'file_size_kb'  => max(1, (int) round(((int) ($up['file_size'] ?? 0)) / 1024)),
                'uploaded_by'   => $this->currentUserId(),
                'created_at'    => $now,
            ]);
            $saved++;
        }

        $redir = base_url("reports?event_id={$eventId}&tab=custom_format&format_id={$formatId}");
        if ($saved === 0) {
            return redirect()->to($redir)->with('error', $errors !== [] ? implode(' ', $errors) : 'Select a PDF, Word, Excel, CSV, TXT, or image document first.');
        }

        return redirect()->to($redir)->with('success', "Uploaded {$saved} supporting document(s) into the report annexures.");
    }

    public function deleteMedia(int $mediaId)
    {
        $m = $this->formatModel->findMedia($mediaId);
        if (! $m) {
            return redirect()->back()->with('error', 'Media record not found.');
        }
        $rel = ltrim((string) $m['file_path'], '/');
        foreach ([FCPATH . $rel, ROOTPATH . $rel] as $p) {
            if (is_file($p)) {
                @unlink($p);
            }
        }
        $cacheGlob = glob(rtrim(WRITEPATH, '/\\') . '/cache/report_docs/' . $mediaId . '_*/*.png') ?: [];
        foreach ($cacheGlob as $cg) {
            @unlink($cg);
        }
        $this->formatModel->deleteMedia($mediaId);
        return redirect()->to(base_url('reports?event_id=' . (int) $m['event_id'] . '&tab=custom_format'))
            ->with('success', 'Removed uploaded report item.');
    }

    public function downloadMedia(int $mediaId)
    {
        $m = $this->formatModel->findMedia($mediaId);
        if (! $m) {
            return redirect()->back()->with('error', 'Document not found.');
        }
        $rel = ltrim((string) $m['file_path'], '/');
        $abs = is_file(FCPATH . $rel) ? FCPATH . $rel : (is_file(ROOTPATH . $rel) ? ROOTPATH . $rel : null);
        if (! $abs) {
            return redirect()->back()->with('error', 'Stored file missing on disk.');
        }
        return $this->response->download($abs, null)->setFileName((string) $m['original_name']);
    }

    public function exportCustomPdf(int $eventId)
    {
        $formatId = (int) ($this->request->getGet('format_id') ?: $this->request->getPost('format_id') ?: 0);
        $format   = $formatId > 0 ? $this->formatModel->find($formatId) : $this->formatModel->getDefault();
        if (! $format) {
            return redirect()->back()->with('error', 'No report format configured.');
        }

        $overrides = [
            'objective'  => (string) ($this->request->getGet('objective') ?: $this->request->getPost('objective') ?: ''),
            'highlights' => (string) ($this->request->getGet('highlights') ?: $this->request->getPost('highlights') ?: ''),
            'outcomes'   => (string) ($this->request->getGet('outcomes') ?: $this->request->getPost('outcomes') ?: ''),
        ];

        $compiled = (new CustomReportService($this->db))->renderFormattedReport($eventId, $format, $overrides);
        if (! $compiled['ok']) {
            return redirect()->back()->with('error', $compiled['error']);
        }

        $html   = view('reports/custom_format_pdf', ['compiled' => $compiled, 'format' => $format]);
        $orient = ($format['orientation'] ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait';
        return (new QrAndPdfService())->streamPdf($html, 'college-report-event-' . $eventId . '.pdf', 'A4', $orient, true);
    }

    public function exportCustomDoc(int $eventId)
    {
        $formatId = (int) ($this->request->getGet('format_id') ?: 0);
        $format   = $formatId > 0 ? $this->formatModel->find($formatId) : $this->formatModel->getDefault();
        if (! $format) {
            return redirect()->back()->with('error', 'No report format configured.');
        }

        $overrides = [
            'objective'  => (string) ($this->request->getGet('objective') ?? ''),
            'highlights' => (string) ($this->request->getGet('highlights') ?? ''),
            'outcomes'   => (string) ($this->request->getGet('outcomes') ?? ''),
        ];

        $compiled = (new CustomReportService($this->db))->renderFormattedReport($eventId, $format, $overrides);
        if (! $compiled['ok']) {
            return redirect()->back()->with('error', $compiled['error']);
        }

        $html = view('reports/custom_format_pdf', ['compiled' => $compiled, 'format' => $format]);
        return $this->response
            ->setHeader('Content-Type', 'application/msword; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="college-report-event-' . $eventId . '.doc"')
            ->setBody($html);
    }

    // =========================================================================
    // STANDARD CSV & PDF EXPORTS
    // =========================================================================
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
            'core_tasks' => [
                ['Phase', 'Task Title', 'Assigned To', 'Post', 'Deadline (IST)', 'Status', 'Timeliness'],
                array_map(
                    static fn ($t) => [strtoupper($t['phase']), $t['title'], $t['member_name'] ?: ($t['assigned_user_name'] ?: '—'), $t['assigned_post'] ?? '—', $t['due_at'], $t['status'], $t['timeliness_label']],
                    $this->coreModel->getTasksByEvent($eventId)
                ),
                'Core Committee Planning & Timeliness Report',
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

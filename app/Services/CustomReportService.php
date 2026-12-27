<?php

namespace App\Services;

use App\Models\AuditLogModel;
use App\Models\CertificateModel;
use App\Models\CoreCommitteeModel;
use App\Models\EventModel;
use App\Models\EventPassModel;
use App\Models\ExpenseModel;
use App\Models\JudgeAssignmentModel;
use App\Models\LaboratoryAllocationModel;
use App\Models\MeetingModel;
use App\Models\RegistrationModel;
use App\Models\ResultModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Extracts College Report Format Structure from uploaded example files
 * (.txt, .md, .html, .csv, .docx, .pdf text stream) and compiles live event data
 * directly into that format for Preview, Print/PDF, and Word (.doc) Export.
 */
class CustomReportService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * Parses an uploaded example college report into reusable header + structured section template.
     *
     * @return array{ok: bool, name?: string, header_html?: string, body_template?: string, footer_html?: string, excerpt?: string, error?: string}
     */
    public function parseUploadedExample(string $tmpPath, string $originalName): array
    {
        if (! is_file($tmpPath)) {
            return ['ok' => false, 'error' => 'Uploaded example file could not be read.'];
        }

        $ext  = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $text = '';

        if ($ext === 'docx' && class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            if ($zip->open($tmpPath) === true) {
                $xml = (string) $zip->getFromName('word/document.xml');
                $zip->close();
                if ($xml !== '') {
                    $xml  = str_replace(['</w:p>', '</w:tr>', '<w:br/>'], ["\n", "\n", "\n"], $xml);
                    $text = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
                }
            }
        } elseif ($ext === 'html' || $ext === 'htm') {
            $raw  = (string) file_get_contents($tmpPath);
            $raw  = preg_replace('/<(h[1-6]|p|li|tr|div|br)[^>]*>/i', "\n", $raw) ?? $raw;
            $text = html_entity_decode(strip_tags($raw), ENT_QUOTES, 'UTF-8');
        } elseif ($ext === 'pdf') {
            $raw = (string) file_get_contents($tmpPath);
            if (preg_match_all('/\(([^()]{3,160})\)/', $raw, $m)) {
                $text = implode("\n", array_slice($m[1], 0, 80));
            }
        } else {
            $text = (string) file_get_contents($tmpPath);
        }

        $text  = trim((string) preg_replace("/\r\n?/", "\n", $text));
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), static fn ($l) => $l !== ''));
        if ($lines === []) {
            return ['ok' => false, 'error' => 'No readable headings or text found in the submitted example file. Upload .txt, .md, .docx, .html, or paste headings directly.'];
        }

        $sections   = [];
        $headerLine = $lines[0];
        $preamble   = [];
        foreach ($lines as $idx => $line) {
            // Detect heading-like lines: numbered ("1. Objective"), markdown ("## Participation"), uppercase ("WINNERS"), or short colon-terminated
            $isHeading = (bool) preg_match('/^(#{1,4}\s+.+|\d+[\.)]\s+.+|[A-Z][A-Z0-9\s,&\/-]{3,55}:?)$/', $line)
                || ($idx <= 12 && strlen($line) <= 65 && str_ends_with($line, ':'));
            if ($isHeading && count($sections) < 20) {
                $cleanH = ltrim($line, "# \t");
                $cleanH = rtrim($cleanH, ':');
                if (strlen($cleanH) >= 3) {
                    $sections[] = $cleanH;
                }
            } elseif ($idx > 0 && count($sections) === 0 && strlen($line) > 10) {
                $preamble[] = $line;
            }
        }

        if ($sections === []) {
            $sections = ['Event Details & Metadata', 'Objective & Scope', 'Organizing Core Committee', 'Core Planning Work & Deadlines', 'Participation Summary', 'Venue & Lab Allocations', 'Winners & Highlights', 'Financial Summary', 'Event Photographs', 'Supporting Documents', 'Conclusion & Outcomes'];
        }

        $blocks = [];
        if ($preamble !== []) {
            $blocks[] = implode("\n", array_slice($preamble, 0, 4));
        }
        $seenTokens = [];
        foreach ($sections as $sec) {
            $token        = self::mapHeadingToToken($sec);
            $seenTokens[] = $token;
            $blocks[]     = "## {$sec}\n{$token}";
        }
        if (! in_array('{{event_photos_gallery}}', $seenTokens, true)) {
            $blocks[] = "## Event Photographs\n{{event_photos_gallery}}";
        }
        if (! in_array('{{supporting_documents}}', $seenTokens, true)) {
            $blocks[] = "## Supporting Documents & Annexures\n{{supporting_documents}}";
        }

        $headerHtml = "<div style=\"text-align:center;border-bottom:2px solid #0f172a;padding-bottom:8px;margin-bottom:12px;\">\n"
            . "  <div style=\"font-size:15px;font-weight:bold;\">{{college_name}}</div>\n"
            . "  <div style=\"font-size:12px;font-weight:bold;color:#1e293b;\">" . esc($headerLine) . "</div>\n"
            . "  <div style=\"font-size:10px;color:#475569;\">Event: {{event_name}} &middot; Date: {{event_dates}}</div>\n"
            . '</div>';

        return [
            'ok'            => true,
            'name'          => pathinfo($originalName, PATHINFO_FILENAME) . ' (Custom Format)',
            'header_html'   => $headerHtml,
            'body_template' => implode("\n\n", $blocks),
            'footer_html'   => "<table style=\"width:100%;margin-top:24px;border:none;\"><tr><td style=\"border:none;\"><strong>Event Coordinator</strong></td><td style=\"border:none;text-align:center;\"><strong>HOD / Convenor</strong></td><td style=\"border:none;text-align:right;\"><strong>Principal</strong></td></tr></table>",
            'excerpt'       => mb_strimwidth($text, 0, 800, '...'),
        ];
    }

    /**
     * Maps any college heading label to the matching dynamic live-data placeholder block.
     */
    public static function mapHeadingToToken(string $heading): string
    {
        $h = strtolower($heading);
        return match (true) {
            str_contains($h, 'objective') || str_contains($h, 'aim') || str_contains($h, 'purpose') || str_contains($h, 'about') => '{{event_objective}}',
            str_contains($h, 'task') || str_contains($h, 'planning') || str_contains($h, 'deadline') || str_contains($h, 'timelin') || str_contains($h, 'schedule') || str_contains($h, 'work') => '{{core_tasks_summary}}',
            str_contains($h, 'core') || str_contains($h, 'committee') || str_contains($h, 'organizer') || str_contains($h, 'team') || str_contains($h, 'coordinator') => '{{core_committee_table}}',
            str_contains($h, 'lab') || str_contains($h, 'venue') || str_contains($h, 'seating') || str_contains($h, 'hall') || str_contains($h, 'room') => '{{lab_allocations_table}}',
            str_contains($h, 'judge') || str_contains($h, 'jury') || str_contains($h, 'panel') || str_contains($h, 'evaluat') => '{{judge_panel_table}}',
            str_contains($h, 'winner') || str_contains($h, 'result') || str_contains($h, 'merit') || str_contains($h, 'prize') || str_contains($h, 'rank') => '{{winners_table}}',
            str_contains($h, 'cert') => '{{certificates_summary}}',
            str_contains($h, 'attend') || str_contains($h, 'check') || str_contains($h, 'pass') => '{{attendance_summary}}',
            str_contains($h, 'college') && str_contains($h, 'particip') => '{{college_breakdown_table}}',
            str_contains($h, 'particip') || str_contains($h, 'student') || str_contains($h, 'count') || str_contains($h, 'reg') => '{{participants_summary}}',
            str_contains($h, 'expense') || str_contains($h, 'budget') || str_contains($h, 'financ') || str_contains($h, 'fund') => '{{expense_summary}}',
            str_contains($h, 'meet') || str_contains($h, 'minute') => '{{meetings_minutes}}',
            str_contains($h, 'photo') || str_contains($h, 'image') || str_contains($h, 'gallery') || str_contains($h, 'snap') || str_contains($h, 'glimps') => '{{event_photos_gallery}}',
            str_contains($h, 'doc') || str_contains($h, 'annex') || str_contains($h, 'letter') || str_contains($h, 'circular') || str_contains($h, 'attach') || str_contains($h, 'proof') => '{{supporting_documents}}',
            str_contains($h, 'outcome') || str_contains($h, 'conclu') || str_contains($h, 'impact') || str_contains($h, 'remark') || str_contains($h, 'feedback') => '{{event_outcomes}}',
            default => '{{event_overview}}',
        };
    }

    /**
     * Renders a complete report HTML document from a `report_formats` template + real database metrics.
     *
     * @param array<string, string> $overrides Optional user edits (`objective`, `outcomes`, `highlights`, `guests`)
     */
    public function renderFormattedReport(int $eventId, array $format, array $overrides = []): array
    {
        $event = (new EventModel($this->db))->findActiveWithDetails($eventId);
        if (! $event) {
            return ['ok' => false, 'error' => 'Event not found.'];
        }

        $regModel   = new RegistrationModel($this->db);
        $resModel   = new ResultModel($this->db);
        $coreModel  = new CoreCommitteeModel($this->db);
        $judgeModel = new JudgeAssignmentModel($this->db);
        $labAllocM  = new LaboratoryAllocationModel($this->db);
        $expModel   = new ExpenseModel($this->db);
        $certModel  = new CertificateModel($this->db);
        $passModel  = new EventPassModel($this->db);
        $meetModel  = new MeetingModel($this->db);

        $collegeStats = $regModel->getCollegeParticipationStats($eventId);
        $winners      = $resModel->getCalculatedWinnersForEvent($eventId);
        $coreMembers  = $coreModel->getMembersByEvent($eventId);
        $coreTasks    = $coreModel->getTasksByEvent($eventId);
        $coreStats    = $coreModel->buildTimelinessAnalytics($eventId);
        $judgeStats   = $judgeModel->getJudgeStatsForEvent($eventId);
        $labAllocs    = $labAllocM->getAllForEventWithDetails($eventId);
        $expSummary   = $expModel->getCategorySummaryByEvent($eventId);
        $certStats    = $certModel->getStatsByEvent($eventId);
        $passStats    = $passModel->getStatsByEvent($eventId);
        $meetings     = $meetModel->getMeetingsSummaryForEvent($eventId);
        $media        = (new \App\Models\ReportFormatModel($this->db))->getMediaByEvent($eventId);
        $photos       = $media['photos'];
        $documents    = $media['documents'];

        $totalApproved = 0;
        $totalReg      = 0;
        foreach ($collegeStats as $cs) {
            $totalReg      += (int) $cs['total_participants'];
            $totalApproved += (int) $cs['approved_count'];
        }

        $dateStr = date('d M Y, h:i A', strtotime((string) $event['start_date']))
            . ' to ' . date('d M Y, h:i A', strtotime((string) $event['end_date']));

        $tokens = [
            '{{college_name}}'   => esc($event['college_name'] ?? 'Institution'),
            '{{department}}'     => esc($event['organizing_department'] ?: 'Organizing Department'),
            '{{event_name}}'     => esc($event['title']),
            '{{event_type}}'     => esc(ucwords(str_replace('_', ' ', (string) ($event['custom_event_label'] ?: $event['event_type'])))),
            '{{delivery_mode}}'  => esc(strtoupper((string) ($event['delivery_mode'] ?? 'offline'))),
            '{{venue}}'          => esc($event['venue'] ?? 'Campus / Virtual'),
            '{{event_dates}}'    => esc($dateStr),
            '{{generated_date}}' => esc(date('d M Y, h:i A') . ' IST'),
        ];

        $tokens['{{event_overview}}'] = $this->renderTable(
            ['Field', 'Details'],
            [
                ['Event Title', $event['title']],
                ['Type & Category', ($event['custom_event_label'] ?: ucwords(str_replace('_', ' ', (string) $event['event_type']))) . (! empty($event['category_name']) ? ' (' . $event['category_name'] . ')' : '')],
                ['Mode / Venue', strtoupper((string) ($event['delivery_mode'] ?? 'offline')) . ' — ' . ($event['venue'] ?? '—')],
                ['Department / Host', ($event['organizing_department'] ?: 'General') . ', ' . ($event['college_name'] ?? 'Institution')],
                ['Schedule (IST)', $dateStr],
                ['Status', ucwords(str_replace('_', ' ', (string) $event['status']))],
                ['Participants', "{$totalApproved} approved / {$totalReg} total registered"],
            ]
        );

        $objective = trim((string) ($overrides['objective'] ?? ''));
        $highlights = trim((string) ($overrides['highlights'] ?? ''));
        $tokens['{{event_objective}}'] = '<p>' . nl2br(esc($objective !== '' ? $objective : (string) $event['description'])) . '</p>'
            . ($highlights !== '' ? '<p><strong>Key Highlights:</strong><br>' . nl2br(esc($highlights)) . '</p>' : '');

        $outcomes = trim((string) ($overrides['outcomes'] ?? ''));
        $tokens['{{event_outcomes}}'] = '<p>' . nl2br(esc(
            $outcomes !== ''
                ? $outcomes
                : "The event concluded successfully with {$totalApproved} verified participants across " . count($collegeStats) . " institution(s) and " . count($coreMembers) . ' organizing core members.'
        )) . '</p>';

        $tokens['{{core_committee_table}}'] = $coreMembers === []
            ? '<p class="muted">No core committee members mapped for this event yet.</p>'
            : $this->renderTable(
                ['Member Name', 'Post / Role', 'Zone / Duty Room', 'Email', 'Source'],
                array_map(static fn ($m) => [
                    $m['full_name'],
                    $m['post_title'],
                    trim(($m['team_zone'] ?? '') . ' ' . ($m['assigned_room'] ?? '')) ?: '—',
                    $m['email'] ?? '—',
                    ucwords(str_replace('_', ' ', (string) $m['source'])),
                ], $coreMembers)
            );

        $taskRows = array_map(static fn ($t) => [
            strtoupper(str_replace('_', ' ', (string) $t['phase'])),
            $t['title'],
            $t['member_name'] ?: ($t['assigned_post'] ?: 'Unassigned'),
            date('d M, h:i A', strtotime((string) $t['due_at'])),
            ucwords(str_replace('_', ' ', (string) $t['status'])),
            $t['timeliness_label'],
        ], $coreTasks);
        $cs = $coreStats['summary'];
        $tokens['{{core_tasks_summary}}'] = "<p><strong>Task Timeliness:</strong> Total {$cs['total']} · Completed {$cs['completed']} (On Time: {$cs['on_time']}, Late: {$cs['late']}) · Pending Overdue: {$cs['overdue']}</p>"
            . ($taskRows === [] ? '<p class="muted">No core planning tasks logged yet.</p>' : $this->renderTable(['Phase', 'Work Item', 'Assigned To / Post', 'Deadline', 'Status', 'Timeliness'], $taskRows));

        $tokens['{{participants_summary}}'] = "<p><strong>Total Registered:</strong> {$totalReg} &nbsp;|&nbsp; <strong>Approved:</strong> {$totalApproved} &nbsp;|&nbsp; <strong>Participating Colleges:</strong> " . count($collegeStats) . '</p>';

        $tokens['{{college_breakdown_table}}'] = $collegeStats === []
            ? '<p class="muted">No college participation rows recorded yet.</p>'
            : $this->renderTable(
                ['Institution / College', 'Total Registered', 'Approved'],
                array_map(static fn ($c) => [$c['college_name'], $c['total_participants'], $c['approved_count']], $collegeStats)
            );

        $tokens['{{lab_allocations_table}}'] = $labAllocs === []
            ? '<p class="muted">No room / lab seat allocations recorded.</p>'
            : $this->renderTable(
                ['Room / Lab', 'Seat', 'Assigned To', 'Role Type', 'Team'],
                array_map(static fn ($a) => [
                    $a['lab_name'] . ' (' . $a['room_code'] . ')',
                    $a['seat_label'],
                    $a['assignee_name'],
                    ucwords(str_replace('_', ' ', (string) $a['assignee_type'])),
                    $a['team_name'] ?? '—',
                ], $labAllocs)
            );

        $tokens['{{judge_panel_table}}'] = $judgeStats === []
            ? '<p class="muted">No jury / judge assignments recorded.</p>'
            : $this->renderTable(
                ['Judge / Evaluator', 'Assigned', 'Completed', 'Avg Score'],
                array_map(static fn ($j) => [
                    $j['judge_name'],
                    $j['assigned_count'],
                    $j['completed_count'],
                    $j['avg_given'] !== null ? number_format((float) $j['avg_given'], 1) : '—',
                ], $judgeStats)
            );

        $tokens['{{winners_table}}'] = $winners === []
            ? '<p class="muted">No finalized rankings/winners recorded yet.</p>'
            : $this->renderTable(
                ['Rank', 'Entry / Project', 'Participant / Team', 'College', 'Score', 'Award'],
                array_map(static fn ($w) => [
                    '#' . $w['rank_position'],
                    $w['project_title'],
                    $w['team_name'] ?? $w['participant_name'],
                    $w['college_name'] ?? '—',
                    $w['weighted_score'] . ' (' . $w['percentage'] . '%)',
                    $w['award_title'],
                ], $winners)
            );

        $tokens['{{certificates_summary}}'] = $certStats === []
            ? '<p class="muted">No certificates issued yet.</p>'
            : $this->renderTable(
                ['Category', 'Status', 'Count'],
                array_map(static fn ($c) => [ucwords(str_replace('_', ' ', (string) $c['category'])), ucfirst((string) $c['status']), $c['total']], $certStats)
            );

        $tokens['{{attendance_summary}}'] = $passStats === []
            ? '<p class="muted">No pass attendance records yet.</p>'
            : $this->renderTable(
                ['Pass Status', 'Count'],
                array_map(static fn ($p) => [ucwords(str_replace('_', ' ', (string) $p['status'])), $p['total']], $passStats)
            );

        $expTotal = 0.0;
        foreach ($expSummary as $ex) {
            $expTotal += (float) $ex['total_amount'];
        }
        $tokens['{{expense_summary}}'] = $expSummary === []
            ? '<p class="muted">No expenses logged for this event.</p>'
            : $this->renderTable(
                ['Expense Category', 'Entries', 'Total (INR)'],
                array_merge(
                    array_map(static fn ($e) => [$e['category_name'], $e['entries'], number_format((float) $e['total_amount'], 2)], $expSummary),
                    [['<strong>Total Expenditure</strong>', '', '<strong>INR ' . number_format($expTotal, 2) . '</strong>']]
                )
            );

        $tokens['{{meetings_minutes}}'] = $meetings === []
            ? '<p class="muted">No Online Meet sessions recorded.</p>'
            : $this->renderTable(
                ['Meeting Title', 'Audience', 'Attendees', 'Minutes / Summary'],
                array_map(static fn ($m) => [
                    $m['title'],
                    ucfirst((string) $m['audience']),
                    $m['attendee_count'],
                    $m['minutes_text'] ?: ($m['agenda_text'] ?: '—'),
                ], $meetings)
            );

        // Uploaded Event Photos Gallery (base64 data URI so live preview + Dompdf PDF render crisp photos offline & online)
        if ($photos === []) {
            $tokens['{{event_photos_gallery}}'] = '<p class="muted">No event photographs uploaded yet. Upload photos in the Photo Upload section to embed them here.</p>';
        } else {
            $photoHtml = '<table class="rpt-photo-grid"><tr>';
            foreach ($photos as $idx => $ph) {
                if ($idx > 0 && $idx % 2 === 0) {
                    $photoHtml .= '</tr><tr>';
                }
                $rel = ltrim((string) $ph['file_path'], '/');
                $abs = is_file(FCPATH . $rel) ? FCPATH . $rel : (is_file(ROOTPATH . $rel) ? ROOTPATH . $rel : null);
                $src = $abs ? ('data:' . ($ph['mime_type'] ?: 'image/jpeg') . ';base64,' . base64_encode((string) file_get_contents($abs))) : base_url($rel);
                $photoHtml .= '<td><div class="rpt-photo-card"><img src="' . $src . '" alt="' . esc($ph['title']) . '"><div class="rpt-photo-cap"><strong>' . esc($ph['title']) . '</strong>' . (! empty($ph['caption']) ? ' — ' . esc($ph['caption']) : '') . '</div></div></td>';
            }
            if (count($photos) % 2 === 1) {
                $photoHtml .= '<td></td>';
            }
            $photoHtml .= '</tr></table>';
            $tokens['{{event_photos_gallery}}'] = $photoHtml;
        }

        // Uploaded Supporting Documents & Annexures (embeds full document contents/pages directly inside the report)
        $tokens['{{supporting_documents}}'] = $documents === []
            ? '<p class="muted">No supporting documents uploaded yet. Upload circulars, attendance sheets, or PDFs in the Document Upload section to embed them directly inside the report.</p>'
            : $this->renderEmbeddedDocuments($documents);

        // Compile markdown-style headings (`## Heading`) + token substitution cleanly
        $headerHtml = strtr((string) ($format['header_html'] ?? ''), $tokens);
        $footerHtml = strtr((string) ($format['footer_html'] ?? ''), $tokens);
        $rawBody    = (string) ($format['body_template'] ?? '');

        // Ensure complete multi-page report when user includes all sections or format omits uploaded photos/docs
        if ($photos !== [] && ! str_contains($rawBody, '{{event_photos_gallery}}')) {
            $rawBody .= "\n\n## Event Photographs\n{{event_photos_gallery}}";
        }
        if ($documents !== [] && ! str_contains($rawBody, '{{supporting_documents}}')) {
            $rawBody .= "\n\n## Supporting Documents & Annexures\n{{supporting_documents}}";
        }

        $linesHtml = [];
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $rawBody)) as $line) {
            $trim = trim($line);
            if (preg_match('/^###\s+(.+)$/', $trim, $m)) {
                $linesHtml[] = '<h4>' . esc($m[1]) . '</h4>';
            } elseif (preg_match('/^##\s+(.+)$/', $trim, $m)) {
                $linesHtml[] = '<h3>' . esc($m[1]) . '</h3>';
            } elseif (preg_match('/^#\s+(.+)$/', $trim, $m)) {
                $linesHtml[] = '<h2>' . esc($m[1]) . '</h2>';
            } elseif ($trim === '') {
                $linesHtml[] = '';
            } elseif (preg_match('/^\{\{[a-z0-9_]+\}\}$/', $trim)) {
                $linesHtml[] = strtr($trim, $tokens);
            } else {
                $linesHtml[] = '<p>' . strtr(esc($trim), $tokens) . '</p>';
            }
        }

        $bodyHtml = implode("\n", $linesHtml);

        return [
            'ok'          => true,
            'event'       => $event,
            'format'      => $format,
            'header_html' => $headerHtml,
            'body_html'   => $bodyHtml,
            'footer_html' => $footerHtml,
        ];
    }

    private function renderTable(array $headers, array $rows): string
    {
        $html = '<table class="rpt-table"><thead><tr>';
        foreach ($headers as $h) {
            $html .= '<th>' . esc((string) $h) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($row as $cell) {
                $val   = (string) $cell;
                $safe  = str_starts_with($val, '<strong>') ? $val : esc($val);
                $html .= '<td>' . $safe . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';
        return $html;
    }

    /**
     * Embeds each uploaded supporting document's actual pages/contents directly inside the report.
     * Supports PDF (all pages rendered as high-res page images), DOCX, CSV/TSV tables, TXT/MD/HTML, and images.
     */
    private function renderEmbeddedDocuments(array $documents): string
    {
        $out = '';
        foreach ($documents as $idx => $d) {
            $rel = ltrim((string) ($d['file_path'] ?? ''), '/');
            $abs = is_file(FCPATH . $rel) ? FCPATH . $rel : (is_file(ROOTPATH . $rel) ? ROOTPATH . $rel : null);
            $ext = strtolower(pathinfo((string) ($d['original_name'] ?? $rel), PATHINFO_EXTENSION));
            $num = $idx + 1;

            $metaLine = esc((string) $d['original_name']) . ' · ' . ((int) ($d['file_size_kb'] ?? 0)) . ' KB';
            if (! empty($d['caption'])) {
                $metaLine .= ' · ' . esc((string) $d['caption']);
            }
            $out .= '<div class="rpt-doc-wrap">'
                . '<h4>Annexure ' . $num . ': ' . esc((string) $d['title']) . ' <span style="font-weight:normal;font-size:0.85em;color:#475569;">(' . $metaLine . ')</span></h4>';

            if (! $abs || ! is_file($abs)) {
                $out .= '<p class="muted">Document file could not be located on disk.</p></div>';
                continue;
            }

            if ($ext === 'pdf') {
                $pageImgs = $this->renderPdfPagesToPngs($abs, (int) ($d['id'] ?? $num));
                if ($pageImgs !== []) {
                    $totalPages = count($pageImgs);
                    foreach ($pageImgs as $pIdx => $pngPath) {
                        $src  = 'data:image/png;base64,' . base64_encode((string) file_get_contents($pngPath));
                        $out .= '<div class="rpt-doc-page">'
                            . '<img src="' . $src . '" alt="' . esc((string) $d['title']) . ' Page ' . ($pIdx + 1) . '">'
                            . '<div class="rpt-doc-page-lbl">Annexure ' . $num . ' (' . esc((string) $d['title']) . ') — Page ' . ($pIdx + 1) . ' of ' . $totalPages . '</div>'
                            . '</div>';
                    }
                } else {
                    $out .= '<div class="rpt-doc-box">PDF Document Attached: ' . esc((string) $d['original_name']) . '</div>';
                }
            } elseif (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                $src  = 'data:' . ($d['mime_type'] ?: 'image/jpeg') . ';base64,' . base64_encode((string) file_get_contents($abs));
                $out .= '<div class="rpt-doc-page"><img src="' . $src . '" alt="' . esc((string) $d['title']) . '"></div>';
            } elseif ($ext === 'csv' || $ext === 'tsv') {
                $h = @fopen($abs, 'r');
                if ($h) {
                    $first = fgets($h) ?: '';
                    $delim = (substr_count($first, "\t") > substr_count($first, ',')) ? "\t" : ',';
                    rewind($h);
                    $headers = null;
                    $rows    = [];
                    while (($row = fgetcsv($h, 0, $delim)) !== false && count($rows) < 250) {
                        if ($headers === null) {
                            $headers = array_map('strval', $row);
                        } else {
                            $rows[] = array_map('strval', $row);
                        }
                    }
                    fclose($h);
                    if ($headers !== null) {
                        $out .= $this->renderTable($headers, $rows);
                    }
                }
            } elseif ($ext === 'docx' && class_exists(\ZipArchive::class)) {
                $txt = '';
                $zip = new \ZipArchive();
                if ($zip->open($abs) === true) {
                    $xml = (string) $zip->getFromName('word/document.xml');
                    $zip->close();
                    if ($xml !== '') {
                        $xml = str_replace(['</w:p>', '</w:tr>', '<w:br/>'], ["\n", "\n", "\n"], $xml);
                        $txt = trim(html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8'));
                    }
                }
                $out .= '<div class="rpt-doc-box">' . nl2br(esc($txt !== '' ? $txt : 'Empty Word document.')) . '</div>';
            } elseif ($ext === 'doc' && is_executable('/usr/bin/textutil')) {
                $cmd = '/usr/bin/textutil -convert txt -stdout ' . escapeshellarg($abs) . ' 2>/dev/null';
                $txt = trim((string) @shell_exec($cmd));
                $out .= '<div class="rpt-doc-box">' . nl2br(esc($txt !== '' ? $txt : 'Binary Word document attached: ' . $d['original_name'])) . '</div>';
            } elseif (in_array($ext, ['html', 'htm'], true)) {
                $raw = (string) file_get_contents($abs);
                $raw = preg_replace('/<(script|style)[^>]*>.*?<\/\1>/is', '', $raw) ?? $raw;
                $raw = preg_replace('/<(h[1-6]|p|li|tr|div|br)[^>]*>/i', "\n", $raw) ?? $raw;
                $txt = trim(html_entity_decode(strip_tags($raw), ENT_QUOTES, 'UTF-8'));
                $out .= '<div class="rpt-doc-box">' . nl2br(esc($txt)) . '</div>';
            } else {
                $txt = trim((string) @file_get_contents($abs));
                $out .= '<div class="rpt-doc-box">' . nl2br(esc(mb_strimwidth($txt, 0, 20000, "\n...[truncated]"))) . '</div>';
            }

            $out .= '</div>';
        }
        return $out;
    }

    /**
     * Converts every page of an uploaded PDF to crisp cached PNG images using macOS PDFKit JXA / sips fallback.
     *
     * @return list<string>
     */
    private function renderPdfPagesToPngs(string $pdfPath, int $mediaId): array
    {
        $mtime    = @filemtime($pdfPath) ?: 0;
        $cacheDir = rtrim(WRITEPATH, '/\\') . '/cache/report_docs/' . $mediaId . '_' . $mtime;
        if (is_dir($cacheDir)) {
            $existing = glob($cacheDir . '/page_*.png') ?: [];
            if ($existing !== []) {
                sort($existing);
                return $existing;
            }
        } else {
            @mkdir($cacheDir, 0775, true);
        }

        if (is_executable('/usr/bin/pdftoppm')) {
            $prefix = $cacheDir . '/page';
            @exec('/usr/bin/pdftoppm -png -r 150 -f 1 -l 20 ' . escapeshellarg($pdfPath) . ' ' . escapeshellarg($prefix) . ' >/dev/null 2>&1');
            $popPages = glob($cacheDir . '/page-*.png') ?: [];
            foreach ($popPages as $idx => $pp) {
                $target = sprintf('%s/page_%03d.png', $cacheDir, $idx + 1);
                if ($pp !== $target) {
                    @rename($pp, $target);
                }
            }
        } elseif (is_executable('/usr/bin/osascript')) {
            $jxa = 'ObjC.import("PDFKit"); ObjC.import("AppKit");'
                . 'var doc = $.PDFDocument.alloc.initWithURL($.NSURL.fileURLWithPath(' . json_encode($pdfPath) . '));'
                . 'if (doc) {'
                . '  var n = Math.min(20, doc.pageCount);'
                . '  for (var i = 0; i < n; i++) {'
                . '    var p = doc.pageAtIndex(i);'
                . '    var b = p.boundsForBox($.kPDFDisplayBoxMediaBox);'
                . '    var w = Math.max(600, Math.round(b.size.width * 2));'
                . '    var h = Math.max(800, Math.round(b.size.height * 2));'
                . '    var img = p.thumbnailOfSizeForBox($.NSMakeSize(w, h), $.kPDFDisplayBoxMediaBox);'
                . '    var tiff = img.TIFFRepresentation;'
                . '    var rep = $.NSBitmapImageRep.imageRepWithData(tiff);'
                . '    var png = rep.representationUsingTypeProperties($.NSBitmapImageFileTypePNG, $({}));'
                . '    var pad = ("000" + (i + 1)).slice(-3);'
                . '    png.writeToFileAtomically(' . json_encode($cacheDir . '/page_') . ' + pad + ".png", true);'
                . '  }'
                . '}';
            @exec('/usr/bin/osascript -l JavaScript -e ' . escapeshellarg($jxa) . ' >/dev/null 2>&1');
        }

        $pages = glob($cacheDir . '/page_*.png') ?: [];
        if ($pages === [] && is_executable('/usr/bin/sips')) {
            $outFirst = $cacheDir . '/page_001.png';
            @exec('/usr/bin/sips -s format png ' . escapeshellarg($pdfPath) . ' --out ' . escapeshellarg($outFirst) . ' >/dev/null 2>&1');
            if (is_file($outFirst)) {
                $pages = [$outFirst];
            }
        }

        sort($pages);
        return $pages;
    }
}

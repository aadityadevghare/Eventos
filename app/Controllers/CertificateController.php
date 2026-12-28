<?php

namespace App\Controllers;

use App\Models\CertificateModel;
use App\Models\EventModel;
use App\Models\RegistrationModel;
use App\Models\ResultModel;
use App\Services\FileUploadService;
use App\Services\QrAndPdfService;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

class CertificateController extends BaseController
{
    protected CertificateModel $certificateModel;
    protected EventModel $eventModel;
    protected RegistrationModel $registrationModel;
    protected ResultModel $resultModel;

    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);
        $this->certificateModel  = new CertificateModel($this->db);
        $this->eventModel        = new EventModel($this->db);
        $this->registrationModel = new RegistrationModel($this->db);
        $this->resultModel       = new ResultModel($this->db);
    }

    public function index(): string
    {
        $events           = $this->eventModel->getAllActiveEvents();
        $eventId          = (int) ($this->request->getGet('event_id') ?: ($events[0]['id'] ?? 0));
        $activeEvent      = $eventId > 0 ? $this->eventModel->find($eventId) : null;
        $templates        = $this->certificateModel->getTemplatesOrdered();
        $activeTemplate   = $this->resolveActiveTemplate($templates);
        $roster           = $this->certificateModel->getRosterByEvent($eventId);
        $certificates     = $this->certificateModel->getByEvent($eventId);
        $schemaFields     = $this->certificateModel->deriveSchemaFieldsFromTemplate($activeTemplate);
        $layoutConfig     = \App\Models\CertificateModel::resolveLayoutConfig($activeTemplate);
        $rosterColumns    = $this->certificateModel->resolveRosterColumns($activeTemplate, $roster);
        $mailDraft        = $this->certificateModel->getMailDraftForEvent($eventId, (string) ($activeEvent['title'] ?? 'OUTPLAY Event'));
        $resultsPublished = $eventId > 0 && $this->resultModel->getRawPublishedByEvent($eventId) !== [];
        $emailStatus      = $this->notifier->getEmailStatus();

        $summary = [
            'roster'           => count($roster),
            'generated'        => count($certificates),
            'pending_approval' => 0,
            'approved'         => 0,
            'portal_sent'      => 0,
            'email_sent'       => 0,
        ];
        foreach ($certificates as $c) {
            if (($c['approval_status'] ?? 'approved') === 'pending_approval') {
                $summary['pending_approval']++;
            } else {
                $summary['approved']++;
            }
            if ((int) ($c['dispatched_to_portal'] ?? 1) === 1 && ($c['approval_status'] ?? 'approved') === 'approved') {
                $summary['portal_sent']++;
            }
            if (($c['email_status'] ?? '') === 'sent') {
                $summary['email_sent']++;
            }
        }

        return $this->appTemplate('certificates/index', [
            'pageTitle'        => 'Certificate Design, Roster & Mail Dispatch Studio',
            'pageSubtitle'     => 'Design certificates with your background & text, auto-derive CSV headings, generate, approve, and dispatch to web logins & personal emails',
            'events'           => $events,
            'activeEventId'    => $eventId,
            'activeEvent'      => $activeEvent,
            'templates'        => $templates,
            'activeTemplate'   => $activeTemplate,
            'schemaFields'     => $schemaFields,
            'layoutConfig'     => $layoutConfig,
            'rosterColumns'    => $rosterColumns,
            'roster'           => $roster,
            'certificates'     => $certificates,
            'mailDraft'        => $mailDraft,
            'resultsPublished' => $resultsPublished,
            'emailStatus'      => $emailStatus,
            'summary'          => $summary,
        ]);
    }

    // =========================================================================
    // SECTION 1: FINAL CERTIFICATE DESIGN STUDIO (BG IMAGE + TEXT + SCHEMA)
    // =========================================================================
    public function storeTemplate()
    {
        $title   = trim((string) $this->request->getPost('title'));
        $eventId = $this->request->getPost('event_id') ? (int) $this->request->getPost('event_id') : 0;
        if ($title === '') {
            return redirect()->back()->with('error', 'Design title is required.');
        }

        $uploadSvc   = new FileUploadService($this->db);
        $bgPath      = null;
        $uploadError = null;
        $bgFile      = $this->request->getFile('background');
        if ($bgFile && $bgFile->getError() !== UPLOAD_ERR_NO_FILE) {
            if (! $bgFile->isValid() || $bgFile->hasMoved()) {
                $uploadError = 'Background upload error: ' . $bgFile->getErrorString();
            } else {
                $up = $uploadSvc->storePublic($bgFile, 'templates', ['png', 'jpg', 'jpeg', 'webp'], 51200);
                if ($up['ok']) {
                    $bgPath = $up['relative_path'];
                } else {
                    $uploadError = (string) ($up['error'] ?? 'Could not save background image.');
                }
            }
        }
        if ($uploadError !== null) {
            return redirect()->back()->withInput()->with('error', $uploadError);
        }

        $headerText = trim((string) $this->request->getPost('header_text'));
        $bodyTpl    = trim((string) ($this->request->getPost('body_template') ?: 'This is to proudly certify that {{holder_name}} representing {{college_name}} participated in {{event_name}} and achieved {{achievement_title}}.'));

        $txtFile = $this->request->getFile('body_txt_file');
        if ($txtFile && $txtFile->isValid() && ! $txtFile->hasMoved()) {
            $txtContent = trim((string) @file_get_contents($txtFile->getTempName()));
            if ($txtContent !== '') {
                $bodyTpl = $txtContent;
            }
        }

        $schemaFields = $this->buildSchemaFieldsFromPostOrTemplate(
            (string) $this->request->getPost('custom_headings'),
            ['header_text' => $headerText, 'body_template' => $bodyTpl]
        );

        $rawLayout = json_decode((string) $this->request->getPost('layout_config_json'), true);
        $layoutCfg = is_array($rawLayout)
            ? \App\Models\CertificateModel::sanitizeLayoutConfig($rawLayout, $bgPath !== null)
            : \App\Models\CertificateModel::defaultLayoutConfig($bgPath !== null);

        $now = date('Y-m-d H:i:s');
        $tplId = $this->certificateModel->insertTemplate([
            'event_id'           => $eventId > 0 ? $eventId : null,
            'title'              => $title,
            'category'           => (string) ($this->request->getPost('category') ?: 'participation'),
            'background_path'    => $bgPath,
            'logo_path'          => null,
            'signature_path'     => null,
            'signatory_name'     => trim((string) $this->request->getPost('signatory_name')),
            'signatory_title'    => trim((string) $this->request->getPost('signatory_title')),
            'header_text'        => $headerText,
            'body_template'      => $bodyTpl,
            'schema_fields_json' => json_encode($schemaFields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'layout_config_json' => json_encode($layoutCfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'primary_color'      => trim((string) ($this->request->getPost('primary_color') ?: '#0f172a')),
            'accent_color'       => trim((string) ($this->request->getPost('accent_color') ?: '#2563eb')),
            'is_default'         => 1,
            'created_by'         => $this->currentUserId(),
            'created_at'         => $now,
            'updated_at'         => $now,
        ]);
        $this->certificateModel->setDefaultTemplate($tplId);

        $this->audit->log('certificate_template.create', 'certificates', 'Created certificate design: ' . $title);
        return redirect()->to($eventId > 0 ? $this->studioUrl($eventId, 'design') : base_url('certificates?tab=design'))
            ->with('success', 'Final certificate design saved and CSV headings updated automatically.');
    }

    public function updateTemplate(int $templateId)
    {
        $existing = $this->certificateModel->findTemplate($templateId);
        $eventId  = $this->request->getPost('event_id') ? (int) $this->request->getPost('event_id') : 0;
        if (! $existing) {
            return redirect()->back()->with('error', 'Certificate template not found.');
        }

        $title     = trim((string) $this->request->getPost('title')) ?: (string) $existing['title'];
        $uploadSvc = new FileUploadService($this->db);

        $hadBg       = ! empty($existing['background_path']);
        $bgPath      = $existing['background_path'];
        $uploadError = null;
        if (! empty($this->request->getPost('remove_background'))) {
            $bgPath = null;
        }
        $bgFile = $this->request->getFile('background');
        if ($bgFile && $bgFile->getError() !== UPLOAD_ERR_NO_FILE) {
            if (! $bgFile->isValid() || $bgFile->hasMoved()) {
                $uploadError = 'Background image upload failed: ' . $bgFile->getErrorString();
            } else {
                $up = $uploadSvc->storePublic($bgFile, 'templates', ['png', 'jpg', 'jpeg', 'webp'], 51200);
                if ($up['ok']) {
                    $bgPath = $up['relative_path'];
                } else {
                    $uploadError = (string) ($up['error'] ?? 'Could not store background image.');
                }
            }
        }
        if ($uploadError !== null) {
            return redirect()->to($eventId > 0 ? $this->studioUrl($eventId, 'design') : base_url('certificates?tab=design'))
                ->with('error', $uploadError);
        }
        if ($hadBg && $bgPath !== $existing['background_path']) {
            $uploadSvc->deletePublic((string) $existing['background_path']);
        }
        $hasBgNow = ! empty($bgPath);

        $headerText = trim((string) $this->request->getPost('header_text'));
        $bodyTpl    = trim((string) ($this->request->getPost('body_template') ?: $existing['body_template']));
        $txtFile    = $this->request->getFile('body_txt_file');
        if ($txtFile && $txtFile->isValid() && ! $txtFile->hasMoved()) {
            $txtContent = trim((string) @file_get_contents($txtFile->getTempName()));
            if ($txtContent !== '') {
                $bodyTpl = $txtContent;
            }
        }

        $schemaFields = $this->buildSchemaFieldsFromPostOrTemplate(
            (string) $this->request->getPost('custom_headings'),
            ['header_text' => $headerText, 'body_template' => $bodyTpl]
        );

        $rawLayout = json_decode((string) $this->request->getPost('layout_config_json'), true);
        if (! $hadBg && $hasBgNow) {
            // First-time background upload: auto-switch off duplicate fixed headers/signatures
            $layoutCfg = \App\Models\CertificateModel::defaultLayoutConfig(true);
            if (is_array($rawLayout) && isset($rawLayout['body_box'])) {
                $layoutCfg['body_box'] = \App\Models\CertificateModel::sanitizeLayoutConfig($rawLayout, true)['body_box'];
            }
        } elseif (is_array($rawLayout)) {
            $layoutCfg = \App\Models\CertificateModel::sanitizeLayoutConfig($rawLayout, $hasBgNow);
        } else {
            $layoutCfg = \App\Models\CertificateModel::resolveLayoutConfig(array_merge($existing, ['background_path' => $bgPath]));
        }

        $this->certificateModel->updateTemplate($templateId, [
            'title'              => $title,
            'category'           => (string) ($this->request->getPost('category') ?: $existing['category']),
            'background_path'    => $bgPath,
            'signatory_name'     => trim((string) $this->request->getPost('signatory_name')),
            'signatory_title'    => trim((string) $this->request->getPost('signatory_title')),
            'header_text'        => $headerText,
            'body_template'      => $bodyTpl,
            'schema_fields_json' => json_encode($schemaFields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'layout_config_json' => json_encode($layoutCfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'primary_color'      => trim((string) ($this->request->getPost('primary_color') ?: $existing['primary_color'])),
            'accent_color'       => trim((string) ($this->request->getPost('accent_color') ?: $existing['accent_color'])),
            'updated_at'         => date('Y-m-d H:i:s'),
        ]);

        if (! empty($this->request->getPost('set_default'))) {
            $this->certificateModel->setDefaultTemplate($templateId);
        }

        $this->audit->log('certificate_template.update', 'certificates', 'Updated final certificate design #' . $templateId);
        $nextTab = in_array((string) $this->request->getPost('next_tab'), ['design', 'roster', 'mail', 'dispatch'], true)
            ? (string) $this->request->getPost('next_tab')
            : 'design';

        return redirect()->to($eventId > 0 ? $this->studioUrl($eventId, $nextTab) : base_url('certificates?tab=' . $nextTab))
            ->with('success', 'Final certificate design, background & typography saved cleanly.');
    }

    public function regenerateDraftPdfs(int $eventId)
    {
        $event = $this->eventModel->find($eventId);
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }

        @set_time_limit(0);
        $templates = $this->certificateModel->getTemplatesOrdered();
        $activeTpl = $this->resolveActiveTemplate($templates);
        $tplId     = $this->request->getPost('template_id') ? (int) $this->request->getPost('template_id') : ($activeTpl ? (int) $activeTpl['id'] : null);
        $template  = $tplId ? ($this->certificateModel->findTemplate($tplId) ?? []) : [];

        $certs   = $this->certificateModel->getByEvent($eventId);
        $qrSvc   = new QrAndPdfService();
        $updated = 0;

        foreach ($certs as $cert) {
            if (($cert['status'] ?? 'valid') !== 'valid') {
                continue;
            }
            $cert['template_id'] = $tplId;
            $pdfRel = $this->renderAndArchivePdf($cert, $template, $qrSvc);
            if ($pdfRel !== null) {
                $this->certificateModel->update((int) $cert['id'], [
                    'template_id' => $tplId,
                    'pdf_path'    => $pdfRel,
                    'updated_at'  => date('Y-m-d H:i:s'),
                ]);
                $updated++;
            }
        }

        $this->audit->log('certificates.regenerate_pdfs', 'certificates', "Regenerated {$updated} certificate PDFs with active design #{$tplId} for event #{$eventId}");
        return redirect()->to($this->studioUrl($eventId, 'dispatch'))
            ->with($updated > 0 ? 'success' : 'info', "Refreshed {$updated} certificate PDF(s) with your latest background & typography design.");
    }

    public function setDefaultTemplate(int $templateId)
    {
        $tpl     = $this->certificateModel->findTemplate($templateId);
        $eventId = $this->request->getPost('event_id') ? (int) $this->request->getPost('event_id') : 0;
        if (! $tpl) {
            return redirect()->back()->with('error', 'Template not found.');
        }
        $this->certificateModel->setDefaultTemplate($templateId);
        return redirect()->to($eventId > 0 ? $this->studioUrl($eventId, 'design') : base_url('certificates?tab=design'))
            ->with('success', 'Set "' . $tpl['title'] . '" as the active certificate design.');
    }

    public function saveRosterHeadings(int $eventId)
    {
        $raw       = trim((string) $this->request->getPost('headings_list'));
        $templates = $this->certificateModel->getTemplatesOrdered();
        $activeTpl = $this->resolveActiveTemplate($templates);

        if ($activeTpl) {
            $fields = $this->buildSchemaFieldsFromPostOrTemplate($raw, $activeTpl);
            $this->certificateModel->updateTemplate((int) $activeTpl['id'], [
                'schema_fields_json' => json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at'         => date('Y-m-d H:i:s'),
            ]);
        }

        return redirect()->to($this->studioUrl($eventId, 'roster'))
            ->with('success', 'Updated certificate CSV headings.');
    }

    // =========================================================================
    // SECTION 2: PARTICIPANT DATA ROSTER (UNLIMITED STREAMING CSV + SYNC)
    // =========================================================================
    public function syncRoster(int $eventId)
    {
        $event = $this->eventModel->find($eventId);
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }

        $regs      = $this->registrationModel->getApprovedForCertificateGeneration($eventId);
        $published = $this->resultModel->getRawPublishedByEvent($eventId);
        $awardByTeam = [];
        $awardByUser = [];
        foreach ($published as $pr) {
            if (! empty($pr['team_id'])) {
                $awardByTeam[(int) $pr['team_id']] = $pr['award_category'];
            }
            $awardByUser[(int) $pr['user_id']] = $pr['award_category'];
        }

        $synced = 0;
        foreach ($regs as $r) {
            $uid      = (int) $r['user_id'];
            $tid      = ! empty($r['team_id']) ? (int) $r['team_id'] : null;
            $rawAward = ($tid && isset($awardByTeam[$tid])) ? $awardByTeam[$tid] : ($awardByUser[$uid] ?? 'participation');
            [$cat, $ach] = $this->mapAwardCategory($rawAward);

            $email = strtolower(trim((string) ($r['holder_email'] ?? '')));
            if ($email === '') {
                continue;
            }

            $customFields = [
                'holder_name'       => (string) $r['holder_name'],
                'email'             => $email,
                'college_name'      => (string) ($r['college_name'] ?? 'Institution'),
                'team_name'         => (string) ($r['team_name'] ?? ''),
                'category'          => $cat,
                'achievement_title' => $ach,
            ];

            $this->certificateModel->upsertRosterParticipant([
                'event_id'          => $eventId,
                'user_id'           => $uid,
                'registration_id'   => (int) $r['id'],
                'full_name'         => (string) $r['holder_name'],
                'email'             => $email,
                'college_name'      => (string) ($r['college_name'] ?? 'Institution'),
                'team_name'         => (string) ($r['team_name'] ?? ''),
                'category'          => $cat,
                'achievement_title' => $ach,
                'custom_fields'     => $customFields,
                'source'            => 'registration',
                'created_by'        => $this->currentUserId(),
            ]);
            $synced++;
        }

        $this->audit->log('certificates.roster_sync', 'certificates', "Synced {$synced} login participants into certificate roster for event #{$eventId}");
        $msg = $synced > 0
            ? "Synced {$synced} registered & login-linked participant(s) with personal emails into the certificate roster."
            : 'No approved event registrations found to sync yet. Upload a CSV or add participants manually below.';

        return redirect()->to($this->studioUrl($eventId, 'roster'))->with($synced > 0 ? 'success' : 'warning', $msg);
    }

    public function importRoster(int $eventId)
    {
        $event = $this->eventModel->find($eventId);
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }

        @set_time_limit(0);
        @ini_set('memory_limit', '512M');

        $templates      = $this->certificateModel->getTemplatesOrdered();
        $activeTemplate = $this->resolveActiveTemplate($templates);
        $designFields   = $this->certificateModel->deriveSchemaFieldsFromTemplate($activeTemplate);

        $csvFile  = $this->request->getFile('roster_csv');
        $bulkText = trim((string) $this->request->getPost('bulk_text'));

        $lineSource = null;
        $sourceType = 'manual';
        $handle     = null;

        if ($csvFile && $csvFile->getError() === UPLOAD_ERR_OK && ! $csvFile->hasMoved()) {
            $ext = strtolower($csvFile->getClientExtension() ?: pathinfo($csvFile->getName(), PATHINFO_EXTENSION));
            if ($ext !== '' && ! in_array($ext, ['csv', 'txt', 'tsv'], true)) {
                return redirect()->to($this->studioUrl($eventId, 'roster'))->with('error', 'Please upload a valid .csv, .tsv, or .txt file.');
            }
            $handle     = @fopen($csvFile->getTempName(), 'rb');
            $sourceType = 'csv_upload';
        } elseif ($bulkText !== '') {
            $handle = @fopen('php://temp', 'r+b');
            if ($handle !== false) {
                fwrite($handle, $bulkText);
                rewind($handle);
            }
        }

        if ($handle === false || $handle === null) {
            return redirect()->to($this->studioUrl($eventId, 'roster'))->with('error', 'Upload any CSV file (no size cap) or paste participant rows before importing.');
        }

        // Read first non-empty row to auto-detect whether CSV provides its own headings
        $firstRow = null;
        $delimiter = ',';
        while (($raw = fgets($handle)) !== false) {
            $raw = ltrim($raw, "\xEF\xBB\xBF");
            if (trim($raw) === '') {
                continue;
            }
            if (str_contains($raw, "\t") && ! str_contains($raw, ',')) {
                $delimiter = "\t";
            } elseif (str_contains($raw, '|') && ! str_contains($raw, ',')) {
                $delimiter = '|';
            }
            $parsed = str_getcsv($raw, $delimiter);
            if (count(array_filter($parsed, static fn ($v) => trim((string) $v) !== '')) > 0) {
                $firstRow = $parsed;
                break;
            }
        }

        if ($firstRow === null) {
            fclose($handle);
            return redirect()->to($this->studioUrl($eventId, 'roster'))->with('error', 'The uploaded CSV file appears empty.');
        }

        $firstRowHasEmailValue = false;
        foreach ($firstRow as $cell) {
            if (filter_var(trim((string) $cell), FILTER_VALIDATE_EMAIL)) {
                $firstRowHasEmailValue = true;
                break;
            }
        }

        $columnHeaders = [];
        $dataQueue     = [];

        if (! $firstRowHasEmailValue) {
            // Treat row 1 directly as the CSV's own headings!
            foreach ($firstRow as $idx => $rawH) {
                $label = trim((string) $rawH) ?: ('Column ' . ($idx + 1));
                $key   = \App\Models\CertificateModel::normalizeFieldKey($label) ?: ('col_' . ($idx + 1));
                $columnHeaders[$idx] = ['key' => $key, 'label' => $label];
            }
        } else {
            // Headerless rows: derive headings directly from the Step 1 Certificate Design fields!
            foreach ($designFields as $idx => $df) {
                $columnHeaders[$idx] = $df;
            }
            $dataQueue[] = $firstRow;
        }

        $imported = 0;
        $skipped  = 0;

        $processRow = function (array $row) use (&$imported, &$skipped, $eventId, $sourceType, $columnHeaders): void {
            if (count(array_filter($row, static fn ($v) => trim((string) $v) !== '')) === 0) {
                return;
            }

            $assoc       = [];
            $email       = '';
            $name        = '';
            $college     = '';
            $team        = '';
            $rawCategory = '';
            $rawAch      = '';

            foreach ($row as $idx => $val) {
                $cleanVal = trim((string) $val);
                $hdr      = $columnHeaders[$idx] ?? ['key' => 'col_' . ($idx + 1), 'label' => 'Column ' . ($idx + 1)];
                $k        = $this->canonicalAliasKey($hdr['key']);
                $assoc[$hdr['key']] = $cleanVal;
                if ($k !== $hdr['key']) {
                    $assoc[$k] = $cleanVal;
                }

                if ($email === '' && ($k === 'email' || filter_var($cleanVal, FILTER_VALIDATE_EMAIL))) {
                    if (filter_var($cleanVal, FILTER_VALIDATE_EMAIL)) {
                        $email = strtolower($cleanVal);
                    }
                } elseif ($name === '' && $k === 'holder_name') {
                    $name = $cleanVal;
                } elseif ($college === '' && $k === 'college_name') {
                    $college = $cleanVal;
                } elseif ($team === '' && $k === 'team_name') {
                    $team = $cleanVal;
                } elseif ($rawCategory === '' && $k === 'category') {
                    $rawCategory = $cleanVal;
                } elseif ($rawAch === '' && $k === 'achievement_title') {
                    $rawAch = $cleanVal;
                }
            }

            if ($name === '') {
                foreach ($assoc as $k => $v) {
                    if ($v !== '' && ! filter_var($v, FILTER_VALIDATE_EMAIL)) {
                        $name = $v;
                        break;
                    }
                }
            }

            if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $skipped++;
                return;
            }

            $assoc['holder_name'] = $name;
            $assoc['email']       = $email;
            [$cat, $defaultAch] = $this->normalizeRosterCategory($rawCategory !== '' ? $rawCategory : $rawAch);
            $ach = $rawAch !== '' ? $rawAch : $defaultAch;

            $this->certificateModel->upsertRosterParticipant([
                'event_id'          => $eventId,
                'full_name'         => $name,
                'email'             => $email,
                'college_name'      => $college,
                'team_name'         => $team,
                'category'          => $cat,
                'achievement_title' => $ach,
                'custom_fields'     => $assoc,
                'source'            => $sourceType,
                'created_by'        => $this->currentUserId(),
            ]);
            $imported++;
        };

        foreach ($dataQueue as $queued) {
            $processRow($queued);
        }
        while (($csvRow = fgetcsv($handle, 0, $delimiter)) !== false) {
            $processRow($csvRow);
        }
        fclose($handle);

        // Sync newly discovered CSV headings into active template schema if imported cleanly
        if ($imported > 0 && $activeTemplate && ! $firstRowHasEmailValue) {
            $merged = [];
            foreach ($designFields as $df) {
                $merged[$df['key']] = $df;
            }
            foreach ($columnHeaders as $ch) {
                $canon = $this->canonicalAliasKey($ch['key']);
                if (! isset($merged[$canon])) {
                    $merged[$canon] = ['key' => $canon, 'label' => $ch['label']];
                }
            }
            $this->certificateModel->updateTemplate((int) $activeTemplate['id'], [
                'schema_fields_json' => json_encode(array_values($merged), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        }

        $this->audit->log('certificates.roster_import', 'certificates', "Imported {$imported} participants (skipped {$skipped}) into event #{$eventId}");
        return redirect()->to($this->studioUrl($eventId, 'roster'))
            ->with($imported > 0 ? 'success' : 'warning', "Imported {$imported} participant record(s) from CSV headings" . ($skipped > 0 ? " ({$skipped} skipped due to missing name/email)." : '.'));
    }

    public function addRosterParticipant(int $eventId)
    {
        $event = $this->eventModel->find($eventId);
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }

        $custom = (array) $this->request->getPost('custom_fields');
        $name   = trim((string) ($this->request->getPost('full_name') ?: ($custom['holder_name'] ?? '')));
        $email  = strtolower(trim((string) ($this->request->getPost('email') ?: ($custom['email'] ?? ''))));
        if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect()->to($this->studioUrl($eventId, 'roster'))->with('error', 'Valid participant full name and personal email are required.');
        }

        $college = trim((string) ($this->request->getPost('college_name') ?: ($custom['college_name'] ?? '')));
        $team    = trim((string) ($this->request->getPost('team_name') ?: ($custom['team_name'] ?? '')));
        $rawCat  = (string) ($this->request->getPost('category') ?: ($custom['category'] ?? 'participation'));
        [$cat, $defaultAch] = $this->normalizeRosterCategory($rawCat);
        $ach = trim((string) ($this->request->getPost('achievement_title') ?: ($custom['achievement_title'] ?? ''))) ?: $defaultAch;

        $custom['holder_name']       = $name;
        $custom['email']             = $email;
        $custom['college_name']      = $college;
        $custom['team_name']         = $team;
        $custom['category']          = $cat;
        $custom['achievement_title'] = $ach;

        $this->certificateModel->upsertRosterParticipant([
            'event_id'          => $eventId,
            'full_name'         => $name,
            'email'             => $email,
            'college_name'      => $college,
            'team_name'         => $team,
            'category'          => $cat,
            'achievement_title' => $ach,
            'custom_fields'     => $custom,
            'source'            => 'manual',
            'created_by'        => $this->currentUserId(),
        ]);

        return redirect()->to($this->studioUrl($eventId, 'roster'))->with('success', "Added {$name} ({$email}) to the certificate roster.");
    }

    public function updateRosterParticipant(int $eventId, int $rosterId)
    {
        $custom = (array) $this->request->getPost('custom_fields');
        $name   = trim((string) ($this->request->getPost('full_name') ?: ($custom['holder_name'] ?? '')));
        $email  = strtolower(trim((string) ($this->request->getPost('email') ?: ($custom['email'] ?? ''))));
        if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect()->to($this->studioUrl($eventId, 'roster'))->with('error', 'Valid participant name and email are required.');
        }

        $college = trim((string) ($this->request->getPost('college_name') ?: ($custom['college_name'] ?? '')));
        $team    = trim((string) ($this->request->getPost('team_name') ?: ($custom['team_name'] ?? '')));
        $rawCat  = (string) ($this->request->getPost('category') ?: ($custom['category'] ?? 'participation'));
        [$cat, $defaultAch] = $this->normalizeRosterCategory($rawCat);
        $ach = trim((string) ($this->request->getPost('achievement_title') ?: ($custom['achievement_title'] ?? ''))) ?: $defaultAch;

        $custom['holder_name']       = $name;
        $custom['email']             = $email;
        $custom['college_name']      = $college;
        $custom['team_name']         = $team;
        $custom['category']          = $cat;
        $custom['achievement_title'] = $ach;

        $this->certificateModel->updateRosterParticipant($rosterId, $eventId, [
            'full_name'         => $name,
            'email'             => $email,
            'college_name'      => $college,
            'team_name'         => $team,
            'category'          => $cat,
            'achievement_title' => $ach,
            'custom_fields'     => $custom,
        ]);

        return redirect()->to($this->studioUrl($eventId, 'roster'))->with('success', 'Participant roster entry updated.');
    }

    public function deleteRosterParticipant(int $eventId, int $rosterId)
    {
        $this->certificateModel->deleteRosterParticipant($rosterId, $eventId);
        return redirect()->to($this->studioUrl($eventId, 'roster'))->with('success', 'Participant removed from certificate roster.');
    }

    public function downloadSampleCsv()
    {
        $templates      = $this->certificateModel->getTemplatesOrdered();
        $activeTemplate = $this->resolveActiveTemplate($templates);
        $schemaFields   = $this->certificateModel->deriveSchemaFieldsFromTemplate($activeTemplate);

        $headers = [];
        $sample1 = [];
        $sample2 = [];
        foreach ($schemaFields as $f) {
            $k = $f['key'];
            $headers[] = $k;
            $sample1[] = match ($k) {
                'holder_name'       => 'Aarav Sharma',
                'email'             => 'aarav.sharma@example.com',
                'college_name'      => 'Thakur Engineering College',
                'team_name'         => 'QuantumX',
                'category'          => 'first_place',
                'achievement_title' => 'First Place Winner (1st Rank)',
                default             => 'Sample ' . $f['label'],
            };
            $sample2[] = match ($k) {
                'holder_name'       => 'Diya Kulkarni',
                'email'             => 'diya.kulkarni@example.com',
                'college_name'      => 'VJTI Mumbai',
                'team_name'         => 'CodePulse',
                'category'          => 'participation',
                'achievement_title' => 'Active Event Participation',
                default             => 'Demo ' . $f['label'],
            };
        }

        $fp = fopen('php://temp', 'r+b');
        fputcsv($fp, $headers);
        fputcsv($fp, $sample1);
        fputcsv($fp, $sample2);
        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="certificate_participants_template.csv"')
            ->setBody((string) $csv);
    }

    // =========================================================================
    // SECTION 3: MAIL INFO (.TXT) DRAFT STUDIO
    // =========================================================================
    public function saveMailDraft(int $eventId)
    {
        $event = $this->eventModel->find($eventId);
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }

        $subject  = trim((string) $this->request->getPost('subject'));
        $bodyText = trim((string) $this->request->getPost('body_text'));
        if ($subject === '' || $bodyText === '') {
            return redirect()->to($this->studioUrl($eventId, 'mail'))->with('error', 'Both Mail Subject and Mail Info Text are required.');
        }

        $this->certificateModel->saveMailDraft($eventId, [
            'subject'        => $subject,
            'body_text'      => $bodyText,
            'attach_pdf'     => $this->request->getPost('attach_pdf') ? 1 : 0,
            'deliver_portal' => $this->request->getPost('deliver_portal') ? 1 : 0,
            'updated_by'     => $this->currentUserId(),
        ]);

        $this->audit->log('certificates.mail_draft_save', 'certificates', "Saved certificate email draft for event #{$eventId}");
        return redirect()->to($this->studioUrl($eventId, 'mail'))->with('success', 'Certificate mail info draft saved.');
    }

    public function exportMailDraftTxt(int $eventId)
    {
        $event = $this->eventModel->find($eventId);
        $title = (string) ($event['title'] ?? 'OUTPLAY Event');
        $draft = $this->certificateModel->getMailDraftForEvent($eventId, $title);

        $txt = "OUTPLAY CERTIFICATE MAIL INFO DRAFT\n"
            . "Event: {$title}\n"
            . "Attach PDF: " . (! empty($draft['attach_pdf']) ? 'Yes' : 'No') . "\n"
            . "Deliver to Participant Web Login: " . (! empty($draft['deliver_portal']) ? 'Yes' : 'No') . "\n"
            . str_repeat('=', 60) . "\n"
            . "SUBJECT:\n" . $draft['subject'] . "\n\n"
            . "MESSAGE BODY:\n" . $draft['body_text'] . "\n";

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="certificate_mail_draft_event_' . $eventId . '.txt"')
            ->setBody($txt);
    }

    // =========================================================================
    // SECTION 4: TWO-STAGE GENERATE -> APPROVE & SEND (WEB LOGIN + PERSONAL MAIL)
    // =========================================================================
    public function generateForEvent(int $eventId)
    {
        $event = $this->eventModel->find($eventId);
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }

        @set_time_limit(0);

        $templateId = $this->request->getPost('template_id') ? (int) $this->request->getPost('template_id') : null;
        if (! $templateId) {
            $tpl        = $this->certificateModel->getDefaultTemplate();
            $templateId = $tpl['id'] ?? null;
        }
        $template = $templateId ? ($this->certificateModel->findTemplate((int) $templateId) ?? []) : [];

        $mode              = (string) ($this->request->getPost('generation_mode') ?: 'immediate');
        $isPendingApproval = ($mode === 'pending_approval');

        $candidates = $this->collectGenerationCandidates($eventId);
        if ($candidates === []) {
            $redirectTo = $this->safeRedirectUrl($this->studioUrl($eventId, 'dispatch'));
            return redirect()->to($redirectTo)->with('warning', 'No participants found in roster or approved registrations. Upload CSV or sync participants first.');
        }

        $now                = date('Y-m-d H:i:s');
        $created            = 0;
        $winnerCount        = 0;
        $participationCount = 0;

        foreach ($candidates as $cand) {
            $uid   = $cand['user_id'];
            $email = $cand['email'];
            $cat   = $cand['category'];
            $ach   = $cand['achievement_title'];

            if ($this->certificateModel->certificateExistsForParticipant($eventId, $uid, $email, $cat)) {
                continue;
            }

            $certUid  = 'CERT-E' . $eventId . '-' . strtoupper(bin2hex(random_bytes(3)));
            $verToken = hash('sha256', $certUid . '|' . ($uid ?? 0) . '|' . $email . '|' . random_bytes(6));

            $rowPayload = [
                'certificate_uid'      => $certUid,
                'verification_token'   => $verToken,
                'event_id'             => $eventId,
                'template_id'          => $templateId,
                'user_id'              => $uid,
                'team_id'              => $cand['team_id'],
                'category'             => $cat,
                'holder_name'          => $cand['holder_name'],
                'recipient_email'      => $email !== '' ? $email : null,
                'team_name'            => $cand['team_name'],
                'college_name'         => $cand['college_name'] ?: 'Institution',
                'event_name'           => $event['title'],
                'achievement_title'    => $ach,
                'custom_fields_json'   => $cand['custom_fields_json'] ?? null,
                'status'               => 'valid',
                'approval_status'      => $isPendingApproval ? 'pending_approval' : 'approved',
                'approved_by'          => $isPendingApproval ? null : $this->currentUserId(),
                'approved_at'          => $isPendingApproval ? null : $now,
                'dispatched_to_portal' => $isPendingApproval ? 0 : 1,
                'dispatched_at'        => $isPendingApproval ? null : $now,
                'email_status'         => 'pending',
                'issued_by'            => $this->currentUserId(),
                'issued_at'            => $now,
                'created_at'           => $now,
                'updated_at'           => $now,
            ];

            $certId = (int) $this->certificateModel->insert($rowPayload, true);
            $rowPayload['id'] = $certId;

            $pdfRel = $this->renderAndArchivePdf($rowPayload, $template);
            if ($pdfRel !== null) {
                $this->certificateModel->update($certId, ['pdf_path' => $pdfRel]);
            }

            $created++;
            if ($cat === 'participation') {
                $participationCount++;
            } else {
                $winnerCount++;
            }

            if (! $isPendingApproval && $uid !== null && $uid > 0) {
                $this->notifier->send($uid, 'Certificate Issued: ' . $event['title'], "Your {$ach} certificate ({$certUid}) is ready for download.", 'certificate', $eventId, '/student/certificates');
            }
        }

        $redirectTo = $this->safeRedirectUrl($this->studioUrl($eventId, 'dispatch'));
        $this->audit->log('certificates.generate', 'certificates', "Generated {$created} certificates (mode={$mode}, {$winnerCount} winner, {$participationCount} participation) for event #{$eventId}");

        if ($created === 0) {
            return redirect()->to($redirectTo)->with('info', 'All participants already have generated certificates for their awarded categories.');
        }

        $msg = $isPendingApproval
            ? "Generated {$created} certificate draft(s) ({$winnerCount} winner, {$participationCount} participation) using your final design & CSV data. Review below and click Approve All & Send."
            : "Generated {$created} digital certificate(s) ({$winnerCount} winner, {$participationCount} participation) with QR verification IDs.";

        return redirect()->to($redirectTo)->with('success', $msg);
    }

    public function approveAndSend(int $eventId)
    {
        $event = $this->eventModel->find($eventId);
        if (! $event) {
            return redirect()->back()->with('error', 'Event not found.');
        }

        @set_time_limit(0);

        $postedSubject = trim((string) $this->request->getPost('subject'));
        $postedBody    = trim((string) $this->request->getPost('body_text'));
        if ($postedSubject !== '' && $postedBody !== '') {
            $this->certificateModel->saveMailDraft($eventId, [
                'subject'        => $postedSubject,
                'body_text'      => $postedBody,
                'attach_pdf'     => $this->request->getPost('attach_pdf') !== null ? ($this->request->getPost('attach_pdf') ? 1 : 0) : 1,
                'deliver_portal' => $this->request->getPost('deliver_portal') !== null ? ($this->request->getPost('deliver_portal') ? 1 : 0) : 1,
                'updated_by'     => $this->currentUserId(),
            ]);
        }

        $selectedIds = (array) $this->request->getPost('certificate_ids');
        $targets     = $this->certificateModel->getPendingForApproval($eventId, array_filter($selectedIds));
        if ($targets === []) {
            return redirect()->to($this->studioUrl($eventId, 'dispatch'))
                ->with('info', 'No pending or unsent valid certificates to approve & send for this event.');
        }

        $stats = $this->dispatchCertificates($event, $targets);

        $this->audit->log(
            'certificates.approve_send',
            'certificates',
            "Approved {$stats['approved']} certificates for event #{$eventId}; portal={$stats['portal_sent']}, email_sent={$stats['email_sent']}, email_failed={$stats['email_failed']}, smtp_unconfigured={$stats['not_configured']}"
        );

        $msg = "Approved {$stats['approved']} certificate(s), delivered {$stats['portal_sent']} to individual web logins, and sent {$stats['email_sent']} personal email(s) with PDF attachments.";
        $flashType = 'success';
        if ($stats['not_configured'] > 0 && $stats['email_sent'] === 0) {
            $msg .= ' Note: Emails were marked "SMTP Not Set" because SMTP is currently disabled (smtp_enabled = 0, missing Gmail/SMTP credentials). Configure SMTP in Super Admin -> Platform Settings or .env to deliver emails.';
            $flashType = 'warning';
        } elseif ($stats['email_failed'] > 0) {
            $msg .= " ({$stats['email_failed']} email(s) failed — inspect status badges below to retry.)";
            $flashType = 'warning';
        }

        return redirect()->to($this->studioUrl($eventId, 'dispatch'))->with($flashType, $msg);
    }

    public function approveAndSendOne(int $certId)
    {
        $cert = $this->certificateModel->find($certId);
        if (! $cert || $cert['status'] !== 'valid') {
            return redirect()->back()->with('error', 'Valid certificate not found.');
        }

        $event = $this->eventModel->find((int) $cert['event_id']);
        if (! $event) {
            return redirect()->back()->with('error', 'Parent event not found.');
        }

        $stats = $this->dispatchCertificates($event, [$cert]);
        $this->audit->log('certificates.approve_send_one', 'certificates', "Approved/dispatched certificate {$cert['certificate_uid']}");

        $statusMsg = $stats['email_sent'] > 0
            ? "Certificate {$cert['certificate_uid']} approved, delivered to web login, and emailed to {$cert['recipient_email']}."
            : "Certificate {$cert['certificate_uid']} approved and delivered to web login (email status: " . ($stats['not_configured'] > 0 ? 'SMTP not configured — enable SMTP in Platform Settings' : 'failed') . ').';

        return redirect()->to($this->studioUrl((int) $cert['event_id'], 'dispatch'))
            ->with($stats['email_sent'] > 0 ? 'success' : 'warning', $statusMsg);
    }

    public function revoke(int $certId)
    {
        $cert = $this->certificateModel->find($certId);
        if (! $cert) {
            return redirect()->back()->with('error', 'Certificate not found.');
        }

        $reason = trim((string) $this->request->getPost('reason')) ?: 'Revoked by authorized administrator';
        $now    = date('Y-m-d H:i:s');

        $this->certificateModel->revokeCertificate($certId, $this->currentUserId(), $reason, $now);

        $this->audit->log('certificate.revoke', 'certificates', "Revoked certificate {$cert['certificate_uid']}: {$reason}", 'certificates', $certId);
        return redirect()->to($this->safeRedirectUrl($this->studioUrl((int) $cert['event_id'], 'dispatch')))
            ->with('success', "Certificate {$cert['certificate_uid']} revoked.");
    }

    // =========================================================================
    // SECTION 5: PARTICIPANT WEB PORTAL & PDF DOWNLOAD / TEMPLATE PREVIEW
    // =========================================================================
    public function studentList(): string
    {
        $email = (string) ($this->session->get('auth_email') ?? '');
        $certs = $this->certificateModel->getForUser($this->currentUserId(), $email);

        return $this->appTemplate('student/certificates', [
            'pageTitle'    => 'My Certificates',
            'pageSubtitle' => 'View and download your official approved QR-verified PDF certificates',
            'certificates' => $certs,
        ]);
    }

    public function downloadPdf(int $certId)
    {
        $cert = $this->certificateModel->find($certId);
        if (! $cert) {
            return redirect()->back()->with('error', 'Certificate not found.');
        }

        $uid       = $this->currentUserId();
        $sessEmail = strtolower(trim((string) ($this->session->get('auth_email') ?? '')));
        $certEmail = strtolower(trim((string) ($cert['recipient_email'] ?? '')));
        $isStaff   = has_any_permission(['certificates.download', 'certificates.view', 'certificates.issue', 'certificates.revoke']);
        $isOwner   = ((int) ($cert['user_id'] ?? 0) === $uid || ($sessEmail !== '' && $sessEmail === $certEmail))
            && (($cert['approval_status'] ?? 'approved') === 'approved')
            && (($cert['status'] ?? 'valid') === 'valid');

        if (! $isOwner && ! $isStaff) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        $template = $this->resolveTemplateForCertificate($cert);
        $qrSvc    = new QrAndPdfService();
        $html     = $this->buildCertificateHtml($cert, $template, $qrSvc);
        $inline   = $this->request->getGet('inline') === '1';

        return $qrSvc->streamPdf($html, $cert['certificate_uid'] . '.pdf', 'A4', 'landscape', ! $inline);
    }

    public function previewTemplate(int $templateId): string
    {
        $template = $this->certificateModel->findTemplate($templateId);
        if (! $template) {
            return 'Template not found.';
        }

        $eventId = (int) ($this->request->getGet('event_id') ?: 0);
        $event   = $eventId > 0 ? $this->eventModel->find($eventId) : null;
        $roster  = $eventId > 0 ? $this->certificateModel->getRosterByEvent($eventId) : [];
        $sample  = $roster[0] ?? null;

        $cert = [
            'certificate_uid'    => 'CERT-PREVIEW-2026',
            'holder_name'        => $sample['full_name'] ?? 'Aarav Sharma',
            'recipient_email'    => $sample['email'] ?? 'aarav@example.com',
            'team_name'          => $sample['team_name'] ?? 'Team QuantumX',
            'college_name'       => $sample['college_name'] ?? 'OUTPLAY Institute of Technology',
            'event_name'         => $event['title'] ?? 'OUTPLAY National Hackathon 2026',
            'achievement_title'  => $sample['achievement_title'] ?? 'First Place Winner (1st Rank)',
            'category'           => $sample['category'] ?? ($template['category'] ?: 'first_place'),
            'custom_fields_json' => $sample['custom_fields_json'] ?? null,
            'status'             => 'valid',
            'approval_status'    => 'approved',
            'issued_at'          => date('Y-m-d H:i:s'),
        ];

        $qrDataUri = (new QrAndPdfService())->generateQrDataUri(base_url('verify-certificate'));
        $assets    = $this->templateAssetsToDataUris($template);

        return view('certificates/pdf_template', [
            'cert'        => $cert,
            'template'    => $template,
            'qrDataUri'   => $qrDataUri,
            'verifyUrl'   => base_url('verify-certificate'),
            'bgDataUri'   => $assets['bg'],
            'logoDataUri' => $assets['logo'],
            'sigDataUri'  => $assets['sig'],
        ]);
    }

    // =========================================================================
    // INTERNAL HELPERS
    // =========================================================================
    private function resolveActiveTemplate(array $templates): ?array
    {
        foreach ($templates as $t) {
            if (! empty($t['is_default'])) {
                return $t;
            }
        }
        return $templates[0] ?? null;
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    private function buildSchemaFieldsFromPostOrTemplate(string $rawHeadings, array $template): array
    {
        $fields = [];
        $seen   = [];
        $autoGeneratedTokens = ['certificate_uid', 'issued_date', 'verify_url', 'event_name'];

        if (trim($rawHeadings) !== '') {
            foreach (preg_split('/[\r\n,]+/', $rawHeadings) as $h) {
                $label = trim((string) $h);
                if ($label === '') {
                    continue;
                }
                $k = $this->canonicalAliasKey(\App\Models\CertificateModel::normalizeFieldKey($label));
                if ($k !== '' && ! in_array($k, $autoGeneratedTokens, true) && ! isset($seen[$k])) {
                    $seen[$k] = true;
                    $fields[]  = ['key' => $k, 'label' => $label];
                }
            }
        }

        // Also include every {{placeholder}} found inside the Certificate Design text
        foreach ($this->certificateModel->deriveSchemaFieldsFromTemplate(['header_text' => $template['header_text'] ?? '', 'body_template' => $template['body_template'] ?? '']) as $df) {
            $k = $this->canonicalAliasKey($df['key']);
            if (! isset($seen[$k])) {
                $seen[$k] = true;
                $fields[]  = ['key' => $k, 'label' => $df['label']];
            }
        }

        if (! isset($seen['holder_name'])) {
            array_unshift($fields, ['key' => 'holder_name', 'label' => 'Full Name']);
        }
        if (! isset($seen['email'])) {
            $fields[] = ['key' => 'email', 'label' => 'Personal Email'];
        }

        return $fields;
    }

    private function canonicalAliasKey(string $normalizedKey): string
    {
        return match ($normalizedKey) {
            'name', 'full_name', 'participant_name', 'student_name', 'holder_name' => 'holder_name',
            'email', 'mail', 'personal_email', 'email_address', 'recipient_email'  => 'email',
            'college', 'college_name', 'institution', 'institute'                  => 'college_name',
            'team', 'team_name', 'squad'                                           => 'team_name',
            'category', 'award_category', 'type'                                   => 'category',
            'achievement', 'achievement_title', 'award', 'rank', 'position'        => 'achievement_title',
            default                                                                => $normalizedKey,
        };
    }

    private function collectGenerationCandidates(int $eventId): array
    {
        $candidates = [];
        $seenKeys   = [];

        $roster = $this->certificateModel->getRosterByEvent($eventId);
        foreach ($roster as $rp) {
            $email = strtolower(trim((string) ($rp['email'] ?? '')));
            $uid   = ! empty($rp['user_id']) ? (int) $rp['user_id'] : null;
            if ($uid === null && $email !== '') {
                $u = $this->db->table('users')->select('id')->where('LOWER(email)', $email)->where('deleted_at IS NULL', null, false)->get()->getRowArray();
                if ($u) {
                    $uid = (int) $u['id'];
                }
            }
            $cat = (string) ($rp['category'] ?: 'participation');
            $key = ($email !== '' ? $email : 'u_' . (int) $uid) . '|' . $cat;
            if (isset($seenKeys[$key])) {
                continue;
            }
            $seenKeys[$key] = true;
            $candidates[] = [
                'user_id'            => $uid,
                'team_id'            => null,
                'holder_name'        => (string) $rp['full_name'],
                'email'              => $email,
                'college_name'       => (string) ($rp['college_name'] ?? 'Institution'),
                'team_name'          => $rp['team_name'] ?: null,
                'category'           => $cat,
                'achievement_title'  => (string) ($rp['achievement_title'] ?: 'Active Event Participation'),
                'custom_fields_json' => $rp['custom_fields_json'] ?? null,
            ];
        }

        // Also include any approved event registrations not already in the uploaded roster
        $regs        = $this->registrationModel->getApprovedForCertificateGeneration($eventId);
        $published   = $this->resultModel->getRawPublishedByEvent($eventId);
        $awardByTeam = [];
        $awardByUser = [];
        foreach ($published as $pr) {
            if (! empty($pr['team_id'])) {
                $awardByTeam[(int) $pr['team_id']] = $pr['award_category'];
            }
            $awardByUser[(int) $pr['user_id']] = $pr['award_category'];
        }

        foreach ($regs as $r) {
            $uid      = (int) $r['user_id'];
            $tid      = ! empty($r['team_id']) ? (int) $r['team_id'] : null;
            $email    = strtolower(trim((string) ($r['holder_email'] ?? '')));
            $rawAward = ($tid && isset($awardByTeam[$tid])) ? $awardByTeam[$tid] : ($awardByUser[$uid] ?? 'participation');
            [$cat, $ach] = $this->mapAwardCategory($rawAward);

            $keyByEmail = ($email !== '' ? $email : 'u_' . $uid) . '|' . $cat;
            $keyByUser  = 'u_' . $uid . '|' . $cat;
            if (isset($seenKeys[$keyByEmail]) || isset($seenKeys[$keyByUser])) {
                continue;
            }
            $seenKeys[$keyByEmail] = true;
            $seenKeys[$keyByUser]  = true;

            $candidates[] = [
                'user_id'            => $uid,
                'team_id'            => $tid,
                'holder_name'        => (string) $r['holder_name'],
                'email'              => $email,
                'college_name'       => (string) ($r['college_name'] ?? 'Institution'),
                'team_name'          => $r['team_name'] ?: null,
                'category'           => $cat,
                'achievement_title'  => $ach,
                'custom_fields_json' => json_encode([
                    'holder_name'       => (string) $r['holder_name'],
                    'email'             => $email,
                    'college_name'      => (string) ($r['college_name'] ?? 'Institution'),
                    'team_name'         => (string) ($r['team_name'] ?? ''),
                    'category'          => $cat,
                    'achievement_title' => $ach,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ];
        }

        return $candidates;
    }

    /**
     * Approve generated certificates, archive final PDFs, deliver to student web logins, and email with PDF attachment.
     *
     * @param array<string, mixed>              $event
     * @param array<int, array<string, mixed>>  $targets
     * @return array<string, int>
     */
    private function dispatchCertificates(array $event, array $targets): array
    {
        $eventId = (int) $event['id'];
        $draft   = $this->certificateModel->getMailDraftForEvent($eventId, (string) $event['title']);
        $qrSvc   = new QrAndPdfService();
        $now     = date('Y-m-d H:i:s');

        $stats = [
            'approved'       => 0,
            'portal_sent'    => 0,
            'email_sent'     => 0,
            'email_failed'   => 0,
            'not_configured' => 0,
        ];

        foreach ($targets as $cert) {
            $certId = (int) $cert['id'];
            $uid    = ! empty($cert['user_id']) ? (int) $cert['user_id'] : null;
            $email  = strtolower(trim((string) ($cert['recipient_email'] ?? '')));

            if ($uid === null && $email !== '') {
                $u = $this->db->table('users')->select('id')->where('LOWER(email)', $email)->where('deleted_at IS NULL', null, false)->get()->getRowArray();
                if ($u) {
                    $uid = (int) $u['id'];
                }
            } elseif ($uid !== null && $email === '') {
                $u = $this->db->table('users')->select('email')->where('id', $uid)->get()->getRowArray();
                if ($u && ! empty($u['email'])) {
                    $email = strtolower(trim((string) $u['email']));
                }
            }

            $cert['user_id']              = $uid;
            $cert['recipient_email']      = $email ?: null;
            $cert['approval_status']      = 'approved';
            $cert['approved_by']          = $this->currentUserId();
            $cert['approved_at']          = $now;
            $cert['dispatched_to_portal'] = ! empty($draft['deliver_portal']) ? 1 : 0;
            $cert['dispatched_at']        = ! empty($draft['deliver_portal']) ? $now : null;

            $template = $this->resolveTemplateForCertificate($cert);
            $pdfRel   = $this->renderAndArchivePdf($cert, $template, $qrSvc);
            $pdfAbs   = $pdfRel ? (WRITEPATH . ltrim($pdfRel, '/')) : null;

            $this->certificateModel->update($certId, [
                'user_id'              => $uid,
                'recipient_email'      => $cert['recipient_email'],
                'approval_status'      => 'approved',
                'approved_by'          => $this->currentUserId(),
                'approved_at'          => $now,
                'dispatched_to_portal' => $cert['dispatched_to_portal'],
                'dispatched_at'        => $cert['dispatched_at'],
                'pdf_path'             => $pdfRel ?? ($cert['pdf_path'] ?? null),
                'updated_at'           => $now,
            ]);
            $stats['approved']++;

            if (! empty($draft['deliver_portal']) && $uid !== null && $uid > 0) {
                $stats['portal_sent']++;
                $this->notifier->send(
                    $uid,
                    'Certificate Approved & Issued: ' . $cert['event_name'],
                    "Your {$cert['achievement_title']} certificate ({$cert['certificate_uid']}) has been approved and is ready in My Certificates.",
                    'certificate',
                    $eventId,
                    '/student/certificates',
                    false
                );
            }

            if ($email !== '') {
                $verifyUrl = base_url('verify-certificate?uid=' . urlencode($cert['certificate_uid']));
                $repl = [
                    'participant_name'  => (string) $cert['holder_name'],
                    'holder_name'       => (string) $cert['holder_name'],
                    'full_name'         => (string) $cert['holder_name'],
                    'email'             => $email,
                    'event_name'        => (string) $cert['event_name'],
                    'achievement_title' => (string) $cert['achievement_title'],
                    'category'          => ucwords(str_replace('_', ' ', (string) $cert['category'])),
                    'certificate_uid'   => (string) $cert['certificate_uid'],
                    'verify_url'        => $verifyUrl,
                    'college_name'      => (string) ($cert['college_name'] ?? 'Institution'),
                    'team_name'         => (string) ($cert['team_name'] ?? 'Individual'),
                ];
                if (! empty($cert['custom_fields_json'])) {
                    $cf = json_decode((string) $cert['custom_fields_json'], true);
                    if (is_array($cf)) {
                        foreach ($cf as $ck => $cv) {
                            $norm = \App\Models\CertificateModel::normalizeFieldKey((string) $ck);
                            if ($norm !== '' && ! isset($repl[$norm])) {
                                $repl[$norm] = (string) $cv;
                            }
                        }
                    }
                }

                $replaceTokens = static fn (string $tpl): string => (string) preg_replace_callback('/\{\{\s*([a-zA-Z0-9_ -]+)\s*\}\}/', static function (array $m) use ($repl): string {
                    $k = \App\Models\CertificateModel::normalizeFieldKey($m[1]);
                    return array_key_exists($k, $repl) ? $repl[$k] : $m[0];
                }, $tpl);

                $mailSubject = $replaceTokens((string) $draft['subject']);
                $mailBody    = $replaceTokens((string) $draft['body_text']);

                $attachFile = (! empty($draft['attach_pdf']) && $pdfAbs && is_file($pdfAbs)) ? $pdfAbs : null;
                $sendRes    = $this->notifier->sendCustomEmail(
                    $email,
                    (string) $cert['holder_name'],
                    $mailSubject,
                    $mailBody,
                    $attachFile,
                    $cert['certificate_uid'] . '.pdf',
                    $uid
                );

                $emailStatus = $sendRes['status'];
                $this->certificateModel->update($certId, [
                    'email_status'  => $emailStatus,
                    'email_sent_at' => $emailStatus === 'sent' ? date('Y-m-d H:i:s') : null,
                    'email_error'   => $sendRes['error'],
                    'updated_at'    => date('Y-m-d H:i:s'),
                ]);

                if ($emailStatus === 'sent') {
                    $stats['email_sent']++;
                } elseif ($emailStatus === 'not_configured') {
                    $stats['not_configured']++;
                } else {
                    $stats['email_failed']++;
                }
            }
        }

        return $stats;
    }

    private function renderAndArchivePdf(array $cert, array $template, ?QrAndPdfService $qrSvc = null): ?string
    {
        try {
            $qrSvc ??= new QrAndPdfService();
            $html    = $this->buildCertificateHtml($cert, $template, $qrSvc);
            $bytes   = $qrSvc->renderPdfBytes($html, 'A4', 'landscape');
            $dir     = WRITEPATH . 'uploads/certificates';
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            $safeUid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $cert['certificate_uid']) ?: 'cert';
            $relPath = 'uploads/certificates/' . $safeUid . '.pdf';
            file_put_contents(WRITEPATH . $relPath, $bytes);
            return $relPath;
        } catch (\Throwable $e) {
            log_message('warning', 'Certificate PDF archive failed: ' . $e->getMessage());
            return null;
        }
    }

    private function buildCertificateHtml(array $cert, array $template, QrAndPdfService $qrSvc): string
    {
        $verifyUrl = base_url('verify-certificate?uid=' . urlencode($cert['certificate_uid']));
        $qrDataUri = $qrSvc->generateQrDataUri($verifyUrl);
        $assets    = $this->templateAssetsToDataUris($template);

        return view('certificates/pdf_template', [
            'cert'        => $cert,
            'template'    => $template,
            'qrDataUri'   => $qrDataUri,
            'verifyUrl'   => $verifyUrl,
            'bgDataUri'   => $assets['bg'],
            'logoDataUri' => $assets['logo'],
            'sigDataUri'  => $assets['sig'],
        ]);
    }

    private function resolveTemplateForCertificate(array $cert): array
    {
        $template = null;
        if (! empty($cert['template_id'])) {
            $template = $this->certificateModel->findTemplate((int) $cert['template_id']);
        }
        return $template ?: ($this->certificateModel->getDefaultTemplate() ?? []);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function mapAwardCategory(string $award): array
    {
        return match ($award) {
            'first'   => ['first_place', 'First Place Winner (1st Rank)'],
            'second'  => ['second_place', 'Second Place Winner (2nd Rank)'],
            'third'   => ['third_place', 'Third Place Winner (3rd Rank)'],
            'special' => ['special', 'Special Jury Recognition'],
            default   => ['participation', 'Active Event Participation'],
        };
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function normalizeRosterCategory(string $raw): array
    {
        $k = strtolower(trim($raw));
        if (str_contains($k, 'first') || $k === '1' || $k === '1st' || $k === 'winner') {
            return ['first_place', 'First Place Winner (1st Rank)'];
        }
        if (str_contains($k, 'second') || $k === '2' || $k === '2nd' || str_contains($k, 'runner')) {
            return ['second_place', 'Second Place Winner (2nd Rank)'];
        }
        if (str_contains($k, 'third') || $k === '3' || $k === '3rd') {
            return ['third_place', 'Third Place Winner (3rd Rank)'];
        }
        if (str_contains($k, 'special') || str_contains($k, 'jury') || str_contains($k, 'best')) {
            return ['special', 'Special Jury Recognition'];
        }
        return ['participation', 'Active Event Participation'];
    }

    private function studioUrl(int $eventId, string $tab = 'design'): string
    {
        return base_url('certificates?event_id=' . $eventId . '&tab=' . urlencode($tab));
    }

    private function templateAssetsToDataUris(array $template): array
    {
        $toUri = static function (?string $relPath): ?string {
            $rel = ltrim((string) $relPath, '/');
            if ($rel === '') {
                return null;
            }
            $candidates = [FCPATH . $rel];
            if (defined('ROOTPATH')) {
                $candidates[] = ROOTPATH . $rel;
                $candidates[] = ROOTPATH . 'public/' . $rel;
            }
            $abs = null;
            foreach ($candidates as $cand) {
                $real = realpath($cand);
                if ($real && is_file($real)) {
                    $abs = $real;
                    break;
                }
            }
            if (! $abs) {
                return null;
            }
            $mime = mime_content_type($abs) ?: 'image/png';
            return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($abs));
        };

        return [
            'bg'   => $toUri($template['background_path'] ?? null),
            'logo' => $toUri($template['logo_path'] ?? null),
            'sig'  => $toUri($template['signature_path'] ?? null),
        ];
    }
}

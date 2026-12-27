<?php

namespace App\Models;

use CodeIgniter\Model;

class CertificateModel extends Model
{
    protected $table            = 'certificates';
    protected $primaryKey       = 'id';
    protected $returnType       = 'array';
    protected $useAutoIncrement = true;
    protected $allowedFields    = [
        'certificate_uid',
        'verification_token',
        'event_id',
        'template_id',
        'user_id',
        'team_id',
        'category',
        'holder_name',
        'recipient_email',
        'team_name',
        'college_name',
        'event_name',
        'achievement_title',
        'custom_fields_json',
        'qr_code_path',
        'pdf_path',
        'status',
        'approval_status',
        'approved_by',
        'approved_at',
        'dispatched_to_portal',
        'dispatched_at',
        'email_status',
        'email_sent_at',
        'email_error',
        'issued_by',
        'issued_at',
        'created_at',
        'updated_at',
    ];

    public function getForUser(int $userId, ?string $userEmail = null): array
    {
        $b = $this->db->table($this->table)
            ->groupStart()
                ->where('user_id', $userId);

        $cleanEmail = strtolower(trim((string) $userEmail));
        if ($cleanEmail !== '') {
            $b->orWhere('LOWER(recipient_email)', $cleanEmail);
        }

        return $b->groupEnd()
            ->groupStart()
                ->where('approval_status', 'approved')
                ->orWhere('approval_status IS NULL', null, false)
            ->groupEnd()
            ->where('dispatched_to_portal', 1)
            ->orderBy('issued_at', 'DESC')
            ->get()
            ->getResultArray();
    }

    public function getByEvent(int $eventId = 0): array
    {
        $b = $this->db->table($this->table)->orderBy('id', 'DESC');
        if ($eventId > 0) {
            $b->where('event_id', $eventId);
        }
        return $b->get()->getResultArray();
    }

    public function findByUidOrToken(string $uid): ?array
    {
        $row = $this->db->table($this->table)
            ->groupStart()
                ->where('certificate_uid', $uid)
                ->orWhere('verification_token', $uid)
            ->groupEnd()
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function getLatestRevocation(int $certificateId): ?array
    {
        $row = $this->db->table('certificate_revocations')
            ->where('certificate_id', $certificateId)
            ->orderBy('id', 'DESC')
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function logVerification(array $data): void
    {
        $this->db->table('certificate_verification_logs')->insert($data);
    }

    public function getTemplatesOrdered(): array
    {
        return $this->db->table('certificate_templates')->orderBy('is_default', 'DESC')->orderBy('id', 'DESC')->get()->getResultArray();
    }

    public function insertTemplate(array $data): int
    {
        $this->db->table('certificate_templates')->insert($data);
        return (int) $this->db->insertID();
    }

    public function updateTemplate(int $templateId, array $data): bool
    {
        return (bool) $this->db->table('certificate_templates')->where('id', $templateId)->update($data);
    }

    public function setDefaultTemplate(int $templateId): void
    {
        $this->db->transStart();
        $this->db->table('certificate_templates')->update(['is_default' => 0]);
        $this->db->table('certificate_templates')->where('id', $templateId)->update(['is_default' => 1]);
        $this->db->transComplete();
    }

    public function getStatsByEvent(int $eventId): array
    {
        return $this->db->table($this->table)
            ->select('category, status, approval_status, email_status, COUNT(id) AS total')
            ->where('event_id', $eventId)
            ->groupBy('category, status, approval_status, email_status')
            ->get()
            ->getResultArray();
    }

    public function countValid(): int
    {
        return (int) $this->db->table($this->table)
            ->where('status', 'valid')
            ->groupStart()
                ->where('approval_status', 'approved')
                ->orWhere('approval_status IS NULL', null, false)
            ->groupEnd()
            ->countAllResults();
    }

    public function countValidByEvents(array $eventIds): int
    {
        if ($eventIds === []) {
            return 0;
        }
        return (int) $this->db->table($this->table)
            ->whereIn('event_id', $eventIds)
            ->where('status', 'valid')
            ->groupStart()
                ->where('approval_status', 'approved')
                ->orWhere('approval_status IS NULL', null, false)
            ->groupEnd()
            ->countAllResults();
    }

    public function findTemplate(int $templateId): ?array
    {
        $row = $this->db->table('certificate_templates')->where('id', $templateId)->get()->getRowArray();
        return $row ?: null;
    }

    public function getDefaultTemplate(): ?array
    {
        $row = $this->db->table('certificate_templates')->orderBy('is_default', 'DESC')->orderBy('id', 'DESC')->get()->getRowArray();
        return $row ?: null;
    }

    public function certificateExists(int $eventId, int $userId, string $category): bool
    {
        return $this->db->table($this->table)
            ->where(['event_id' => $eventId, 'user_id' => $userId, 'category' => $category])
            ->countAllResults() > 0;
    }

    public function certificateExistsForParticipant(int $eventId, ?int $userId, string $email, string $category): bool
    {
        $cleanEmail = strtolower(trim($email));
        $b = $this->db->table($this->table)
            ->where('event_id', $eventId)
            ->where('category', $category)
            ->groupStart();

        if ($userId !== null && $userId > 0) {
            $b->where('user_id', $userId);
            if ($cleanEmail !== '') {
                $b->orWhere('LOWER(recipient_email)', $cleanEmail);
            }
        } elseif ($cleanEmail !== '') {
            $b->where('LOWER(recipient_email)', $cleanEmail);
        } else {
            return false;
        }

        return $b->groupEnd()->countAllResults() > 0;
    }

    public function revokeCertificate(int $certId, int $revokedBy, string $reason, string $now): void
    {
        $this->db->transStart();
        $this->db->table($this->table)->where('id', $certId)->update(['status' => 'revoked', 'updated_at' => $now]);
        $this->db->table('certificate_revocations')->insert([
            'certificate_id' => $certId,
            'revoked_by'     => $revokedBy,
            'reason'         => $reason,
            'revoked_at'     => $now,
        ]);
        $this->db->transComplete();
    }

    // =========================================================================
    // PARTICIPANT CERTIFICATE ROSTER (UPLOADED / SYNCED DATA)
    // =========================================================================
    public function getRosterByEvent(int $eventId): array
    {
        if ($eventId <= 0 || ! $this->db->tableExists('certificate_participants')) {
            return [];
        }

        return $this->db->table('certificate_participants cp')
            ->select('cp.*, u.name AS account_name, u.email AS account_email')
            ->join('users u', 'u.id = cp.user_id', 'left')
            ->where('cp.event_id', $eventId)
            ->orderBy('FIELD(cp.category, "first_place", "second_place", "third_place", "special", "participation")', '', false)
            ->orderBy('cp.full_name', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function upsertRosterParticipant(array $data): int
    {
        $eventId = (int) $data['event_id'];
        $email   = strtolower(trim((string) $data['email']));
        $now     = date('Y-m-d H:i:s');

        $userId = ! empty($data['user_id']) ? (int) $data['user_id'] : null;
        if ($userId === null && $email !== '') {
            $u = $this->db->table('users')
                ->select('id')
                ->where('LOWER(email)', $email)
                ->where('deleted_at IS NULL', null, false)
                ->get()
                ->getRowArray();
            if ($u) {
                $userId = (int) $u['id'];
            }
        }

        $customJson = null;
        if (isset($data['custom_fields']) && is_array($data['custom_fields'])) {
            $customJson = json_encode($data['custom_fields'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } elseif (! empty($data['custom_fields_json'])) {
            $customJson = (string) $data['custom_fields_json'];
        }

        $payload = [
            'event_id'           => $eventId,
            'user_id'            => $userId,
            'registration_id'    => ! empty($data['registration_id']) ? (int) $data['registration_id'] : null,
            'full_name'          => trim((string) $data['full_name']),
            'email'              => $email,
            'college_name'       => trim((string) ($data['college_name'] ?? '')) ?: null,
            'team_name'          => trim((string) ($data['team_name'] ?? '')) ?: null,
            'category'           => (string) ($data['category'] ?: 'participation'),
            'achievement_title'  => trim((string) ($data['achievement_title'] ?? '')) ?: 'Active Event Participation',
            'custom_fields_json' => $customJson,
            'source'             => (string) ($data['source'] ?: 'manual'),
            'updated_at'         => $now,
        ];

        $existing = $this->db->table('certificate_participants')
            ->where(['event_id' => $eventId, 'email' => $email])
            ->get()
            ->getRowArray();

        if ($existing) {
            if ($existing['user_id'] && $payload['user_id'] === null) {
                $payload['user_id'] = (int) $existing['user_id'];
            }
            if ($existing['registration_id'] && $payload['registration_id'] === null) {
                $payload['registration_id'] = (int) $existing['registration_id'];
            }
            $this->db->table('certificate_participants')->where('id', (int) $existing['id'])->update($payload);
            return (int) $existing['id'];
        }

        $payload['created_by'] = ! empty($data['created_by']) ? (int) $data['created_by'] : null;
        $payload['created_at'] = $now;
        $this->db->table('certificate_participants')->insert($payload);
        return (int) $this->db->insertID();
    }

    public function updateRosterParticipant(int $rosterId, int $eventId, array $data): bool
    {
        $email  = strtolower(trim((string) ($data['email'] ?? '')));
        $userId = null;
        if ($email !== '') {
            $u = $this->db->table('users')
                ->select('id')
                ->where('LOWER(email)', $email)
                ->where('deleted_at IS NULL', null, false)
                ->get()
                ->getRowArray();
            if ($u) {
                $userId = (int) $u['id'];
            }
        }

        $customJson = null;
        if (isset($data['custom_fields']) && is_array($data['custom_fields'])) {
            $customJson = json_encode($data['custom_fields'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } elseif (isset($data['custom_fields_json'])) {
            $customJson = (string) $data['custom_fields_json'];
        }

        $upd = [
            'full_name'         => trim((string) $data['full_name']),
            'email'             => $email,
            'user_id'           => $userId,
            'college_name'      => trim((string) ($data['college_name'] ?? '')) ?: null,
            'team_name'         => trim((string) ($data['team_name'] ?? '')) ?: null,
            'category'          => (string) ($data['category'] ?: 'participation'),
            'achievement_title' => trim((string) ($data['achievement_title'] ?? '')) ?: 'Active Event Participation',
            'updated_at'        => date('Y-m-d H:i:s'),
        ];
        if ($customJson !== null) {
            $upd['custom_fields_json'] = $customJson;
        }

        return (bool) $this->db->table('certificate_participants')
            ->where(['id' => $rosterId, 'event_id' => $eventId])
            ->update($upd);
    }

    public function deleteRosterParticipant(int $rosterId, int $eventId): bool
    {
        return (bool) $this->db->table('certificate_participants')
            ->where(['id' => $rosterId, 'event_id' => $eventId])
            ->delete();
    }

    // =========================================================================
    // MAIL DRAFT STUDIO (EVENT EMAIL SUBJECT & INFO .TXT)
    // =========================================================================
    public function getMailDraftForEvent(int $eventId, string $eventTitle = 'OUTPLAY Event'): array
    {
        $default = [
            'event_id'       => $eventId,
            'subject'        => 'Congratulations {{participant_name}} — Your {{achievement_title}} Certificate for {{event_name}}',
            'body_text'      => "Dear {{participant_name}},\n\n"
                . "Congratulations on your participation and achievement in {{event_name}}!\n\n"
                . "Your official verified digital certificate has been approved and attached to this email as a PDF. "
                . "You can also view and download it anytime inside your OUTPLAY web login under My Certificates.\n\n"
                . "Certificate Details:\n"
                . "- Participant: {{participant_name}}\n"
                . "- Institution: {{college_name}}\n"
                . "- Team / Track: {{team_name}}\n"
                . "- Award / Category: {{achievement_title}}\n"
                . "- Certificate ID: {{certificate_uid}}\n"
                . "- Public Verification Link: {{verify_url}}\n\n"
                . "Warm regards,\n"
                . "Event Organizing Committee\n"
                . "OUTPLAY Competition & Hackathon Platform",
            'attach_pdf'     => 1,
            'deliver_portal' => 1,
        ];

        if ($eventId <= 0 || ! $this->db->tableExists('certificate_mail_drafts')) {
            return $default;
        }

        $row = $this->db->table('certificate_mail_drafts')->where('event_id', $eventId)->get()->getRowArray();
        return $row ? array_merge($default, $row) : $default;
    }

    public function saveMailDraft(int $eventId, array $data): void
    {
        $now = date('Y-m-d H:i:s');
        $payload = [
            'event_id'       => $eventId,
            'subject'        => trim((string) $data['subject']),
            'body_text'      => trim((string) $data['body_text']),
            'attach_pdf'     => ! empty($data['attach_pdf']) ? 1 : 0,
            'deliver_portal' => ! empty($data['deliver_portal']) ? 1 : 0,
            'updated_by'     => ! empty($data['updated_by']) ? (int) $data['updated_by'] : null,
            'updated_at'     => $now,
        ];

        $existing = $this->db->table('certificate_mail_drafts')->where('event_id', $eventId)->get()->getRowArray();
        if ($existing) {
            $this->db->table('certificate_mail_drafts')->where('id', (int) $existing['id'])->update($payload);
        } else {
            $payload['created_at'] = $now;
            $this->db->table('certificate_mail_drafts')->insert($payload);
        }
    }

    public function getPendingForApproval(int $eventId, array $onlyIds = []): array
    {
        $b = $this->db->table($this->table)
            ->where('event_id', $eventId)
            ->where('status', 'valid');

        if ($onlyIds !== []) {
            $b->whereIn('id', array_map('intval', $onlyIds));
        } else {
            $b->groupStart()
                ->where('approval_status', 'pending_approval')
                ->orWhere('email_status !=', 'sent')
            ->groupEnd();
        }

        return $b->orderBy('id', 'ASC')->get()->getResultArray();
    }

    // =========================================================================
    // DYNAMIC DESIGN SCHEMA -> CSV HEADING DERIVATION
    // =========================================================================
    /**
     * Extract ordered data field headings directly from the Certificate Design text + optional saved headings.
     *
     * @return list<array{key: string, label: string}>
     */
    public function deriveSchemaFieldsFromTemplate(?array $template): array
    {
        $autoGeneratedTokens = ['certificate_uid', 'issued_date', 'verify_url', 'event_name'];
        $orderedKeys         = [];

        if (! empty($template['schema_fields_json'])) {
            $decoded = json_decode((string) $template['schema_fields_json'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $item) {
                    $k = is_array($item) ? (string) ($item['key'] ?? '') : (string) $item;
                    $k = self::normalizeFieldKey($k);
                    if ($k !== '' && ! in_array($k, $autoGeneratedTokens, true) && ! isset($orderedKeys[$k])) {
                        $label = is_array($item) && ! empty($item['label']) ? (string) $item['label'] : self::humanizeKey($k);
                        $orderedKeys[$k] = ['key' => $k, 'label' => $label];
                    }
                }
            }
        }

        // Also scan any {{placeholder}} tokens currently inside header_text / body_template
        $textBlob = (string) ($template['header_text'] ?? '') . "\n" . (string) ($template['body_template'] ?? '');
        if (preg_match_all('/\{\{\s*([a-zA-Z0-9_ -]+)\s*\}\}/', $textBlob, $m)) {
            foreach ($m[1] as $rawTok) {
                $k = self::normalizeFieldKey($rawTok);
                if ($k === 'participant_name') {
                    $k = 'holder_name';
                }
                if ($k !== '' && ! in_array($k, $autoGeneratedTokens, true) && ! isset($orderedKeys[$k])) {
                    $orderedKeys[$k] = ['key' => $k, 'label' => self::humanizeKey($k)];
                }
            }
        }

        if (! isset($orderedKeys['holder_name'])) {
            $orderedKeys = ['holder_name' => ['key' => 'holder_name', 'label' => 'Full Name']] + $orderedKeys;
        }
        if (! isset($orderedKeys['email'])) {
            $orderedKeys['email'] = ['key' => 'email', 'label' => 'Personal Email'];
        }

        return array_values($orderedKeys);
    }

    /**
     * Merge template schema fields with any extra headings present in uploaded CSV/roster records.
     *
     * @param array<int, array<string, mixed>> $roster
     * @return list<array{key: string, label: string}>
     */
    public function resolveRosterColumns(?array $template, array $roster): array
    {
        $cols = [];
        foreach ($this->deriveSchemaFieldsFromTemplate($template) as $f) {
            $cols[$f['key']] = $f;
        }

        foreach ($roster as $row) {
            if (! empty($row['custom_fields_json'])) {
                $cf = json_decode((string) $row['custom_fields_json'], true);
                if (is_array($cf)) {
                    foreach ($cf as $rawKey => $val) {
                        $k = self::normalizeFieldKey((string) $rawKey);
                        if ($k !== '' && ! isset($cols[$k])) {
                            $cols[$k] = ['key' => $k, 'label' => self::humanizeKey($k)];
                        }
                    }
                }
            }
            if (! empty($row['college_name']) && ! isset($cols['college_name'])) {
                $cols['college_name'] = ['key' => 'college_name', 'label' => 'College Name'];
            }
            if (! empty($row['team_name']) && ! isset($cols['team_name'])) {
                $cols['team_name'] = ['key' => 'team_name', 'label' => 'Team Name'];
            }
            if (! empty($row['achievement_title']) && ! isset($cols['achievement_title'])) {
                $cols['achievement_title'] = ['key' => 'achievement_title', 'label' => 'Achievement'];
            }
        }

        return array_values($cols);
    }

    public static function normalizeFieldKey(string $raw): string
    {
        $k = strtolower(trim($raw));
        $k = preg_replace('/[^a-z0-9]+/', '_', $k) ?? '';
        return trim($k, '_');
    }

    public static function humanizeKey(string $key): string
    {
        return match ($key) {
            'holder_name', 'full_name' => 'Full Name',
            'email'             => 'Personal Email',
            'college_name'      => 'College Name',
            'team_name'         => 'Team Name',
            'achievement_title' => 'Achievement',
            'category'          => 'Category',
            default             => ucwords(str_replace('_', ' ', $key)),
        };
    }

    // =========================================================================
    // DRAG-AND-DROP CERTIFICATE LAYOUT CONFIGURATION
    // =========================================================================
    /**
     * @return array<string, mixed>
     */
    public static function defaultLayoutConfig(bool $hasBg): array
    {
        return [
            'show_brand'          => ! $hasBg,
            'show_header'         => ! $hasBg,
            'show_subtitle'       => ! $hasBg,
            'show_holder_heading' => ! $hasBg,
            'show_signatory'      => ! $hasBg,
            'show_body'           => true,
            'show_qr'             => true,
            'body_box'            => [
                'x'              => $hasBg ? 9 : 10,
                'y'              => $hasBg ? 47 : 48,
                'w'              => $hasBg ? 82 : 80,
                'font_size'      => $hasBg ? 14 : 15,
                'line_height'    => $hasBg ? 1.55 : 1.65,
                'align'          => 'center',
                'font_family'    => 'DejaVu Sans',
                'font_weight'    => 'normal',
                'font_style'     => 'normal',
                'highlight_vars' => true,
            ],
            'holder_box'          => [
                'x'         => 15,
                'y'         => $hasBg ? 36 : 33,
                'w'         => 70,
                'font_size' => $hasBg ? 26 : 30,
                'align'     => 'center',
            ],
            'qr_box'              => [
                'x'    => $hasBg ? 87 : 83,
                'y'    => $hasBg ? 74 : 71,
                'size' => $hasBg ? 66 : 84,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function resolveLayoutConfig(?array $template): array
    {
        $hasBg    = ! empty($template['background_path']);
        $defaults = self::defaultLayoutConfig($hasBg);
        if (empty($template['layout_config_json'])) {
            return $defaults;
        }
        $decoded = json_decode((string) $template['layout_config_json'], true);
        if (! is_array($decoded)) {
            return $defaults;
        }

        return self::sanitizeLayoutConfig($decoded, $hasBg);
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function sanitizeLayoutConfig(array $raw, bool $hasBg): array
    {
        $def   = self::defaultLayoutConfig($hasBg);
        $clamp  = static fn ($v, float $min, float $max, float $fb): float => is_numeric($v) ? max($min, min($max, (float) $v)) : $fb;
        $align  = static fn ($v, string $fb = 'center'): string => in_array($v, ['left', 'center', 'right', 'justify'], true) ? (string) $v : $fb;
        $fonts  = ['DejaVu Sans', 'DejaVu Serif', 'Helvetica', 'Times-Roman', 'Courier'];
        $fontFn = static fn ($v): string => in_array($v, $fonts, true) ? (string) $v : 'DejaVu Sans';

        $bodyRaw   = is_array($raw['body_box'] ?? null) ? $raw['body_box'] : [];
        $holderRaw = is_array($raw['holder_box'] ?? null) ? $raw['holder_box'] : [];
        $qrRaw     = is_array($raw['qr_box'] ?? null) ? $raw['qr_box'] : [];

        return [
            'show_brand'          => array_key_exists('show_brand', $raw) ? (bool) $raw['show_brand'] : $def['show_brand'],
            'show_header'         => array_key_exists('show_header', $raw) ? (bool) $raw['show_header'] : $def['show_header'],
            'show_subtitle'       => array_key_exists('show_subtitle', $raw) ? (bool) $raw['show_subtitle'] : $def['show_subtitle'],
            'show_holder_heading' => array_key_exists('show_holder_heading', $raw) ? (bool) $raw['show_holder_heading'] : $def['show_holder_heading'],
            'show_signatory'      => array_key_exists('show_signatory', $raw) ? (bool) $raw['show_signatory'] : $def['show_signatory'],
            'show_body'           => array_key_exists('show_body', $raw) ? (bool) $raw['show_body'] : true,
            'show_qr'             => array_key_exists('show_qr', $raw) ? (bool) $raw['show_qr'] : true,
            'body_box'            => [
                'x'              => round($clamp($bodyRaw['x'] ?? null, 0, 85, (float) $def['body_box']['x']), 2),
                'y'              => round($clamp($bodyRaw['y'] ?? null, 2, 92, (float) $def['body_box']['y']), 2),
                'w'              => round($clamp($bodyRaw['w'] ?? null, 15, 100, (float) $def['body_box']['w']), 2),
                'font_size'      => (int) round($clamp($bodyRaw['font_size'] ?? null, 8, 36, (float) $def['body_box']['font_size'])),
                'line_height'    => round($clamp($bodyRaw['line_height'] ?? null, 1.0, 2.5, (float) $def['body_box']['line_height']), 2),
                'align'          => $align($bodyRaw['align'] ?? 'center'),
                'font_family'    => $fontFn($bodyRaw['font_family'] ?? 'DejaVu Sans'),
                'font_weight'    => ($bodyRaw['font_weight'] ?? 'normal') === 'bold' ? 'bold' : 'normal',
                'font_style'     => ($bodyRaw['font_style'] ?? 'normal') === 'italic' ? 'italic' : 'normal',
                'highlight_vars' => array_key_exists('highlight_vars', $bodyRaw) ? (bool) $bodyRaw['highlight_vars'] : true,
            ],
            'holder_box'          => [
                'x'         => round($clamp($holderRaw['x'] ?? null, 0, 85, (float) $def['holder_box']['x']), 2),
                'y'         => round($clamp($holderRaw['y'] ?? null, 2, 90, (float) $def['holder_box']['y']), 2),
                'w'         => round($clamp($holderRaw['w'] ?? null, 15, 100, (float) $def['holder_box']['w']), 2),
                'font_size' => (int) round($clamp($holderRaw['font_size'] ?? null, 12, 60, (float) $def['holder_box']['font_size'])),
                'align'     => $align($holderRaw['align'] ?? 'center'),
            ],
            'qr_box'              => [
                'x'    => round($clamp($qrRaw['x'] ?? null, 1, 95, (float) $def['qr_box']['x']), 2),
                'y'    => round($clamp($qrRaw['y'] ?? null, 1, 92, (float) $def['qr_box']['y']), 2),
                'size' => (int) round($clamp($qrRaw['size'] ?? null, 40, 140, (float) $def['qr_box']['size'])),
            ],
        ];
    }
}

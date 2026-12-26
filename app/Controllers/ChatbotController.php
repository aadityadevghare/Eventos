<?php

namespace App\Controllers;

use App\Models\ChatConversationModel;
use App\Models\ChatMessageModel;
use App\Services\AIProviderService;
use App\Services\ChatbotAssistantService;
use App\Services\ChatPermissionService;
use App\Services\QrAndPdfService;

class ChatbotController extends BaseController
{
    public function ask()
    {
        $msg       = trim((string) $this->request->getPost('message'));
        $threadUid = trim((string) $this->request->getPost('thread_uid'));
        $langHint  = trim((string) $this->request->getPost('lang'));

        if ($msg === '') {
            return $this->jsonErr('Empty message');
        }

        try {
            $assistant = new ChatbotAssistantService();
            $result    = $assistant->handleMessage(
                $msg,
                $threadUid !== '' ? $threadUid : null,
                session_id() ?: 'guest'
            );
        } catch (\Throwable $e) {
            log_message('error', 'ChatbotController::ask failure: {msg}', ['msg' => $e->getMessage()]);
            return $this->jsonErr(
                'Database or server connection error while running the AI assistant. Please ensure MySQL is running and try again.',
                503,
                ['error_code' => 'server_error']
            );
        }

        if (empty($result['ok']) && ($result['error_code'] ?? '') === 'missing_key') {
            $result = $this->handleLocalAssistantFallback(
                $msg,
                $threadUid !== '' ? $threadUid : null,
                session_id() ?: 'guest',
                $langHint
            );
        }

        if (empty($result['ok'])) {
            $code   = (string) ($result['error_code'] ?? 'error');
            $status = match ($code) {
                'rate_limited'         => 429,
                'missing_key', 'network_error', 'provider_unavailable' => 503,
                default                => 400,
            };

            return $this->jsonErr(
                (string) ($result['error'] ?? 'Unable to process your request.'),
                $status,
                [
                    'error_code' => $code,
                    'thread_uid' => $result['thread_uid'] ?? null,
                ]
            );
        }

        return $this->jsonOk([
            'message_id'    => $result['message_id'] ?? null,
            'thread_uid'    => $result['thread_uid'] ?? null,
            'thread_title'  => $result['thread_title'] ?? null,
            'reply'         => $result['reply'] ?? '',
            'response_type' => $result['response_type'] ?? 'text',
            'report_title'  => $result['report_title'] ?? null,
            'report_html'   => $result['report_html'] ?? null,
            'image_url'     => $result['image_url'] ?? null,
            'images'        => $result['images'] ?? [],
            'data_grounded' => (bool) ($result['data_grounded'] ?? false),
        ]);
    }

    public function history()
    {
        $permissions  = new ChatPermissionService();
        $actor        = $permissions->resolveActorFromSession();
        $userId       = ($actor['user_id'] ?? 0) > 0 ? (int) $actor['user_id'] : null;
        $sessionToken = session_id() ?: 'guest';

        $threadModel  = new ChatConversationModel();
        $messageModel = new ChatMessageModel();
        $aiStatus     = (new AIProviderService())->getStatus();

        $threads = $threadModel->listThreadsForActor($userId, $sessionToken, 20);
        $activeUid = trim((string) $this->request->getGet('thread_uid'));
        $activeMessages = [];

        if ($activeUid !== '') {
            $owned = $threadModel->findOwnedThread($activeUid, $userId, $sessionToken);
            if ($owned) {
                $activeMessages = $messageModel->getThreadMessages((int) $owned['id'], 40);
            }
        } elseif ($threads !== []) {
            $activeUid      = (string) $threads[0]['thread_uid'];
            $activeMessages = $messageModel->getThreadMessages((int) $threads[0]['id'], 40);
        }

        return $this->jsonOk([
            'ai_status'         => $aiStatus,
            'role'              => $actor['role'],
            'role_display'      => $actor['role_display'],
            'threads'           => $threads,
            'active_thread_uid' => $activeUid !== '' ? $activeUid : null,
            'messages'          => $activeMessages,
        ]);
    }

    public function loadThread(string $threadUid)
    {
        $permissions  = new ChatPermissionService();
        $actor        = $permissions->resolveActorFromSession();
        $userId       = ($actor['user_id'] ?? 0) > 0 ? (int) $actor['user_id'] : null;
        $sessionToken = session_id() ?: 'guest';

        $threadModel  = new ChatConversationModel();
        $messageModel = new ChatMessageModel();

        $owned = $threadModel->findOwnedThread($threadUid, $userId, $sessionToken);
        if (! $owned) {
            return $this->jsonErr('Conversation not found.', 404);
        }

        return $this->jsonOk([
            'thread'   => $owned,
            'messages' => $messageModel->getThreadMessages((int) $owned['id'], 50),
        ]);
    }

    public function newThread()
    {
        $permissions  = new ChatPermissionService();
        $actor        = $permissions->resolveActorFromSession();
        $userId       = ($actor['user_id'] ?? 0) > 0 ? (int) $actor['user_id'] : null;
        $sessionToken = session_id() ?: 'guest';

        $threadModel = new ChatConversationModel();
        $thread      = $threadModel->createThread($userId, $sessionToken, (string) ($actor['role'] ?? 'guest'), 'New Conversation');

        return $this->jsonOk([
            'thread'     => $thread,
            'thread_uid' => $thread['thread_uid'],
        ]);
    }

    public function tts()
    {
        $text = trim((string) $this->request->getPost('text'));
        if ($text === '') {
            return $this->jsonOk(['use_browser' => true]);
        }

        $tts = (new AIProviderService())->synthesizeSpeech($text);
        if (! empty($tts['ok']) && ! empty($tts['audio_base64'])) {
            return $this->jsonOk([
                'use_browser'  => false,
                'audio_base64' => $tts['audio_base64'],
                'mime'         => $tts['mime'] ?? 'audio/mpeg',
            ]);
        }

        return $this->jsonOk(['use_browser' => true]);
    }

    public function exportReportPdf(int $messageId)
    {
        $permissions  = new ChatPermissionService();
        $actor        = $permissions->resolveActorFromSession();
        $userId       = ($actor['user_id'] ?? 0) > 0 ? (int) $actor['user_id'] : null;
        $sessionToken = session_id() ?: 'guest';

        $messageModel = new ChatMessageModel();
        $record       = $messageModel->findOwnedReportMessage($messageId, $userId, $sessionToken);

        if (! $record || empty($record['report_html'])) {
            return $this->response->setStatusCode(404)->setBody('Report not found or access denied.');
        }

        $title = (string) ($record['report_title'] ?: 'Drishya EventOS AI Report');
        $html  = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>'
            . 'body{font-family:"DejaVu Sans",sans-serif;font-size:11px;color:#0f172a;margin:20px;}'
            . '.rpt-header{border-bottom:2px solid #2563eb;padding-bottom:8px;margin-bottom:14px;}'
            . '.rpt-brand{font-size:10px;text-transform:uppercase;color:#2563eb;font-weight:bold;letter-spacing:0.6px;}'
            . '.rpt-title{margin:4px 0;font-size:16px;color:#0f172a;}'
            . '.rpt-meta{font-size:10px;color:#64748b;}'
            . '.rpt-cards{margin-bottom:14px;}'
            . '.rpt-card{display:inline-block;width:22%;border:1px solid #cbd5e1;border-radius:6px;padding:8px;margin:0 6px 8px 0;background:#f8fafc;vertical-align:top;}'
            . '.rpt-card-label{font-size:9px;color:#64748b;text-transform:uppercase;}'
            . '.rpt-card-val{font-size:14px;font-weight:bold;color:#0f172a;margin-top:2px;}'
            . '.rpt-section{margin-top:12px;}'
            . '.rpt-section h4{margin:0 0 6px;font-size:12px;color:#1e293b;border-left:3px solid #2563eb;padding-left:6px;}'
            . '.rpt-table{width:100%;border-collapse:collapse;margin-top:4px;font-size:10px;}'
            . '.rpt-table th,.rpt-table td{border:1px solid #cbd5e1;padding:5px 6px;text-align:left;}'
            . '.rpt-table th{background:#f1f5f9;font-weight:bold;}'
            . '.rpt-empty{color:#64748b;font-style:italic;margin:4px 0;}'
            . '</style></head><body>'
            . $record['report_html']
            . '</body></html>';

        $slug = url_title($title, '-', true) ?: 'ai-report';

        return (new QrAndPdfService())->streamPdf($html, $slug . '.pdf', 'A4', 'portrait', true);
    }

    public function manage(): string
    {
        $threadModel  = new ChatConversationModel($this->db);
        $messageModel = new ChatMessageModel($this->db);
        $aiStatus     = (new AIProviderService())->getStatus();
        $userId       = $this->currentUserId();

        return $this->appTemplate('chatbot/manage', [
            'pageTitle'     => 'Drishya AI Insights Studio',
            'pageSubtitle'  => 'Full-page conversational AI workspace, one-click platform reports, and live analytics',
            'aiStatus'      => $aiStatus,
            'stats'         => [
                'threads'  => $threadModel->countAllThreads(),
                'messages' => $messageModel->countAllMessages(),
                'reports'  => $messageModel->countGeneratedReports(),
            ],
            'recentReports' => $userId > 0 ? $messageModel->getRecentReportsForUser($userId, 8) : [],
        ]);
    }

    // =========================================================================
    // BUILT-IN MULTILINGUAL ASSISTANT, PDF REPORTS & IMAGE GENERATOR FALLBACK
    // =========================================================================
    private function handleLocalAssistantFallback(string $msg, ?string $threadUid, string $sessionToken, string $langHint = ''): array
    {
        $permissions  = new ChatPermissionService();
        $actor        = $permissions->resolveActorFromSession();
        $userId       = ($actor['user_id'] ?? 0) > 0 ? (int) $actor['user_id'] : null;
        $role         = (string) ($actor['role'] ?? 'guest');
        $threadModel  = new ChatConversationModel($this->db);
        $messageModel = new ChatMessageModel($this->db);

        $thread = $threadUid !== null && $threadUid !== ''
            ? $threadModel->findOwnedThread($threadUid, $userId, $sessionToken)
            : null;
        if (! $thread) {
            $thread = $threadModel->createThread($userId, $sessionToken, $role, $msg);
        }

        $lang         = $this->detectUserLanguage($msg, $langHint);
        $lower        = mb_strtolower($msg);
        $replyText    = '';
        $responseType = 'text';
        $reportTitle  = null;
        $reportHtml   = null;
        $imageUrl     = null;
        $images       = [];
        $dataGrounded = false;

        if ($this->isImageIntent($lower)) {
            if (! $permissions->canGenerateImages($actor)) {
                $responseType = 'error';
                $replyText    = match ($lang) {
                    'mr'    => 'इव्हेंट इमेज किंवा लोगो तयार करण्याची परवानगी फक्त लॉग-इन **College President**, **Teacher / Coordinator** किंवा **Super Admin** यांनाच आहे.',
                    'hi'    => 'इवेंट इमेज या लोगो डिज़ाइन करने की अनुमति केवल लॉग-इन **College President**, **Teacher / Coordinator** या **Super Admin** को ही है।',
                    default => 'Access restricted: Only logged-in **College President**, **Teacher / Coordinator**, or **Super Admin** accounts have access to generate event images and logos.',
                };
            } else {
                $images       = $this->generateEventDesignConcepts($msg);
                $imageUrl     = $images[0]['url'] ?? null;
                $responseType = 'image';
                $count        = count($images);
                $replyText    = match ($lang) {
                    'mr'    => "तुमच्या इव्हेंटसाठी {$count} वेगवेगळ्या डिझाइन संकल्पना तयार केल्या आहेत.",
                    'hi'    => "आपके इवेंट के लिए {$count} अलग-अलग डिज़ाइन तैयार किए हैं।",
                    default => "Here are {$count} custom design concepts for your event.",
                };
            }
        } elseif (($reportType = $this->detectReportType($lower)) !== null) {
            $reportSvc = new \App\Services\ReportGenerationService($this->db, $permissions);
            $reportRes = $reportSvc->generateReport(['type' => $reportType], $actor);

            if (! empty($reportRes['ok'])) {
                $reportTitle  = (string) ($reportRes['title'] ?? 'Platform Report');
                $reportHtml   = (string) ($reportRes['html'] ?? '');
                $responseType = 'report';
                $dataGrounded = true;
                $replyText    = match ($lang) {
                    'mr'    => "**{$reportTitle}** तयार आहे.",
                    'hi'    => "**{$reportTitle}** तैयार है।",
                    default => "**{$reportTitle}** is ready.",
                };
            } else {
                $responseType = 'error';
                $replyText    = ! empty($reportRes['unauthorized'])
                    ? match ($lang) {
                        'mr'    => 'हा PDF अहवाल फक्त Teacher, College President किंवा Super Admin पाहू शकतात.',
                        'hi'    => 'यह PDF रिपोर्ट केवल Teacher, College President या Super Admin देख सकते हैं।',
                        default => 'Please sign in as Teacher, College President, or Super Admin to generate this PDF report.',
                    }
                    : (string) ($reportRes['error'] ?? 'Could not generate the requested report.');
            }
        } else {
            [$replyText, $dataGrounded] = $this->buildMultilingualPlatformReply($msg, $lower, $lang, $actor);
        }

        $messageId = $messageModel->recordTurn([
            'thread_id'     => (int) $thread['id'],
            'user_id'       => $userId,
            'session_token' => $sessionToken !== '' ? $sessionToken : 'guest',
            'user_role'     => $role,
            'user_message'  => $msg,
            'bot_reply'     => $replyText,
            'response_type' => $responseType === 'image' ? 'text' : $responseType,
            'report_title'  => $reportTitle,
            'report_html'   => $reportHtml,
            'meta_json'     => json_encode(['mode' => 'local_assistant', 'lang' => $lang], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $threadModel->touchThread((int) $thread['id'], $msg);

        return [
            'ok'            => true,
            'message_id'    => $messageId,
            'thread_uid'    => $thread['thread_uid'],
            'reply'         => $replyText,
            'response_type' => $responseType,
            'report_title'  => $reportTitle,
            'report_html'   => $reportHtml,
            'image_url'     => $imageUrl,
            'images'        => $images,
            'data_grounded' => $dataGrounded,
        ];
    }

    private function detectUserLanguage(string $msg, string $langHint): string
    {
        if (preg_match('/[\x{0900}-\x{097F}]/u', $msg)) {
            if (preg_match('/(आहे|आहेत|कसे|कशी|काय|सांगा|तुम्ही|मी|माझ्या|स्पर्धा|नोंदणी|खर्च|अहवाल|मराठी|तयार|करा|होय|नाही|माहिती|मला)/u', $msg)) {
                return 'mr';
            }
            return 'hi';
        }

        $lower = mb_strtolower($msg);
        if (preg_match('/\b(marathi|kasa|kashi|aahe|nondani|spardha|kharch|ahwal|dya|sanga|tumhi|mala)\b/u', $lower)) {
            return 'mr';
        }
        if (preg_match('/\b(hindi|kaise|kya|batao|banao|karo|chahiye|mujhe|hum|hai|haan|nahi|kitna|konsa|event|bol|sun)\b/u', $lower) && preg_match('/\b(hai|kya|kaise|karo|batao|banao|chahiye|mujhe|hum)\b/u', $lower)) {
            return 'hi';
        }

        if ($langHint !== '' && $langHint !== 'auto') {
            $prefix = strtolower(substr($langHint, 0, 2));
            if (in_array($prefix, ['mr', 'hi'], true)) {
                return $prefix;
            }
        }

        return 'en';
    }

    private function isImageIntent(string $lower): bool
    {
        return (bool) preg_match('/(generate|create|make|draw|design|render|variant|variation|another|banao|banava|तयार\s*करा|बनवा).{0,35}(image|img|photo|picture|poster|banner|logo|emblem|badge|flyer|art|illustration|concept|design|चित्र|फोटो|इमेज|तस्वीर)|^(image|logo|banner|poster|picture)\s+(of|for)\b/u', $lower);
    }

    private function detectReportType(string $lower): ?string
    {
        if (preg_match('/(expense|expenses|expenditure|budget|cost|kharch|खर्च|बजट)/u', $lower)) {
            return 'expenses';
        }
        if (preg_match('/(college|colleges|महाविद्यालय).{0,20}(report|participation|अहवाल)/u', $lower)) {
            return 'college_participation';
        }
        if (preg_match('/(multi|more than).{0,20}(competition|event)/u', $lower)) {
            return 'multi_competition';
        }
        if (preg_match('/(participation|registrations?).{0,20}(report|summary|pdf)/u', $lower)) {
            return 'participation';
        }
        if (preg_match('/(report|pdf|अहवाल|रिपोर्ट)/u', $lower) && preg_match('/(event|hackathon|generate|create|download|export|बनवा|तयार|बनाओ)/u', $lower)) {
            return 'event_full';
        }
        return null;
    }

    /**
     * @return array{0: string, 1: bool}
     */
    private function buildMultilingualPlatformReply(string $msg, string $lower, string $lang, array $actor): array
    {
        if (preg_match('/\b(hi|hello|hey|namaste|namaskar|hola|bonjour)\b|नमस्ते|नमस्कार/u', $lower)) {
            return [
                match ($lang) {
                    'mr'    => 'नमस्कार! मला तुमची मदत करायला नक्की आवडेल. आज मी कशी मदत करू शकते?',
                    'hi'    => 'नमस्ते! आपकी मदद करके मुझे खुशी होगी। बताइए, आज मैं क्या सहायता कर सकती हूँ?',
                    default => "Hello! I'm happy to help. What can I assist you with today?",
                },
                false,
            ];
        }

        if (preg_match('/(event|events|competition|hackathon|schedule|open|upcoming|स्पर्धा|कार्यक्रम|इव्हेंट|वेळापत्रक)/u', $lower)) {
            $events = [];
            try {
                $events = $this->db->table('events e')
                    ->select('e.title, e.status, e.venue, e.start_date')
                    ->where('e.deleted_at IS NULL', null, false)
                    ->orderBy('e.start_date', 'ASC')
                    ->limit(6)
                    ->get()
                    ->getResultArray();
            } catch (\Throwable $e) {
            }

            if ($events === []) {
                return [
                    match ($lang) {
                        'mr'    => 'सध्या कोणतीही स्पर्धा प्रकाशित नाही.',
                        'hi'    => 'अभी कोई पब्लिक इवेंट लाइव नहीं है।',
                        default => 'No public events are live right now.',
                    },
                    true,
                ];
            }

            $lines = array_map(static fn ($ev) => '- **' . $ev['title'] . '** — ' . $ev['venue'] . ' · ' . date('d M Y', strtotime((string) $ev['start_date'])), $events);
            return [implode("\n", $lines), true];
        }

        if (preg_match('/(register|signup|join|team|kyc|otp|नोंदणी|रजिस्टर)/u', $lower)) {
            return [
                match ($lang) {
                    'mr'    => 'नोंदणीसाठी `/register` उघडा आणि 6-अंकी OTP ने पडताळणी करा.',
                    'hi'    => 'रजिस्टर करने के लिए `/register` खोलें और 6-अंकीय OTP से वेरिफाई करें।',
                    default => 'Open `/register`, fill in your details, and verify with the 6-digit OTP.',
                },
                false,
            ];
        }

        if (preg_match('/(certificate|verify|qr|प्रमाणपत्र|सर्टिफिकेट)/u', $lower)) {
            return [
                match ($lang) {
                    'mr'    => 'प्रमाणपत्र तपासण्यासाठी `/verify-certificate` वर UID किंवा QR वापरा.',
                    'hi'    => 'सर्टिफिकेट जांचने के लिए `/verify-certificate` पर UID या QR स्कैन करें।',
                    default => 'Open `/verify-certificate` and enter the Certificate UID or scan the QR code.',
                },
                false,
            ];
        }

        return [
            match ($lang) {
                'mr'    => 'कृपया इव्हेंट्स, नोंदणी, प्रमाणपत्र, PDF अहवाल किंवा इमेज बद्दल विचारा.',
                'hi'    => 'कृपया इवेंट्स, रजिस्ट्रेशन, सर्टिफिकेट, PDF रिपोर्ट या इमेज के बारे में पूछें।',
                default => 'Ask me about events, registration, certificates, PDF reports, or generating an image.',
            },
            false,
        ];
    }

    /**
     * Generate 3 custom, prompt-tailored event design concepts (logos, emblems, banners).
     * Tries Pollinations AI for a raster concept when available and always delivers
     * distinct vector SVG designs matched to the requested event name, theme, and colors.
     *
     * @return list<array{title: string, subtitle: string, url: string, format: string}>
     */
    private function generateEventDesignConcepts(string $prompt): array
    {
        $spec    = $this->parseDesignSpec($prompt);
        $concepts = [];

        // Optional real AI raster image via Pollinations (short timeout; skips cleanly if rate-limited)
        $aiImg = $this->tryPollinationsImage($spec['ai_prompt'], $spec['seed']);
        if ($aiImg !== null) {
            $concepts[] = [
                'title'    => 'AI Concept · ' . $spec['title'],
                'subtitle' => 'AI Rendered Artwork',
                'url'      => $aiImg,
                'format'   => 'jpg',
            ];
        }

        // Concept A: Geometric Crest / Emblem Logo (Square 900x900)
        $concepts[] = [
            'title'    => $spec['title'] . ' — Emblem Crest',
            'subtitle' => $spec['category'] . ' Badge',
            'url'      => $this->buildVectorLogoSvg($spec, 'crest'),
            'format'   => 'svg',
        ];

        // Concept B: Modern Monogram & Mark (Square 900x900)
        $concepts[] = [
            'title'    => $spec['title'] . ' — Modern Mark',
            'subtitle' => 'Minimal Monogram Logo',
            'url'      => $this->buildVectorLogoSvg($spec, 'monogram'),
            'format'   => 'svg',
        ];

        // Concept C: Event Stage Banner / Poster (Wide 1200x675)
        if (count($concepts) < 3) {
            $concepts[] = [
                'title'    => $spec['title'] . ' — Stage Banner',
                'subtitle' => 'Event Poster & Header',
                'url'      => $this->buildVectorBannerSvg($spec),
                'format'   => 'svg',
            ];
        }

        return array_slice($concepts, 0, 3);
    }

    private function tryPollinationsImage(string $aiPrompt, int $seed): ?string
    {
        if (! function_exists('curl_init')) {
            return null;
        }
        $url = 'https://image.pollinations.ai/prompt/' . rawurlencode($aiPrompt)
            . '?width=768&height=512&nologo=true&seed=' . $seed;

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_HTTPHEADER     => ['Accept: image/jpeg,image/png,*/*'],
        ]);
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $mime = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);

        if ($code === 200 && is_string($raw) && strlen($raw) > 4096 && str_starts_with(strtolower($mime), 'image/')) {
            $cleanMime = explode(';', $mime)[0];
            return 'data:' . trim($cleanMime) . ';base64,' . base64_encode($raw);
        }
        return null;
    }

    private function parseDesignSpec(string $prompt): array
    {
        $lower = mb_strtolower($prompt);

        // Extract quoted title first if user gave one, otherwise strip command/filler words
        $title = '';
        if (preg_match('/["\']([^"\']{2,40})["\']/', $prompt, $qm)) {
            $title = trim($qm[1]);
        } else {
            $cleaned = preg_replace(
                '/\b(please|can you|could you|generate|create|make|draw|design|render|new|another|more|variations?|concepts?|the|a|an|image|img|photo|picture|poster|banner|logo|emblem|badge|flyer|art|of|for|me|my|our|next|upcoming|event|evenyt|evnt|fest|competition|in|with|style|colors?|theme|and|blue|cyan|red|crimson|green|emerald|gold|yellow|purple|violet|orange|dark|light|black|white)\b/iu',
                ' ',
                $prompt
            );
            $cleaned = preg_replace('/[^A-Za-z0-9\s&+\-]/u', ' ', (string) $cleaned);
            $cleaned = trim(preg_replace('/\s+/', ' ', $cleaned));
            if ($cleaned !== '') {
                $words = array_slice(explode(' ', $cleaned), 0, 4);
                $title = implode(' ', $words);
            }
        }
        if ($title === '') {
            $title = 'TECHFEST';
        }
        $title = mb_strtoupper(mb_strimwidth($title, 0, 22, ''));

        // Monogram letters (1-3 chars)
        $parts    = preg_split('/\s+/', trim($title)) ?: [$title];
        $initials = count($parts) >= 2
            ? strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1) . (isset($parts[2]) ? substr($parts[2], 0, 1) : ''))
            : strtoupper(substr(preg_replace('/[^A-Z0-9]/', '', $title) ?: 'TF', 0, 2));

        // Category & icon motif detection
        $icon     = 'spark';
        $category = 'INNOVATION & TECH';
        if (preg_match('/(hack|code|coding|dev|software|program|tech|cyber|data)/i', $lower)) {
            $icon     = 'circuit';
            $category = 'TECH & HACKATHON';
        } elseif (preg_match('/(robot|mech|hardware|drone|iot|auto)/i', $lower)) {
            $icon     = 'gear';
            $category = 'ROBOTICS & ENGINEERING';
        } elseif (preg_match('/(esport|game|gaming|lan|valorant|arena)/i', $lower)) {
            $icon     = 'shield';
            $category = 'ESPORTS TOURNAMENT';
        } elseif (preg_match('/(ai|ml|neural|quantum|brain)/i', $lower)) {
            $icon     = 'neural';
            $category = 'AI & FUTURE TECH';
        } elseif (preg_match('/(startup|pitch|business|summit|mun|quiz|symposium)/i', $lower)) {
            $icon     = 'crown';
            $category = 'SUMMIT & CHALLENGE';
        }

        // Color palette selection (respects user-requested color or varies by seed)
        $palettes = [
            ['bg1' => '#090D1A', 'bg2' => '#111B36', 'p1' => '#00E5FF', 'p2' => '#6366F1', 'txt' => '#F8FAFC', 'name' => 'cyber'],
            ['bg1' => '#120914', 'bg2' => '#26102B', 'p1' => '#F43F5E', 'p2' => '#FB923C', 'txt' => '#FFF7ED', 'name' => 'solar'],
            ['bg1' => '#081412', 'bg2' => '#0F2924', 'p1' => '#10B981', 'p2' => '#38BDF8', 'txt' => '#ECFDF5', 'name' => 'emerald'],
            ['bg1' => '#110E08', 'bg2' => '#241C0C', 'p1' => '#F59E0B', 'p2' => '#EF4444', 'txt' => '#FFFBEB', 'name' => 'gold'],
            ['bg1' => '#0F0B1A', 'bg2' => '#21143B', 'p1' => '#A855F7', 'p2' => '#EC4899', 'txt' => '#FAF5FF', 'name' => 'violet'],
            ['bg1' => '#0B0B10', 'bg2' => '#1A1116', 'p1' => '#D9222A', 'p2' => '#F59E0B', 'txt' => '#F2F2ED', 'name' => 'crimson'],
        ];

        $palIdx = abs(crc32($prompt . microtime(false))) % count($palettes);
        if (str_contains($lower, 'blue') || str_contains($lower, 'cyan')) {
            $palIdx = 0;
        } elseif (str_contains($lower, 'orange') || str_contains($lower, 'sunset')) {
            $palIdx = 1;
        } elseif (str_contains($lower, 'green') || str_contains($lower, 'emerald')) {
            $palIdx = 2;
        } elseif (str_contains($lower, 'gold') || str_contains($lower, 'yellow')) {
            $palIdx = 3;
        } elseif (str_contains($lower, 'purple') || str_contains($lower, 'violet')) {
            $palIdx = 4;
        } elseif (str_contains($lower, 'red') || str_contains($lower, 'crimson')) {
            $palIdx = 5;
        }

        $palette = $palettes[$palIdx];
        $seed    = random_int(100, 999999);

        return [
            'title'     => $title,
            'initials'  => $initials,
            'category'  => $category,
            'icon'      => $icon,
            'palette'   => $palette,
            'seed'      => $seed,
            'ai_prompt' => "modern vector logo emblem for {$title} college event, {$category}, clean geometric icon, {$palette['name']} colors, dark background, sharp professional graphic design",
        ];
    }

    private function buildIconMarkup(string $icon, string $c1, string $c2): string
    {
        return match ($icon) {
            'circuit' => '<g fill="none" stroke="' . $c1 . '" stroke-width="6" stroke-linecap="round" stroke-linejoin="round">'
                . '<polyline points="355,250 315,295 355,340"/>'
                . '<polyline points="445,250 485,295 445,340"/>'
                . '<line x1="415" y1="235" x2="385" y2="355" stroke="' . $c2 . '"/>'
                . '<circle cx="315" cy="295" r="7" fill="' . $c1 . '"/>'
                . '<circle cx="485" cy="295" r="7" fill="' . $c1 . '"/>'
                . '</g>',
            'gear' => '<g fill="none" stroke="' . $c1 . '" stroke-width="6">'
                . '<circle cx="400" cy="295" r="46"/>'
                . '<circle cx="400" cy="295" r="18" stroke="' . $c2 . '"/>'
                . '<line x1="400" y1="232" x2="400" y2="250"/><line x1="400" y1="340" x2="400" y2="358"/>'
                . '<line x1="337" y1="295" x2="355" y2="295"/><line x1="445" y1="295" x2="463" y2="295"/>'
                . '<line x1="355" y1="250" x2="368" y2="263"/><line x1="432" y1="327" x2="445" y2="340"/>'
                . '<line x1="445" y1="250" x2="432" y2="263"/><line x1="368" y1="327" x2="355" y2="340"/>'
                . '</g>',
            'shield' => '<g fill="none" stroke="' . $c1 . '" stroke-width="6" stroke-linejoin="round">'
                . '<path d="M400 228 L462 252 V302 C462 340 434 366 400 378 C366 366 338 340 338 302 V252 Z"/>'
                . '<polygon points="400,262 412,290 442,290 418,308 426,336 400,320 374,336 382,308 358,290 388,290" fill="' . $c2 . '" stroke="none"/>'
                . '</g>',
            'neural' => '<g stroke="' . $c1 . '" stroke-width="3.5" fill="' . $c2 . '">'
                . '<line x1="340" y1="265" x2="400" y2="245"/><line x1="340" y1="265" x2="400" y2="295"/><line x1="340" y1="325" x2="400" y2="295"/>'
                . '<line x1="340" y1="325" x2="400" y2="345"/><line x1="400" y1="245" x2="460" y2="295"/><line x1="400" y1="295" x2="460" y2="295"/>'
                . '<line x1="400" y1="345" x2="460" y2="295"/>'
                . '<circle cx="340" cy="265" r="9"/><circle cx="340" cy="325" r="9"/>'
                . '<circle cx="400" cy="245" r="9"/><circle cx="400" cy="295" r="11" fill="' . $c1 . '"/><circle cx="400" cy="345" r="9"/>'
                . '<circle cx="460" cy="295" r="10"/>'
                . '</g>',
            'crown' => '<g fill="none" stroke="' . $c1 . '" stroke-width="6" stroke-linejoin="round">'
                . '<path d="M335 335 L350 262 L382 295 L400 245 L418 295 L450 262 L465 335 Z"/>'
                . '<line x1="335" y1="352" x2="465" y2="352" stroke="' . $c2 . '"/>'
                . '</g>',
            default => '<g fill="none" stroke="' . $c1 . '" stroke-width="5.5" stroke-linejoin="round">'
                . '<polygon points="400,232 454,264 454,328 400,360 346,328 346,264"/>'
                . '<polygon points="400,258 430,296 400,334 370,296" fill="' . $c2 . '" stroke="none"/>'
                . '</g>',
        };
    }

    private function buildVectorLogoSvg(array $spec, string $variant): string
    {
        $p        = $spec['palette'];
        $title    = htmlspecialchars($spec['title'], ENT_QUOTES, 'UTF-8');
        $initials = htmlspecialchars($spec['initials'], ENT_QUOTES, 'UTF-8');
        $cat      = htmlspecialchars($spec['category'], ENT_QUOTES, 'UTF-8');
        $iconSvg  = $this->buildIconMarkup($spec['icon'], $p['p1'], $p['p2']);
        $fontSize = mb_strlen($spec['title']) > 12 ? 48 : 62;

        if ($variant === 'monogram') {
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 800" width="900" height="900">'
                . '<defs>'
                . '<linearGradient id="bgM" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="' . $p['bg2'] . '"/><stop offset="100%" stop-color="' . $p['bg1'] . '"/></linearGradient>'
                . '<linearGradient id="accM" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="' . $p['p1'] . '"/><stop offset="100%" stop-color="' . $p['p2'] . '"/></linearGradient>'
                . '</defs>'
                . '<rect width="800" height="800" rx="48" fill="url(#bgM)"/>'
                . '<circle cx="400" cy="310" r="220" fill="' . $p['p1'] . '" opacity="0.10"/>'
                . '<circle cx="400" cy="310" r="158" fill="none" stroke="url(#accM)" stroke-width="5" stroke-dasharray="18 10"/>'
                . '<rect x="275" y="185" width="250" height="250" rx="56" transform="rotate(45 400 310)" fill="' . $p['bg1'] . '" stroke="url(#accM)" stroke-width="6"/>'
                . '<text x="400" y="342" text-anchor="middle" font-family="Arial Black, Impact, sans-serif" font-weight="900" font-size="112" fill="' . $p['txt'] . '" letter-spacing="4">' . $initials . '</text>'
                . '<line x1="210" y1="535" x2="590" y2="535" stroke="url(#accM)" stroke-width="3" opacity="0.7"/>'
                . '<text x="400" y="608" text-anchor="middle" font-family="Arial Black, sans-serif" font-weight="900" font-size="' . $fontSize . '" fill="' . $p['txt'] . '" letter-spacing="6">' . $title . '</text>'
                . '<text x="400" y="656" text-anchor="middle" font-family="monospace" font-weight="700" font-size="20" fill="' . $p['p1'] . '" letter-spacing="6">' . $cat . '</text>'
                . '</svg>';
            return 'data:image/svg+xml;base64,' . base64_encode($svg);
        }

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 800" width="900" height="900">'
            . '<defs>'
            . '<radialGradient id="glowC" cx="50%" cy="38%" r="55%"><stop offset="0%" stop-color="' . $p['p1'] . '" stop-opacity="0.32"/><stop offset="100%" stop-color="' . $p['bg1'] . '" stop-opacity="0"/></radialGradient>'
            . '<linearGradient id="accC" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="' . $p['p1'] . '"/><stop offset="100%" stop-color="' . $p['p2'] . '"/></linearGradient>'
            . '</defs>'
            . '<rect width="800" height="800" rx="48" fill="' . $p['bg1'] . '"/>'
            . '<rect width="800" height="800" rx="48" fill="url(#glowC)"/>'
            . '<g stroke="' . $p['txt'] . '" stroke-opacity="0.06" stroke-width="1">'
            . '<line x1="160" y1="0" x2="160" y2="800"/><line x1="320" y1="0" x2="320" y2="800"/><line x1="480" y1="0" x2="480" y2="800"/><line x1="640" y1="0" x2="640" y2="800"/>'
            . '<line x1="0" y1="160" x2="800" y2="160"/><line x1="0" y1="320" x2="800" y2="320"/><line x1="0" y1="480" x2="800" y2="480"/><line x1="0" y1="640" x2="800" y2="640"/>'
            . '</g>'
            . '<polygon points="400,115 562,208 562,394 400,487 238,394 238,208" fill="' . $p['bg2'] . '" stroke="url(#accC)" stroke-width="7"/>'
            . '<polygon points="400,145 536,223 536,379 400,457 264,379 264,223" fill="none" stroke="' . $p['txt'] . '" stroke-opacity="0.22" stroke-width="2"/>'
            . $iconSvg
            . '<rect x="190" y="535" width="420" height="4" rx="2" fill="url(#accC)"/>'
            . '<text x="400" y="612" text-anchor="middle" font-family="Arial Black, Impact, sans-serif" font-weight="900" font-size="' . $fontSize . '" fill="' . $p['txt'] . '" letter-spacing="5">' . $title . '</text>'
            . '<text x="400" y="660" text-anchor="middle" font-family="monospace" font-weight="700" font-size="20" fill="' . $p['p1'] . '" letter-spacing="5">' . $cat . '</text>'
            . '</svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    private function buildVectorBannerSvg(array $spec): string
    {
        $p        = $spec['palette'];
        $title    = htmlspecialchars($spec['title'], ENT_QUOTES, 'UTF-8');
        $cat      = htmlspecialchars($spec['category'], ENT_QUOTES, 'UTF-8');
        $fontSize = mb_strlen($spec['title']) > 13 ? 72 : 94;

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 675" width="1200" height="675">'
            . '<defs>'
            . '<linearGradient id="bgB" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="' . $p['bg1'] . '"/><stop offset="100%" stop-color="' . $p['bg2'] . '"/></linearGradient>'
            . '<linearGradient id="accB" x1="0" y1="0" x2="1" y2="0"><stop offset="0%" stop-color="' . $p['p1'] . '"/><stop offset="100%" stop-color="' . $p['p2'] . '"/></linearGradient>'
            . '</defs>'
            . '<rect width="1200" height="675" fill="url(#bgB)"/>'
            . '<polygon points="0,0 520,0 320,675 0,675" fill="' . $p['p1'] . '" opacity="0.14"/>'
            . '<polygon points="920,0 1200,0 1200,675 740,675" fill="' . $p['p2'] . '" opacity="0.16"/>'
            . '<circle cx="960" cy="338" r="240" fill="none" stroke="' . $p['p1'] . '" stroke-opacity="0.32" stroke-width="3"/>'
            . '<circle cx="960" cy="338" r="170" fill="none" stroke="' . $p['p2'] . '" stroke-opacity="0.45" stroke-width="2" stroke-dasharray="14 10"/>'
            . '<rect x="76" y="135" width="290" height="36" rx="4" fill="' . $p['p1'] . '" fill-opacity="0.18" stroke="' . $p['p1'] . '"/>'
            . '<text x="221" y="159" text-anchor="middle" font-family="monospace" font-weight="700" font-size="16" fill="' . $p['txt'] . '" letter-spacing="3">OFFICIAL EVENT</text>'
            . '<text x="76" y="305" font-family="Arial Black, Impact, sans-serif" font-weight="900" font-size="' . $fontSize . '" fill="' . $p['txt'] . '" letter-spacing="3">' . $title . '</text>'
            . '<rect x="76" y="340" width="160" height="6" rx="3" fill="url(#accB)"/>'
            . '<text x="76" y="405" font-family="monospace" font-weight="700" font-size="24" fill="' . $p['p1'] . '" letter-spacing="5">' . $cat . '</text>'
            . '<text x="76" y="465" font-family="Arial, sans-serif" font-size="22" fill="' . $p['txt'] . '" opacity="0.78">COMPETE &bull; BUILD &bull; WIN &bull; GET CERTIFIED</text>'
            . '<rect x="76" y="520" width="230" height="52" rx="8" fill="url(#accB)"/>'
            . '<text x="191" y="553" text-anchor="middle" font-family="Arial, sans-serif" font-weight="700" font-size="18" fill="#0B0B10" letter-spacing="2">REGISTER NOW</text>'
            . '</svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }
}

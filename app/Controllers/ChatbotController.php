<?php

namespace App\Controllers;

use App\Models\ChatConversationModel;
use App\Models\ChatMessageModel;
use App\Services\AIProviderService;
use App\Services\ChatbotAssistantService;
use App\Services\ChatPermissionService;
use App\Services\EventDesignService;
use App\Services\QrAndPdfService;

class ChatbotController extends BaseController
{
    public function ask()
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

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
                session_id() ?: 'guest',
                null,
                $langHint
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

    public function deleteThread(string $threadUid)
    {
        $permissions  = new ChatPermissionService();
        $actor        = $permissions->resolveActorFromSession();
        $userId       = ($actor['user_id'] ?? 0) > 0 ? (int) $actor['user_id'] : null;
        $sessionToken = session_id() ?: 'guest';

        $threadModel = new ChatConversationModel();
        if (! $threadModel->deleteOwnedThread($threadUid, $userId, $sessionToken)) {
            return $this->jsonErr('Conversation not found.', 404);
        }

        return $this->jsonOk([
            'deleted'    => true,
            'thread_uid' => $threadUid,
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

        $title = (string) ($record['report_title'] ?: 'OUTPLAY AI Report');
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
            'pageTitle'     => 'OUTPLAY AI Insights Studio',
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
                $images       = (new EventDesignService())->generateEventDesignConcepts($msg);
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

        $metaData = [
            'mode' => 'local_assistant',
            'lang' => $lang,
        ];
        if (! empty($images)) {
            $metaData['images']    = $images;
            $metaData['image_url'] = $imageUrl;
        }

        $messageId = $messageModel->recordTurn([
            'thread_id'     => (int) $thread['id'],
            'user_id'       => $userId,
            'session_token' => $sessionToken !== '' ? $sessionToken : 'guest',
            'user_role'     => $role,
            'user_message'  => $msg,
            'bot_reply'     => $replyText,
            'response_type' => $responseType,
            'report_title'  => $reportTitle,
            'report_html'   => $reportHtml,
            'meta_json'     => json_encode($metaData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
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
            if (preg_match('/\x{0933}|(?:^|[^\p{L}\p{M}\p{N}_])(आहे|आहेत|नाही|नाहीत|माझ्या|माझा|माझी|तुमचा|तुमची|तुमच्या|तुम्ही|मी|मला|काय|कसे|कशी|कसा|कधी|कुठे|सांगा|दाखवा|बघा|मिळवा|कळवा|स्पर्धा|नोंदणी|खर्च|अहवाल|मराठी|तयार|करा|करू|होय|माहिती|इव्हेंट|इव्हेंट्स|वेळापत्रक|प्रमाणपत्र|कृपया|येथे|धन्यवाद|नमस्कार|आणि|किंवा|साठी|मधील|पासून|शकता|हवे|झाले)(?=$|[^\p{L}\p{M}\p{N}_])/u', $msg)) {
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
}

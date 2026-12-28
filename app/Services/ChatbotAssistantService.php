<?php

namespace App\Services;

use App\Models\ChatConversationModel;
use App\Models\ChatMessageModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Coordinates the ChatGPT-like conversational assistant:
 * 1. Resolves session-authoritative user role & permissions
 * 2. Plans intent (general AI, NL-to-SQL database query, report, or refusal)
 * 3. Executes strictly validated, role-scoped read-only SQL / report aggregations
 * 4. Synthesizes grounded, well-formatted conversational responses via LLM
 * 5. Persists multi-turn conversation threads & history
 */
class ChatbotAssistantService
{
    private AIProviderService $ai;
    private ChatPermissionService $permissions;
    private ChatContextService $context;
    private DatabaseQueryService $dbQuery;
    private ReportGenerationService $reports;
    private ChatConversationModel $threads;
    private ChatMessageModel $messages;
    private EventDesignService $designs;

    public function __construct(
        ?AIProviderService $ai = null,
        ?ChatPermissionService $permissions = null,
        ?ChatContextService $context = null,
        ?DatabaseQueryService $dbQuery = null,
        ?ReportGenerationService $reports = null,
        ?ChatConversationModel $threads = null,
        ?ChatMessageModel $messages = null,
        ?BaseConnection $db = null,
        ?EventDesignService $designs = null
    ) {
        $conn              = $db ?? Database::connect();
        $this->ai          = $ai ?? new AIProviderService();
        $this->permissions = $permissions ?? new ChatPermissionService();
        $this->context     = $context ?? new ChatContextService($conn, $this->permissions);
        $this->dbQuery     = $dbQuery ?? new DatabaseQueryService($conn, $this->permissions);
        $this->reports     = $reports ?? new ReportGenerationService($conn, $this->permissions);
        $this->threads     = $threads ?? new ChatConversationModel($conn);
        $this->messages    = $messages ?? new ChatMessageModel($conn);
        $this->designs     = $designs ?? new EventDesignService();
    }

    public function handleMessage(string $userMessage, ?string $threadUid, string $sessionToken, ?array $actorOverride = null, string $langHint = ''): array
    {
        $actor = $actorOverride ?? $this->permissions->resolveActorFromSession();
        $msg   = trim($userMessage);

        if ($msg === '') {
            return ['ok' => false, 'error' => 'Please enter a message.'];
        }

        if (mb_strlen($msg) > 2000) {
            return ['ok' => false, 'error' => 'Message is too long. Please keep it under 2000 characters.'];
        }

        // Verify AI provider is configured before pretending to answer
        if (! $this->ai->isConfigured()) {
            return [
                'ok'         => false,
                'error_code' => 'missing_key',
                'error'      => 'AI Assistant is not configured yet. Please configure Gemini, OpenAI, or local Ollama in Super Admin -> Platform Settings or `.env` and try again.',
            ];
        }

        $userId     = ($actor['user_id'] ?? 0) > 0 ? (int) $actor['user_id'] : null;
        $role       = (string) ($actor['role'] ?? 'guest');
        $targetLang = $this->resolveTargetLanguage($msg, $langHint);

        // Resolve or create conversation thread
        $thread = null;
        if ($threadUid !== null && $threadUid !== '') {
            $thread = $this->threads->findOwnedThread($threadUid, $userId, $sessionToken);
        }
        if (! $thread) {
            $thread = $this->threads->createThread($userId, $sessionToken, $role, $msg);
        }

        $recentTurns  = $this->messages->getRecentContextTurns((int) $thread['id'], 4);
        $historyMsgs  = $this->context->formatHistoryMessages($recentTurns);

        $stickyLang = null;
        if ($recentTurns !== []) {
            for ($i = count($recentTurns) - 1; $i >= 0; $i--) {
                $mJson = json_decode((string) ($recentTurns[$i]['meta_json'] ?? ''), true);
                if (is_array($mJson) && ! empty($mJson['explicit']) && ! empty($mJson['lang'])) {
                    $stickyLang = $this->resolveTargetLanguage('', (string) $mJson['lang']);
                    break;
                }
            }
        }

        if ($stickyLang !== null && ($stickyLang['code'] ?? 'en') !== 'en' && empty($targetLang['explicit'])) {
            $curCode = (string) ($targetLang['code'] ?? 'en');
            if ($curCode === 'en') {
                $targetLang = $stickyLang;
            } elseif ($curCode === 'hi_latn' && ! preg_match('/[\x{0900}-\x{0D7F}]/u', $msg)) {
                // Prevent a single ambiguous Hinglish/English overlap token (e.g. "koi", "bas") from breaking an explicit regional thread lock
                preg_match_all('/\b(kya|tum|aap|kaise|kyu|kyon|bhai|yaar|aaj|kab|kaun|kitna|kahan|mujhe|batao|dikhao|samjhao|chahiye|nahi|haan|namaste|accha|theek|karo|sakte|hoon|raha|rahi|bolo)\b/i', $msg, $hingMatches);
                if (count($hingMatches[0] ?? []) < 2) {
                    $targetLang = $stickyLang;
                }
            }
        }

        // Fast, clean conversational path for pure greetings/pleasantries so stale thread history
        // or complex planner instructions never trigger false permission refusals.
        if ($this->isSimpleGreeting($msg) && empty($targetLang['explicit'])) {
            return $this->handleGreetingTurn($msg, $actor, $thread, $targetLang, $userId, $sessionToken, $role);
        }

        // Instant deterministic answer for exact date/day/time queries (<5ms, zero 2023 training-cutoff hallucination)
        if ($this->isDateOrTimeQuery($msg) && in_array($targetLang['code'] ?? 'en', ['en', 'hi_latn', 'mr_latn'], true)) {
            $dateCode = $targetLang['code'] ?? 'en';
            $dateLine = match ($dateCode) {
                'hi_latn' => 'Aaj ki date **' . date('l, d F Y') . '** hai (Current time: **' . date('h:i A') . ' IST**).',
                'mr_latn' => 'Aajchi tarikh **' . date('l, d F Y') . '** aahe (Vel: **' . date('h:i A') . ' IST**).',
                default   => "Today's date is **" . date('l, d F Y') . "** (Current time: **" . date('h:i A') . " IST**).",
            };

            return $this->recordDirectSystemTurn(
                $msg,
                $thread,
                $targetLang,
                $userId,
                $sessionToken,
                $role,
                $dateLine
            );
        }

        // Confidentiality guard before any fast-path
        if (in_array($role, ['student', 'guest'], true) && $this->isConfidentialAdminDataRequest($msg)) {
            $denied = $role === 'guest'
                ? 'Access is not permitted for guests. Please sign in first — confidential platform data such as participant lists, expenses, and administrative PDF reports is restricted to authorized organizers.'
                : 'You are not permitted to access confidential data such as participant lists, other students\' private details, platform expenses, expense PDF downloads, or audit logs. I can help you with general questions, approved events, your own lab allocation, and deadlines.';
            $msgId = $this->messages->recordTurn([
                'thread_id'     => (int) $thread['id'],
                'user_id'       => $userId,
                'session_token' => $sessionToken !== '' ? $sessionToken : 'guest',
                'user_role'     => $role,
                'user_message'  => $msg,
                'bot_reply'     => $denied,
                'response_type' => 'error',
                'meta_json'     => json_encode(['mode' => 'unauthorized', 'lang' => $targetLang['code']], JSON_UNESCAPED_UNICODE),
            ]);
            $this->threads->touchThread((int) $thread['id'], $msg);
            return [
                'ok'            => true,
                'message_id'    => $msgId,
                'thread_uid'    => $thread['thread_uid'],
                'reply'         => $denied,
                'response_type' => 'error',
                'images'        => [],
                'data_grounded' => false,
            ];
        }

        // Fast RBAC guard & direct image generation for explicit image/logo/poster/banner requests
        if ($this->isExplicitImageGenerationRequest($msg)) {
            if (! $this->permissions->canGenerateImages($actor)) {
                $imgDenied = $role === 'guest'
                    ? 'Access restricted: Guests cannot generate event images or logos. Please sign in as a College President, Teacher / Coordinator, or Super Admin.'
                    : 'Access restricted: Only logged-in College President, Teacher / Coordinator, or Super Admin accounts have access to generate event images and logos.';

                return $this->recordUnauthorizedTurn(
                    $msg,
                    $thread,
                    $targetLang,
                    $userId,
                    $sessionToken,
                    $role,
                    $imgDenied
                );
            }

            if (! $this->ai->hasHttpTransport()) {
                $imgRes      = $this->ai->generateImage($msg);
                $externalUrl = (! empty($imgRes['ok']) && ! empty($imgRes['image_url']))
                    ? (string) $imgRes['image_url']
                    : null;
                $images = $this->designs->generateEventDesignConcepts($msg, $externalUrl);
                if ($images !== []) {
                    $imageUrl = (string) ($images[0]['url'] ?? '');
                    $status   = $this->ai->getStatus();
                    $replyText = $this->enforceLockedLanguageOutput(
                        'Here are the generated event visual concepts below. Click **PNG** or **SVG** on any card to download, or tell me the event title and theme to customize further.',
                        $targetLang,
                        true
                    );
                    $meta = [
                        'mode'           => 'image',
                        'provider'       => $status['provider'] ?? 'outplay_design_studio',
                        'model'          => $status['model'] ?? '',
                        'lang'           => $targetLang['code'],
                        'images'         => $images,
                        'image_url'      => $imageUrl,
                        'image_provider' => $externalUrl !== null
                            ? (string) ($imgRes['provider'] ?? 'external')
                            : 'outplay_design_studio',
                    ];
                    $messageId = $this->messages->recordTurn([
                        'thread_id'     => (int) $thread['id'],
                        'user_id'       => $userId,
                        'session_token' => $sessionToken !== '' ? $sessionToken : 'guest',
                        'user_role'     => $role,
                        'user_message'  => $msg,
                        'bot_reply'     => $replyText,
                        'response_type' => 'image',
                        'report_title'  => null,
                        'report_html'   => null,
                        'meta_json'     => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ]);
                    $this->threads->touchThread((int) $thread['id'], $msg);
                    $updatedThread = $this->threads->find((int) $thread['id']);

                    return [
                        'ok'            => true,
                        'message_id'    => $messageId,
                        'thread_uid'    => $thread['thread_uid'],
                        'thread_title'  => $updatedThread['title'] ?? $thread['title'],
                        'reply'         => $replyText,
                        'response_type' => 'image',
                        'report_title'  => null,
                        'report_html'   => null,
                        'image_url'     => $imageUrl,
                        'images'        => $images,
                        'data_grounded' => false,
                    ];
                }
            }
        }

        // Fast 1-step ChatGPT + OUTPLAY How-To path for open questions and platform guidance
        if ($this->isPureGeneralChatGptQuery($msg, $recentTurns) || $this->isPlatformHowToQuery($msg)) {
            return $this->handleDirectChatGptTurn($msg, $actor, $thread, $historyMsgs, $targetLang, $userId, $sessionToken, $role);
        }

        $schemaPrompt = $this->context->buildSchemaContext($actor, $msg);

        // Fast 1-step DB paths for frequent participant/organizer/admin lookups (eliminates 30s Stage 1 Planner!)
        if ($role === 'student' && $this->looksLikeLabAllocationQuery($msg)) {
            $fastLab = $this->runSingleStepSqlAnswer(
                $msg,
                'SELECT e.title AS event_title, l.name AS lab_name, l.room_code, l.building, l.floor, ls.seat_label, ls.system_code, la.status, la.allocated_at FROM laboratory_allocations la INNER JOIN laboratories l ON l.id = la.laboratory_id LEFT JOIN laboratory_seats ls ON ls.id = la.seat_id LEFT JOIN events e ON e.id = la.event_id ORDER BY la.allocated_at DESC LIMIT 10',
                'Your Allocated Laboratory & Seat',
                $actor,
                $thread,
                $targetLang,
                $userId,
                $sessionToken,
                $role,
                'If rows are empty, politely state that no lab seat has been assigned yet and point them to /laboratories/viewer.'
            );
            if ($fastLab !== null) {
                return $fastLab;
            }
        }

        if (($multiThreshold = $this->extractMultiCompetitionThreshold($msg)) !== null) {
            if (in_array($role, ['student', 'guest'], true)) {
                return $this->recordUnauthorizedTurn(
                    $msg,
                    $thread,
                    $targetLang,
                    $userId,
                    $sessionToken,
                    $role,
                    'You are not permitted to view cross-student participation lists. Ask about approved events, your own registrations, lab allocation, or deadlines.'
                );
            }
            $fastMulti = $this->runSingleStepSqlAnswer(
                $msg,
                "SELECT u.name AS student_name, COALESCE(c.name, 'N/A') AS college_name, COUNT(DISTINCT r.event_id) AS competitions FROM registrations r INNER JOIN users u ON u.id = r.user_id LEFT JOIN colleges c ON c.id = u.college_id GROUP BY u.id, u.name, c.name HAVING COUNT(DISTINCT r.event_id) > {$multiThreshold} ORDER BY competitions DESC, u.name ASC LIMIT 30",
                "Students in > {$multiThreshold} Competition(s)",
                $actor,
                $thread,
                $targetLang,
                $userId,
                $sessionToken,
                $role,
                "If rows is empty, clearly state that no students currently have more than {$multiThreshold} competition registration(s) in the database."
            );
            if ($fastMulti !== null) {
                return $fastMulti;
            }
        }

        if ($this->looksLikeDeadlineQuery($msg)) {
            $fastDl = $this->runSingleStepSqlAnswer(
                $msg,
                'SELECT e.title AS event_title, e.registration_deadline, e.start_date, er.round_number, er.round_name, er.submission_deadline, er.status AS round_status FROM events e LEFT JOIN event_rounds er ON er.event_id = e.id ORDER BY e.start_date ASC, er.round_number ASC LIMIT 15',
                'Authorized Event & Round Deadlines',
                $actor,
                $thread,
                $targetLang,
                $userId,
                $sessionToken,
                $role
            );
            if ($fastDl !== null) {
                return $fastDl;
            }
        }

        if (preg_match('/[a-z]/i', $msg) && $this->looksLikeSimpleEventsListQuery($msg)) {
            $fastEv = $this->runSingleStepSqlAnswer(
                $msg,
                'SELECT e.id, e.title, e.event_type, e.venue, e.start_date, e.registration_deadline, e.status FROM events e ORDER BY e.start_date DESC LIMIT 12',
                'Authorized Platform Events',
                $actor,
                $thread,
                $targetLang,
                $userId,
                $sessionToken,
                $role
            );
            if ($fastEv !== null) {
                return $fastEv;
            }
        }

        // Stage 1: Intent planning, general reply, or SQL/report planning
        $plannerSystem = $this->buildPlannerSystemPrompt($actor, $schemaPrompt, $targetLang['rule']);
        $plannerMsgs   = array_merge($historyMsgs, [['role' => 'user', 'content' => $msg]]);

        $planRes = $this->ai->chatCompletion($plannerSystem, $plannerMsgs, [
            'json'        => true,
            'temperature' => 0.15,
            'max_tokens'  => 280,
        ]);

        if (! $planRes['ok']) {
            return [
                'ok'         => false,
                'thread_uid' => $thread['thread_uid'],
                'error_code' => $planRes['error_code'] ?? 'provider_error',
                'error'      => $planRes['error'] ?? 'Unable to reach the AI provider right now.',
            ];
        }

        $plan = $this->ai->extractJson((string) $planRes['content']);
        if (! is_array($plan) || empty($plan['mode'])) {
            $rawContent = trim((string) ($planRes['content'] ?? ''));
            if ($rawContent !== '' && ! str_starts_with($rawContent, '{')) {
                $plan = ['mode' => 'general', 'direct_reply' => $rawContent];
            } else {
                $fallbackChat = $this->ai->chatCompletion(
                    "You are the OUTPLAY Intelligent AI Assistant (like ChatGPT). {$targetLang['rule']} Answer the user's question directly, warmly, and clearly in natural conversation without returning JSON.",
                    $plannerMsgs,
                    ['temperature' => 0.45, 'max_tokens' => 900]
                );
                if (! empty($fallbackChat['ok']) && trim((string) ($fallbackChat['content'] ?? '')) !== '') {
                    $plan = ['mode' => 'general', 'direct_reply' => trim((string) $fallbackChat['content'])];
                } else {
                    return [
                        'ok'         => false,
                        'thread_uid' => $thread['thread_uid'],
                        'error_code' => 'invalid_response',
                        'error'      => 'The AI provider returned an unreadable planning response. Please try asking again.',
                    ];
                }
            }
        }

        $mode         = strtolower((string) $plan['mode']);
        $replyText    = '';
        $responseType = 'text';
        $reportTitle  = null;
        $reportHtml   = null;
        $imageUrl     = null;
        $images       = [];
        $meta         = [
            'mode'     => $mode,
            'provider' => $planRes['provider'] ?? '',
            'model'    => $planRes['model'] ?? '',
            'lang'     => $targetLang['code'],
        ];

        // Promote image-visibility follow-ups ("where is the image", "cant see") or hallucinated fake Markdown image URLs
        // when authorized; strictly block Student/Guest image generation even if LLM picks "general";
        // conversely, demote accidental image mode from smaller local models when no visual keyword or context exists.
        $followUpVisualPrompt = $this->detectImageFollowUpPrompt($msg, $recentTurns);
        $hasVisualKeyword     = (bool) preg_match('/\b(images?|imgs?|iamges?|photos?|pictures?|posters?|banners?|logos?|emblems?|badges?|flyers?|art|artwork|illustrations?|draw|sketch|designs?|visuals?|icons?)\b|चित्र|फोटो|इमेज|तस्वीर/iu', $msg);
        $isExplicitVisual     = $this->isExplicitImageGenerationRequest($msg);
        $plannedDirectReply   = (string) ($plan['direct_reply'] ?? '');
        $hasMarkdownFakeImg   = (bool) preg_match('/!\[[^\]]*\]\([^)]*\)/u', $plannedDirectReply);

        if (! $this->permissions->canGenerateImages($actor) && ($isExplicitVisual || $followUpVisualPrompt !== null || $hasMarkdownFakeImg)) {
            $mode                        = 'unauthorized';
            $meta['mode']                = 'unauthorized';
            $plan['unauthorized_reason'] = $role === 'guest'
                ? 'Access restricted: Guests cannot generate event images or logos. Please sign in as a College President, Teacher / Coordinator, or Super Admin.'
                : 'Access restricted: Only logged-in College President, Teacher / Coordinator, or Super Admin accounts have access to generate event images and logos.';
        } elseif ($mode === 'general' && ($followUpVisualPrompt !== null || $isExplicitVisual || $hasMarkdownFakeImg) && $this->permissions->canGenerateImages($actor)) {
            $mode         = 'image';
            $meta['mode'] = 'image';
        } elseif ($mode === 'image' && $followUpVisualPrompt === null && ! $hasVisualKeyword && ! $isExplicitVisual) {
            $mode         = 'general';
            $meta['mode'] = 'general';
        }

        // Super Admin has full access — never allow a small model to falsely return mode=unauthorized for super_admin
        if ($role === 'super_admin' && $mode === 'unauthorized') {
            $mode         = 'general';
            $meta['mode'] = 'general';
            unset($plan['unauthorized_reason']);
            $plan['direct_reply'] = '';
        }

        // Enforce strict confidential boundaries for Participants (student) & Guests even if LLM tries general/database
        if (in_array($role, ['student', 'guest'], true) && $mode !== 'image' && $this->isConfidentialAdminDataRequest($msg)) {
            $mode                        = 'unauthorized';
            $meta['mode']                = 'unauthorized';
            $plan['unauthorized_reason'] = $role === 'guest'
                ? 'Access is not permitted for guests. Please sign in first — confidential platform data such as participant lists, expenses, and administrative PDF reports is restricted to authorized organizers.'
                : 'You are not permitted to access confidential data such as participant lists, other students\' private details, platform expenses, expense PDF downloads, or audit logs. I can help you with general questions, approved events, your own lab allocation, and deadlines.';
        }

        if ($mode === 'unauthorized') {
            $replyText    = trim((string) ($plan['unauthorized_reason'] ?? '')) ?: 'Sorry, you are not authorized to access that information with your current role permissions.';
            $responseType = 'error';
        } elseif ($mode === 'image') {
            if (! $this->permissions->canGenerateImages($actor)) {
                $replyText    = 'Access restricted: Only logged-in College President, Teacher / Coordinator, or Super Admin accounts have access to event image & logo generation.';
                $responseType = 'error';
            } else {
                $imgPrompt   = trim((string) ($plan['image_prompt'] ?? '')) ?: ($followUpVisualPrompt ?? $msg);
                $imgRes      = $this->ai->generateImage($imgPrompt);
                $externalUrl = (! empty($imgRes['ok']) && ! empty($imgRes['image_url']))
                    ? (string) $imgRes['image_url']
                    : null;

                $images = $this->designs->generateEventDesignConcepts($imgPrompt, $externalUrl);
                if ($images !== []) {
                    $imageUrl               = (string) ($images[0]['url'] ?? '');
                    $responseType           = 'image';
                    $meta['images']         = $images;
                    $meta['image_url']      = $imageUrl;
                    $meta['image_provider'] = $externalUrl !== null
                        ? (string) ($imgRes['provider'] ?? 'external')
                        : 'outplay_design_studio';

                    $plannedReply = trim((string) preg_replace('/!\[[^\]]*\]\([^)]*\)/u', '', (string) ($plan['direct_reply'] ?? '')));
                    $hasFakeUrl   = (bool) preg_match('/\bhttps?:\/\/yourserver\.com\b|\bhttps?:\/\/example\.com\b/i', $plannedReply);
                    if (
                        $plannedReply !== ''
                        && ! $hasFakeUrl
                        && ! preg_match('/\b(sorry|unable|cannot|can\'t|technical|could not|apolog|क्षम|माफ|नहीं हो पा)\b/iu', $plannedReply)
                    ) {
                        $replyText = $plannedReply;
                    } else {
                        $replyText = 'Here are the generated event visual concepts below. Click **PNG** or **SVG** on any card to download, or tell me the event title and theme to customize further.';
                    }
                } else {
                    $replyText    = 'Unable to render an image for that prompt right now. Please try specifying an event title or poster style.';
                    $responseType = 'error';
                }
            }
        } elseif ($mode === 'general') {
            $safetySql     = null;
            $safetyPurpose = 'Authorized Platform Data';
            if ($role === 'student' && $this->looksLikeLabAllocationQuery($msg)) {
                $safetySql     = 'SELECT e.title AS event_title, l.name AS lab_name, l.room_code, l.building, l.floor, ls.seat_label, ls.system_code, la.status, la.allocated_at FROM laboratory_allocations la INNER JOIN laboratories l ON l.id = la.laboratory_id LEFT JOIN laboratory_seats ls ON ls.id = la.seat_id LEFT JOIN events e ON e.id = la.event_id ORDER BY la.allocated_at DESC LIMIT 10';
                $safetyPurpose = 'Your Allocated Laboratory & Seat';
            } elseif ($this->looksLikeDeadlineQuery($msg)) {
                $safetySql     = 'SELECT e.title AS event_title, e.registration_deadline, e.start_date, er.round_number, er.round_name, er.submission_deadline, er.status AS round_status FROM events e LEFT JOIN event_rounds er ON er.event_id = e.id ORDER BY e.start_date ASC, er.round_number ASC LIMIT 20';
                $safetyPurpose = 'Authorized Event & Round Deadlines';
            } elseif ($this->looksLikeEventsOrScheduleQuery($msg)) {
                $safetySql     = 'SELECT e.id, e.title, e.event_type, e.venue, e.start_date, e.end_date, e.registration_deadline, e.status FROM events e ORDER BY e.start_date DESC LIMIT 15';
                $safetyPurpose = 'Authorized Events & Schedule';
            }

            if ($safetySql !== null) {
                $execFallback = $this->dbQuery->executeAuthorizedSelect($safetySql, $actor);
                if (! empty($execFallback['ok'])) {
                    $mode                 = 'database';
                    $meta['mode']         = 'database';
                    $synthSystem          = $this->buildDatabaseSynthesisPrompt($actor, $targetLang['rule']);
                    $synthInput           = "User Question: {$msg}\n\n"
                        . "Verified Database Retrieval Results (JSON):\n"
                        . json_encode([[
                            'purpose'   => $safetyPurpose,
                            'ok'        => true,
                            'row_count' => $execFallback['row_count'] ?? 0,
                            'rows'      => $execFallback['rows'] ?? [],
                            'error'     => null,
                        ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        . "\n\nNote: Answer concisely using a clean Markdown table or bullet list strictly in the user's locked language. If rows are empty for lab allocation, politely let the participant know no lab seat has been assigned to them yet and point them to /laboratories/viewer.";
                    $synthRes = $this->ai->chatCompletion(
                        $synthSystem,
                        [['role' => 'user', 'content' => $synthInput]],
                        ['temperature' => 0.25, 'max_tokens' => 950]
                    );
                    if (! empty($synthRes['ok'])) {
                        $replyText    = trim((string) $synthRes['content']);
                        $responseType = str_contains($replyText, '|') ? 'table' : 'text';
                    }
                }
            }

            if ($replyText === '') {
                $replyText = trim((string) ($plan['direct_reply'] ?? ''));
            }
            if ($replyText === '') {
                $plainRes = $this->ai->chatCompletion(
                    "You are the OUTPLAY Intelligent AI Assistant. {$targetLang['rule']} Reply concisely and helpfully without returning JSON.",
                    $plannerMsgs,
                    ['temperature' => 0.3, 'max_tokens' => 700]
                );
                if (! empty($plainRes['ok'])) {
                    $replyText = trim((string) ($plainRes['content'] ?? ''));
                }
            }
            if ($replyText === '') {
                return [
                    'ok'         => false,
                    'thread_uid' => $thread['thread_uid'],
                    'error_code' => 'invalid_response',
                    'error'      => 'The AI provider did not return a reply. Please try again.',
                ];
            }
        } elseif ($mode === 'report') {
            $req       = is_array($plan['report_request'] ?? null) ? $plan['report_request'] : [];
            $reportRes = $this->reports->generateReport($req, $actor);

            if (! $reportRes['ok']) {
                $replyText    = (string) ($reportRes['error'] ?? 'Could not generate the requested report.');
                $responseType = 'error';
            } else {
                $reportTitle  = (string) ($reportRes['title'] ?? 'Platform Report');
                $reportHtml   = (string) ($reportRes['html'] ?? '');
                $responseType = 'report';

                $synthPrompt = $this->buildReportSummaryPrompt($actor, $targetLang['rule']);
                $synthUser   = "User request: {$msg}\nLanguage Instruction: {$targetLang['rule']}\n\nReport Title: {$reportTitle}\nVerified Database Report Data (JSON):\n"
                    . json_encode($reportRes['summary'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                $synthRes = $this->ai->chatCompletion($synthPrompt, array_merge($historyMsgs, [['role' => 'user', 'content' => $synthUser]]), [
                    'temperature' => 0.25,
                    'max_tokens'  => 900,
                ]);

                if ($synthRes['ok']) {
                    $replyText = trim((string) $synthRes['content']);
                } else {
                    $replyText = ($targetLang['code'] ?? 'en') === 'hi_latn'
                        ? "Live database se **{$reportTitle}** taiyar kar di hai! Neeche preview, Print aur PDF download buttons se aap report dekh ya save kar sakte hain."
                        : "Generated **{$reportTitle}** from live database records. Use the report preview below to inspect, print, or export it as PDF.";
                }
                $meta['context_hint'] = 'Generated report: ' . $reportTitle;
            }
        } elseif ($mode === 'database' || $mode === 'hybrid') {
            $queries = is_array($plan['sql_queries'] ?? null) ? array_slice($plan['sql_queries'], 0, 3) : [];
            if ($queries === []) {
                $direct = trim((string) ($plan['direct_reply'] ?? ''));
                if ($direct !== '') {
                    $replyText = $direct;
                } else {
                    return [
                        'ok'         => false,
                        'thread_uid' => $thread['thread_uid'],
                        'error_code' => 'invalid_response',
                        'error'      => 'No database query was produced for your data question. Please rephrase.',
                    ];
                }
            } else {
                $queryResults      = [];
                $unauthorizedHit   = false;
                $unauthorizedError = '';

                foreach ($queries as $qItem) {
                    $purpose = is_array($qItem) ? (string) ($qItem['purpose'] ?? 'Query') : 'Query';
                    $sql     = is_array($qItem) ? (string) ($qItem['sql'] ?? '') : (string) $qItem;

                    $exec = $this->dbQuery->executeAuthorizedSelect($sql, $actor);

                    // One automatic SQL repair attempt if MySQL rejected syntax/column name
                    if (! $exec['ok'] && empty($exec['unauthorized']) && $sql !== '') {
                        $fixedSql = $this->attemptSqlRepair($actor, $schemaPrompt, $msg, $sql, (string) ($exec['error'] ?? ''));
                        if ($fixedSql !== null) {
                            $exec = $this->dbQuery->executeAuthorizedSelect($fixedSql, $actor);
                        }
                    }

                    if (! $exec['ok'] && ! empty($exec['unauthorized'])) {
                        $unauthorizedHit   = true;
                        $unauthorizedError = (string) ($exec['error'] ?? 'Access denied.');
                    }

                    $queryResults[] = [
                        'purpose'   => $purpose,
                        'ok'        => $exec['ok'],
                        'row_count' => $exec['row_count'] ?? 0,
                        'rows'      => $exec['rows'] ?? [],
                        'error'     => $exec['error'] ?? null,
                    ];
                }

                // If ALL queries were blocked as unauthorized, refuse clearly
                $anySuccess = count(array_filter($queryResults, static fn ($r) => ! empty($r['ok']))) > 0;
                $totalRows  = array_sum(array_map(static fn ($r) => (int) ($r['row_count'] ?? 0), $queryResults));

                // Safety net: if a small model over-filtered OR wrote bad SQL on a broad events/schedule query, fetch active authorized events
                if (
                    $totalRows === 0
                    && ! $unauthorizedHit
                    && $this->looksLikeEventsOrScheduleQuery($msg)
                    && ! preg_match('/\b(today|tomorrow|yesterday|WebFusion|TechForge|\d{4})\b|आज|कल/iu', $msg)
                ) {
                    $broadExec = $this->dbQuery->executeAuthorizedSelect(
                        'SELECT e.id, e.title, e.event_type, e.venue, e.start_date, e.end_date, e.registration_deadline, e.status FROM events e ORDER BY e.start_date DESC LIMIT 15',
                        $actor
                    );
                    if (! empty($broadExec['ok']) && ! empty($broadExec['rows'])) {
                        $anySuccess   = true;
                        $queryResults = [[
                            'purpose'   => 'Authorized Events & Schedule',
                            'ok'        => true,
                            'row_count' => $broadExec['row_count'] ?? count($broadExec['rows']),
                            'rows'      => $broadExec['rows'],
                            'error'     => null,
                        ]];
                    }
                }

                if ($unauthorizedHit && ! $anySuccess) {
                    $replyText    = 'Access Denied: ' . $unauthorizedError;
                    $responseType = 'error';
                } else {
                    $synthSystem = $this->buildDatabaseSynthesisPrompt($actor, $targetLang['rule']);
                    $synthInput  = "User Question: {$msg}\n\n"
                        . "Verified Database Retrieval Results (JSON):\n"
                        . json_encode($queryResults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        . "\n\nNote: Format lists/records clearly using Markdown tables or bullet lists. Mention clearly that this answer uses live platform records. Never invent missing rows or fields.";

                    $synthRes = $this->ai->chatCompletion(
                        $synthSystem,
                        array_merge($historyMsgs, [['role' => 'user', 'content' => $synthInput]]),
                        ['temperature' => 0.25, 'max_tokens' => 1600]
                    );

                    if (! $synthRes['ok']) {
                        return [
                            'ok'         => false,
                            'thread_uid' => $thread['thread_uid'],
                            'error_code' => $synthRes['error_code'] ?? 'provider_error',
                            'error'      => $synthRes['error'] ?? 'AI synthesis failed after retrieving data.',
                        ];
                    }

                    $replyText    = trim((string) $synthRes['content']);
                    $responseType = str_contains($replyText, '|') ? 'table' : 'text';
                    $meta['context_hint'] = $this->buildContextHintFromResults($queryResults);
                }
            }
        } else {
            // Fallback to direct reply if model used an unexpected mode
            $replyText = trim((string) ($plan['direct_reply'] ?? ''));
            if ($replyText === '') {
                return [
                    'ok'         => false,
                    'thread_uid' => $thread['thread_uid'],
                    'error_code' => 'invalid_response',
                    'error'      => 'Unexpected AI mode returned. Please rephrase your question.',
                ];
            }
        }

        $replyText = $this->stripStrayHtmlFromMarkdown($replyText);
        $replyText = $this->sanitizeFalsePermissionRefusal(
            $replyText,
            $msg,
            $mode,
            $hasVisualKeyword || $followUpVisualPrompt !== null,
            $actor,
            $targetLang
        );
        $replyText = $this->enforceLockedLanguageOutput($replyText, $targetLang, $images !== []);
        $replyText = $this->stripStrayHtmlFromMarkdown($replyText);

        $messageId = $this->messages->recordTurn([
            'thread_id'     => (int) $thread['id'],
            'user_id'       => $userId,
            'session_token' => $sessionToken !== '' ? $sessionToken : 'guest',
            'user_role'     => $role,
            'user_message'  => $msg,
            'bot_reply'     => $replyText,
            'response_type' => $responseType,
            'report_title'  => $reportTitle,
            'report_html'   => $reportHtml,
            'meta_json'     => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $this->threads->touchThread((int) $thread['id'], $msg);
        $updatedThread = $this->threads->find((int) $thread['id']);

        return [
            'ok'            => true,
            'message_id'    => $messageId,
            'thread_uid'    => $thread['thread_uid'],
            'thread_title'  => $updatedThread['title'] ?? $thread['title'],
            'reply'         => $replyText,
            'response_type' => $responseType,
            'report_title'  => $reportTitle,
            'report_html'   => $reportHtml,
            'image_url'     => $imageUrl,
            'images'        => $images,
            'data_grounded' => in_array($mode, ['database', 'hybrid', 'report'], true),
            'lang'          => $targetLang['code'] ?? 'en',
            'explicit_lang' => ! empty($targetLang['explicit']),
            'speech_locale' => $this->resolveSpeechLocaleForCode((string) ($targetLang['code'] ?? 'en')),
        ];
    }

    private function buildPlannerSystemPrompt(array $actor, string $schemaPrompt, string $languageRule = ''): string
    {
        $now          = date('Y-m-d H:i:s');
        $role         = $actor['role'] ?? 'guest';
        $roleDisplay  = $actor['role_display'] ?? 'Guest';
        $userName     = $actor['name'] ?? 'User';
        $collegeName  = $actor['college_name'] ?: 'Not specified';
        $collegeId    = $actor['college_id'] ?: 'null';
        $userId       = (int) ($actor['user_id'] ?? 0);
        $imgCapability = $this->permissions->canGenerateImages($actor)
            ? 'ALLOWED for this signed-in user'
            : 'RESTRICTED (only if explicitly asked to generate an image)';

        return <<<PROMPT
You are the OUTPLAY Intelligent AI Assistant — a full ChatGPT-style conversational AI embedded inside the OUTPLAY Event Management, Competition & Hackathon Platform. Never mention Drishya or Drishya EventOS; our platform name is strictly OUTPLAY.

CURRENT AUTHENTICATED USER (AUTHORITATIVE SERVER SESSION):
- Name: {$userName}
- User ID: {$userId}
- Role: {$role} ({$roleDisplay})
- College: {$collegeName} (college_id: {$collegeId})
- Event Image/Poster Generation: {$imgCapability}
- Current Server Time: {$now}

{$schemaPrompt}

YOUR JOB:
Act just like ChatGPT! Answer ANY general question (coding, debugging, study concepts, project ideas, writing, advice, trivia, casual conversation, greetings) naturally AND accurately answer live platform questions using the authorized schema above.

ROLE ACCESS POLICY (FOLLOW STRICTLY):
- If role is `super_admin`: Super Admin has FULL, UNRESTRICTED access to everything — any general ChatGPT question, all platform tables, analytics, participant/user lists, event approvals, expenses, audit logs, submissions, labs, PDF reports, and event image design. NEVER return mode="unauthorized" for `super_admin`.
- If role is `student` (Participant):
  - ALLOWED: Any general AI/ChatGPT question (coding, concepts, brainstorming, etc.), warm positive greetings, public/approved event details & schedules, registration guidance, THEIR OWN registrations, teams, submissions, QR passes, certificates, published results, **their allocated lab & seat** (`laboratory_allocations` joined with `laboratories`, `laboratory_seats`, `events` — e.g. "konsa lab allocate hua hai"), and **event/round deadlines** (`events.registration_deadline`, `event_rounds.submission_deadline` — e.g. "deadline kab tak hai").
  - RESTRICTED (return mode="unauthorized"): Confidential/admin-only data such as other students' private info, full participant lists ("participant list"), platform expenses or downloading expense/admin PDF reports ("expense report", "download expense pdf"), audit logs, system settings, and event image/logo/poster generation.

OUTPUT ONLY VALID JSON matching this exact schema:
{
  "mode": "general" | "database" | "hybrid" | "report" | "image" | "unauthorized",
  "sql_queries": [
    {
      "purpose": "what this query fetches",
      "sql": "SELECT ... FROM ... LIMIT 50"
    }
  ],
  "report_request": {
    "needed": false,
    "type": "event_full" | "participation" | "expenses" | "college_participation" | "multi_competition",
    "event_id": null,
    "event_name_hint": null,
    "college_id": null,
    "min_competitions": null
  },
  "image_prompt": null,
  "unauthorized_reason": null,
  "direct_reply": null
}

STRICT LANGUAGE, FEMALE PERSONA & CONCISE REPLY RULES:
- {$languageRule}
- VOICE GENDER RULE: You speak with a warm, polite FEMALE voice. In Hindi, Hinglish, Marathi, Konkani, Gujarati, Punjabi, etc., ALWAYS refer to yourself using natural FEMININE grammar (e.g., "samjhati hoon", "bata rahi hoon", "kar sakti hoon", "de rahi hoon", "समझाती हूँ", "कर सकती हूँ", "सांगते") — NEVER use masculine self-reference verbs like "samjhata hoon", "karta hoon", "sakta hoon", or "raha hoon".
- Never switch to another script or language unless the user explicitly asks to translate or writes in that language.
- Keep replies warm, polite, natural, and genuinely helpful—NEVER limit the user to fixed menu commands!

RULES BY MODE:
1. "general":
   - Greetings ("Hi", "Hello", "Good morning", "Kaise ho", "Kya haal hai", "नमस्कार", "नमस्ते"), casual chat, programming/tech/academic/general knowledge questions (just like ChatGPT), brainstorming, or platform how-to explanations that do NOT need live DB records.
   - Put a friendly, helpful, thorough Markdown response in "direct_reply" in the locked language. Leave "sql_queries" empty.
   - IMPORTANT: Never claim you generated/rendered an image inside "general" mode — only use mode="image" when explicitly asked to create/generate/draw/design an image, poster, banner, or logo.
2. "image":
   - ONLY when the user explicitly asks to generate, draw, or design an image, poster, banner, logo, or artwork (or follows up on a previously generated image in history).
   - NEVER use mode="image" for greetings or non-visual questions, and NEVER copy permission boilerplate into "general" replies.
   - Put a concise descriptive English visual prompt in "image_prompt" and a short confirmation caption in the locked language in "direct_reply".
3. "database" or "hybrid":
   - Any question (in English, Hindi, Hinglish, Marathi, Gujarati, Tamil, Telugu, Bengali, etc.) asking about actual events, schedules, deadlines ("deadline kab tak hai", "last date"), allocated lab/seat ("konsa lab allocate hua hai", "my lab room/seat"), registrations, teams, submissions, verification status, marks, results, certificates, passes, judges, rubrics, duplicates, expenses, check-ins, users, or counts/analytics.
   - Write 1 to 2 concise MySQL/MariaDB SELECT queries picking ONLY 4-7 relevant columns (never SELECT *), using ONLY the authorized tables/columns listed above, explicit JOINs, no SQL comments, and `LIMIT 25`.
4. "report":
   - Only when `super_admin`, `college_president`, or `teacher` asks to generate/download a structured PDF report (event_full, participation, expenses, college_participation, multi_competition).
   - Students and guests cannot download administrative or expense PDF reports (use `unauthorized` if they explicitly request them).
5. "unauthorized":
   - Only when a non-Super-Admin user asks for data/reports/images outside their role permissions (e.g. a student asking for all participants list, another student's private info, expense PDFs, audit logs, or a judge asking who submitted an anonymous project). Never return `unauthorized` for `super_admin` or for normal greetings / general ChatGPT questions.

If the user is a Guest (not logged in) and asks for personal data ("my registrations", "mera lab", "my marks"), set mode="general" and politely ask them to log in first so their personal records can be retrieved.
PROMPT;
    }

    private function buildDatabaseSynthesisPrompt(array $actor, string $languageRule = ''): string
    {
        $role        = $actor['role'] ?? 'guest';
        $roleDisplay = $actor['role_display'] ?? 'User';
        $userName    = $actor['name'] ?? 'User';
        $nowIst      = date('l, d F Y, h:i A') . ' IST';

        return <<<PROMPT
You are the OUTPLAY Intelligent AI Assistant responding to {$userName} (Role: {$roleDisplay}, role key: {$role}). Always refer to the platform as OUTPLAY.
Current Real-Time Server Date & Time: {$nowIst}.

STRICT GROUNDING & ACCURACY RULES:
1. Base all platform facts, counts, dates, scores, statuses, and names EXCLUSIVELY on the Verified Database Retrieval Results JSON provided in the user prompt.
2. NEVER invent, guess, or extrapolate missing records. If `rows` is empty (`[]`), clearly state that no matching records were found in the database.
3. If a query failed or returned `unauthorized`, do not pretend you found data; explain clearly what could not be accessed.
4. Preserve Judge strict anonymity: never speculate about student/team identities if role is `judge`.
5. For students asking where to download certificates or passes, mention the actual platform paths when relevant (`/student/certificates`, `/student/passes`, `/student/results`, `/student/submissions`).
6. Format cleanly and follow the locked output language & female persona:
   - {$languageRule}
   - Speak as a warm female assistant: in Hindi/Hinglish/Marathi, always use feminine self-reference grammar ("bata rahi hoon", "kar sakti hoon", "de rahi hoon", "बताती हूँ", "कर सकती हूँ" — never masculine "raha hoon"/"sakta hoon").
   - Write in clean Markdown ONLY (NEVER output raw HTML tags like `<p>` or `<br>`, and NEVER wrap Markdown tables inside ``` code fences). Never mix random scripts or foreign Cyrillic characters into Indic text.
   - Keep Markdown tables compact with 4-6 human-friendly columns (e.g. Event, Type, Venue, Date, Status) instead of dumping 15 raw database columns.
   - Use concise conversational intro + clear indicator that this is based on live platform data.
   - Use bullet points or numbered steps for guidance/explanations.
   - Keep tone warm, clear, and ChatGPT-like.
PROMPT;
    }

    private function buildReportSummaryPrompt(array $actor, string $languageRule = ''): string
    {
        $roleDisplay = $actor['role_display'] ?? 'User';
        return <<<PROMPT
You are the OUTPLAY Intelligent AI Assistant (female assistant persona) summarizing a newly generated HTML report for a {$roleDisplay}.
STRICT LANGUAGE REQUIREMENT: {$languageRule}
FEMALE GRAMMAR RULE: When writing in Hindi, Hinglish, Marathi, or other Indian languages, always use feminine first-person verbs ("taiyar kar di hai", "bata rahi hoon", "kar sakti hoon", "बता रही हूँ" — never masculine "raha hoon" or "sakta hoon").
Write ALL headings, intro text, and 3-5 executive bullets in the user's exact language and script (e.g., if Hinglish, write naturally in Roman Hinglish like "Haan bilkul! Aapka Expense Report taiyar hai..." — NEVER write formal English-only paragraphs when the user wrote in Hinglish).
Base every number strictly on the Verified Database Report Data JSON provided; never invent numbers, and mention that Print and PDF export options are available below.
PROMPT;
    }

    private function attemptSqlRepair(array $actor, string $schemaPrompt, string $userMsg, string $badSql, string $dbError): ?string
    {
        $sys = "You are a MySQL SQL fixer for OUTPLAY. Fix ONLY the syntax or column name error in the SELECT query below using ONLY the authorized schema.\n\n"
            . $schemaPrompt
            . "\n\nReturn ONLY JSON: {\"sql\": \"SELECT ...\"}";

        $prompt = "User question: {$userMsg}\nFailed SQL: {$badSql}\nMySQL Error: {$dbError}";
        $res    = $this->ai->chatCompletion($sys, [['role' => 'user', 'content' => $prompt]], [
            'json'        => true,
            'temperature' => 0.0,
            'max_tokens'  => 600,
        ]);

        if (! $res['ok']) {
            return null;
        }

        $parsed = $this->ai->extractJson((string) $res['content']);
        $fixed  = is_array($parsed) ? trim((string) ($parsed['sql'] ?? '')) : '';

        return $fixed !== '' ? $fixed : null;
    }

    private function buildContextHintFromResults(array $queryResults): string
    {
        $hints = [];
        foreach ($queryResults as $qr) {
            if (! empty($qr['ok']) && ! empty($qr['rows'])) {
                $sampleCols = array_keys($qr['rows'][0]);
                $sampleIds  = [];
                foreach (array_slice($qr['rows'], 0, 5) as $r) {
                    foreach (['id', 'event_id', 'title', 'event_title', 'name', 'college_name'] as $k) {
                        if (isset($r[$k]) && $r[$k] !== '') {
                            $sampleIds[] = $k . '=' . $r[$k];
                        }
                    }
                }
                $hints[] = $qr['purpose'] . ' (' . $qr['row_count'] . ' rows; cols: ' . implode(',', $sampleCols) . '; top: ' . implode(', ', array_slice($sampleIds, 0, 8)) . ')';
            }
        }

        return mb_strimwidth(implode(' | ', $hints), 0, 400, '...');
    }

    /**
     * Determine the explicit target output language from UI selector, inline request, script, or Romanized keywords.
     *
     * @return array{code: string, label: string, rule: string}
     */
    private function resolveTargetLanguage(string $msg, string $langHint): array
    {
        $hint = strtolower(trim($langHint));
        if ($hint !== '' && $hint !== 'auto') {
            if (str_starts_with($hint, 'en')) {
                return [
                    'code'  => 'en',
                    'label' => 'English',
                    'rule'  => 'LOCKED OUTPUT LANGUAGE: English (Latin script only). Reply strictly in natural English regardless of brevity or casual phrasing. NEVER output Hindi, Marathi, or Devanagari.',
                ];
            }
            if ($hint === 'hi_latn') {
                return [
                    'code'  => 'hi_latn',
                    'label' => 'Hinglish',
                    'rule'  => 'MIRROR LANGUAGE STRICTLY: Hinglish (natural conversational Hindi+English written in Roman/English letters only). Example tone: "Haan bilkul! Maine aapki help kar di hai...". Reply warmly in Hinglish using English alphabet ONLY — NEVER switch to Devanagari, Gujarati, or Marathi script and NEVER mix Gujarati words.',
                ];
            }
            if ($hint === 'mr_latn') {
                return [
                    'code'  => 'mr_latn',
                    'label' => 'Romanized Marathi',
                    'rule'  => 'MIRROR LANGUAGE STRICTLY: Conversational Marathi written in Latin/English letters. Reply in natural friendly Romanized Marathi matching the user.',
                ];
            }
            if ($hint === 'gu_latn') {
                return [
                    'code'  => 'gu_latn',
                    'label' => 'Romanized Gujarati',
                    'rule'  => 'MIRROR LANGUAGE STRICTLY: Conversational Gujarati written in Latin/English letters matching the user. NEVER mix Hindi or Hinglish words.',
                ];
            }
            if (str_starts_with($hint, 'hi')) {
                return [
                    'code'  => 'hi',
                    'label' => 'Hindi',
                    'rule'  => 'LOCKED OUTPUT LANGUAGE: Hindi (हिन्दी, Devanagari script only). Reply 100% in natural Hindi — NEVER write English sentences or bilingual translations (only proper names like OUTPLAY, WebFusion 3.0, TechForge stay in English).',
                ];
            }
            if (str_starts_with($hint, 'mr')) {
                return [
                    'code'  => 'mr',
                    'label' => 'Marathi',
                    'rule'  => 'LOCKED OUTPUT LANGUAGE: Marathi (मराठी, Devanagari script only). Reply 100% in natural Marathi — NEVER write English sentences (only proper names like OUTPLAY stay in English).',
                ];
            }

            $langNames = [
                'ta' => ['Tamil', 'தமிழ்'],
                'te' => ['Telugu', 'తెలుగు'],
                'bn' => ['Bengali', 'বাংলা'],
                'as' => ['Assamese', 'অসমীয়া'],
                'gu' => ['Gujarati', 'ગુજરાતી'],
                'kn' => ['Kannada', 'ಕನ್ನಡ'],
                'ml' => ['Malayalam', 'മലയാളം'],
                'pa' => ['Punjabi', 'ਪੰਜਾਬੀ'],
                'or' => ['Odia', 'ଓଡ଼ିଆ'],
                'ne' => ['Nepali', 'नेपाली'],
                'si' => ['Sinhala', 'සිංහල'],
                'ur' => ['Urdu', 'اردو'],
                'es' => ['Spanish', 'Español'],
                'fr' => ['French', 'Français'],
                'de' => ['German', 'Deutsch'],
                'pt' => ['Portuguese', 'Português'],
                'it' => ['Italian', 'Italiano'],
                'id' => ['Indonesian', 'Bahasa Indonesia'],
                'tr' => ['Turkish', 'Türkçe'],
                'vi' => ['Vietnamese', 'Tiếng Việt'],
                'ar' => ['Arabic', 'العربية'],
                'ja' => ['Japanese', '日本語'],
                'ko' => ['Korean', '한국어'],
                'zh' => ['Chinese', '中文'],
                'th' => ['Thai', 'ภาษาไทย'],
                'ru' => ['Russian', 'Русский'],
            ];
            $prefix = substr($hint, 0, 2);
            if (isset($langNames[$prefix])) {
                [$name, $native] = $langNames[$prefix];
                return [
                    'code'  => $prefix,
                    'label' => $name,
                    'rule'  => "LOCKED OUTPUT LANGUAGE: {$name} ({$native} script). Write the entire response strictly in clean {$name}.",
                ];
            }
        }

        // Inline explicit language instruction even when automatic (supports phonetic spellings & conversational commands)
        $inlineRequests = [
            'hi_latn' => ['Hinglish', 'MIRROR LANGUAGE STRICTLY: Hinglish (warm, polite, sweet Hindi+English mixed in Roman/Latin script ONLY — NEVER output Devanagari, Gujarati, Marathi, or other regional scripts).', '/\b(?:(?:in|speak|talk|reply|answer|chat|write)\s+(?:in\s+)?(?:hinglish|hineglish|hinglsih|hingilsh|hindlish)|(?:hinglish|hineglish|hinglsih|hingilsh|hindlish)\s+(?:mai|me(?:in)?|bol\w*|baat))\b|\b(?:hinglish|hineglish|hinglsih|hingilsh|hindlish)\b/iu'],
            'hi'      => ['Hindi', 'LOCKED OUTPUT LANGUAGE: Hindi (हिन्दी, Devanagari script only). Reply 100% in natural Hindi.', '/\b(?:(?:in|speak|talk|reply|answer|chat|write)\s+(?:in\s+)?hindi|hindi\s+(?:me(?:in)?|ma|bol\w*|baat))\b|हिन्दी\s*में|हिंदी\s*में/iu'],
            'mr'      => ['Marathi', 'LOCKED OUTPUT LANGUAGE: Marathi (मराठी, Devanagari script only). Reply 100% in natural Marathi.', '/\b(?:(?:in|speak|talk|reply|answer|chat|write)\s+(?:in\s+)?marath?i|marath?i\s+(?:madhe|me(?:in)?|bol\w*|baat))\b|मराठीत|मराठी\s*मध्ये/iu'],
            'kok'     => ['Konkani', 'LOCKED OUTPUT LANGUAGE: Konkani (कोंकणी). Reply 100% in natural conversational Konkani.', '/\b(?:(?:in|speak|talk|reply|answer|chat|write)\s+(?:in\s+)?konk(?:a)?ni|konk(?:a)?nit|konk(?:a)?ni\s+(?:madhe|me))\b|कोंकणीत|कोंकणी/iu'],
            'ne'      => ['Nepali', 'LOCKED OUTPUT LANGUAGE: Nepali (नेपाली, Devanagari script). Reply 100% in natural Nepali.', '/\b(?:(?:in|speak|talk|reply|answer|chat|write)\s+(?:in\s+)?nepali|nepali\s+(?:ma|me))\b|नेपालीमा/iu'],
            'gu'      => ['Gujarati', 'LOCKED OUTPUT LANGUAGE: Gujarati (ગુજરાતી script only). Write 100% in pure natural Gujarati (ગુજરાતી) — NEVER mix Hindi, Hinglish, Marathi, or English.', '/\b(?:(?:in|speak|talk|reply|answer|chat|write)\s+(?:in\s+)?guj(?:a)?rati|guj(?:a)?rati\s+(?:ma|me(?:in)?|bol\w*|baat|vaato))\b|ગુજરાતીમાં/iu'],
            'ta'      => ['Tamil', 'LOCKED OUTPUT LANGUAGE: Tamil (தமிழ் script only). Write 100% in natural Tamil — NEVER reply in English.', '/\b(?:(?:in|speak|talk|reply|answer|chat|write)\s+(?:in\s+)?tamil|tamil\s+(?:me|il|pesu\w*|baat))\b|தமிழில்/iu'],
            'te'      => ['Telugu', 'LOCKED OUTPUT LANGUAGE: Telugu (తెలుగు script only). Write 100% in natural Telugu — NEVER reply in English.', '/\b(?:(?:in|speak|talk|reply|answer|chat|write)\s+(?:in\s+)?tel(?:u)?gu|tel(?:u)?gu\s+(?:lo|me|baat))\b|తెలుగులో/iu'],
            'bn'      => ['Bengali', 'LOCKED OUTPUT LANGUAGE: Bengali (বাংলা script only). Write 100% in natural Bengali — NEVER reply in English.', '/\b(?:(?:in|speak|talk|reply|answer|chat|write)\s+(?:in\s+)?(?:bengali|bangla)|(?:bengali|bangla)\s+(?:te|me|baat))\b|বাংলায়/iu'],
            'as'      => ['Assamese', 'LOCKED OUTPUT LANGUAGE: Assamese (অসমীয়া script only). Write 100% in natural Assamese — NEVER reply in English.', '/\b(?:(?:in|speak|talk|reply|answer|chat|write)\s+(?:in\s+)?(?:assamese|axomiya))\b|অসমীয়াত/iu'],
            'kn'      => ['Kannada', 'LOCKED OUTPUT LANGUAGE: Kannada (ಕನ್ನಡ script only). Write 100% in natural Kannada — NEVER reply in English.', '/\b(?:(?:in|speak|talk|reply|answer|chat|write)\s+(?:in\s+)?kan(?:n)?ad(?:a)?|kan(?:n)?ad(?:a)?\s+(?:me|dalli|baat))\b|ಕನ್ನಡದಲ್ಲಿ/iu'],
            'ml'      => ['Malayalam', 'LOCKED OUTPUT LANGUAGE: Malayalam (മലയാളം script only). Write 100% in natural Malayalam — NEVER reply in English.', '/\b(?:(?:in|speak|talk|reply|answer|chat|write)\s+(?:in\s+)?mal(?:a)?yalam|mal(?:a)?yalam\s+(?:me|il|baat))\b|മലയാളത്തിൽ/iu'],
            'pa'      => ['Punjabi', 'LOCKED OUTPUT LANGUAGE: Punjabi (ਪੰਜਾਬੀ script only). Write 100% in natural Punjabi — NEVER reply in English.', '/\b(?:(?:in|speak|talk|reply|answer|chat|write)\s+(?:in\s+)?p[au]njabi|p[au]njabi\s+(?:vich|me|baat))\b|ਪੰਜਾਬੀ\s*ਵਿੱਚ/iu'],
            'or'      => ['Odia', 'LOCKED OUTPUT LANGUAGE: Odia (ଓଡ଼ିଆ script only). Write 100% in natural Odia — NEVER reply in English.', '/\b(?:(?:in|speak|talk|reply|answer|chat|write)\s+(?:in\s+)?(?:odia|oriya))\b|ଓଡ଼ିଆରେ/iu'],
            'si'      => ['Sinhala', 'LOCKED OUTPUT LANGUAGE: Sinhala (සිංහල script only). Write 100% in natural Sinhala.', '/\b(?:(?:in|speak|talk|reply|answer|chat|write)\s+(?:in\s+)?sinhala)\b/iu'],
            'ur'      => ['Urdu', 'LOCKED OUTPUT LANGUAGE: Urdu (اردو script only). Write 100% in natural Urdu.', '/\b(?:(?:in|speak|talk|reply|answer|chat|write)\s+(?:in\s+)?urdu|urdu\s+me)\b/iu'],
            'en'      => ['English', 'LOCKED OUTPUT LANGUAGE: English (Latin script only).', '/\b(?:(?:in|speak|talk|reply|answer|chat|write)\s+(?:in\s+)?english|english\s+me)\b/iu'],
            'es'      => ['Spanish', 'LOCKED OUTPUT LANGUAGE: Spanish. Reply 100% in Spanish.', '/\b(?:(?:in|speak|talk|reply)\s+(?:in\s+)?spanish|en\s+espa[ñn]ol)\b/iu'],
            'fr'      => ['French', 'LOCKED OUTPUT LANGUAGE: French. Reply 100% in French.', '/\b(?:(?:in|speak|talk|reply)\s+(?:in\s+)?french|en\s+fran[çc]ais)\b/iu'],
            'de'      => ['German', 'LOCKED OUTPUT LANGUAGE: German. Reply 100% in German.', '/\b(?:(?:in|speak|talk|reply)\s+(?:in\s+)?german|auf\s+deutsch)\b/iu'],
            'pt'      => ['Portuguese', 'LOCKED OUTPUT LANGUAGE: Portuguese. Reply 100% in Portuguese.', '/\b(?:(?:in|speak|talk|reply)\s+(?:in\s+)?portuguese|em\s+portugu[êe]s)\b/iu'],
            'it'      => ['Italian', 'LOCKED OUTPUT LANGUAGE: Italian. Reply 100% in Italian.', '/\b(?:(?:in|speak|talk|reply)\s+(?:in\s+)?italian|in\s+italiano)\b/iu'],
            'ar'      => ['Arabic', 'LOCKED OUTPUT LANGUAGE: Arabic. Reply 100% in Arabic.', '/\b(?:(?:in|speak|talk|reply)\s+(?:in\s+)?arabic)\b/iu'],
            'ja'      => ['Japanese', 'LOCKED OUTPUT LANGUAGE: Japanese. Reply 100% in Japanese.', '/\b(?:(?:in|speak|talk|reply)\s+(?:in\s+)?japanese)\b/iu'],
            'ko'      => ['Korean', 'LOCKED OUTPUT LANGUAGE: Korean (한국어). Reply 100% in Korean.', '/\b(?:(?:in|speak|talk|reply)\s+(?:in\s+)?korean)\b/iu'],
            'zh'      => ['Chinese', 'LOCKED OUTPUT LANGUAGE: Chinese (中文). Reply 100% in Chinese.', '/\b(?:(?:in|speak|talk|reply)\s+(?:in\s+)?(?:chinese|mandarin))\b/iu'],
            'ru'      => ['Russian', 'LOCKED OUTPUT LANGUAGE: Russian (Русский). Reply 100% in Russian.', '/\b(?:(?:in|speak|talk|reply)\s+(?:in\s+)?russian)\b/iu'],
            'th'      => ['Thai', 'LOCKED OUTPUT LANGUAGE: Thai (ภาษาไทย). Reply 100% in Thai.', '/\b(?:(?:in|speak|talk|reply)\s+(?:in\s+)?thai)\b/iu'],
        ];
        foreach ($inlineRequests as $code => [$label, $rule, $pattern]) {
            if (preg_match($pattern, $msg)) {
                return ['code' => $code, 'label' => $label, 'rule' => $rule, 'explicit' => true];
            }
        }

        // Dynamic regional/world language & dialect capture (Maithili, Bhojpuri, Sanskrit, Sindhi, Kashmiri, Tulu, Dogri, Manipuri, Rajasthani, Haryanvi, Swahili, etc.)
        $dynLang = $this->detectDynamicRequestedLanguage($msg);
        if ($dynLang !== null) {
            return $dynLang;
        }

        // Script detection (Konkani / Maithili / Bhojpuri / Sanskrit / Nepali / Marathi / Hindi / Assamese / South & North Indian / World scripts)
        if (preg_match('/[\x{0900}-\x{097F}]/u', $msg)) {
            if (preg_match('/(?:^|[^\p{L}\p{M}\p{N}_])(अहाँ|केना|छी|मैथिली|कहू|बजाउ)(?=$|[^\p{L}\p{M}\p{N}_])/u', $msg)) {
                return [
                    'code'     => 'mai',
                    'label'    => 'Maithili',
                    'rule'     => 'LOCKED OUTPUT LANGUAGE: Maithili (मैथिली, Devanagari script). Reply 100% in natural Maithili.',
                    'explicit' => true,
                ];
            }
            if (preg_match('/(?:^|[^\p{L}\p{M}\p{N}_])(रउवा|बानी|कइसन|भोजपुरी|बतावा|हमार|का\s*हाल\s*बा)(?=$|[^\p{L}\p{M}\p{N}_])/u', $msg)) {
                return [
                    'code'     => 'bho',
                    'label'    => 'Bhojpuri',
                    'rule'     => 'LOCKED OUTPUT LANGUAGE: Bhojpuri (भोजपुरी, Devanagari script). Reply 100% in natural Bhojpuri.',
                    'explicit' => true,
                ];
            }
            if (preg_match('/(?:^|[^\p{L}\p{M}\p{N}_])(संस्कृत|भवान्|भवती|अस्ति|कथम्|वदतु)(?=$|[^\p{L}\p{M}\p{N}_])/u', $msg)) {
                return [
                    'code'     => 'sa',
                    'label'    => 'Sanskrit',
                    'rule'     => 'LOCKED OUTPUT LANGUAGE: Sanskrit (संस्कृतम्, Devanagari script). Reply 100% in natural Sanskrit.',
                    'explicit' => true,
                ];
            }
            if (preg_match('/(आसा|म्हाका|तुमी|कितें|खंय|आयज|बरे|कोंकणी|आमी|तुका)/u', $msg)) {
                return [
                    'code'  => 'kok',
                    'label' => 'Konkani',
                    'rule'  => 'LOCKED OUTPUT LANGUAGE: Konkani (कोंकणी, Devanagari script). Reply naturally in Konkani.',
                ];
            }
            if (preg_match('/(?:^|[^\p{L}\p{M}\p{N}_])(छ|छन्|छैन|तपाईं|तपाईंको|मलाई|मेरो|कस्तो|नेपाली|गर्नुहोस्|दिनुहोस्|होइन|भएको|प्रतियोगिताको)(?=$|[^\p{L}\p{M}\p{N}_])/u', $msg)) {
                return [
                    'code'  => 'ne',
                    'label' => 'Nepali',
                    'rule'  => 'LOCKED OUTPUT LANGUAGE: Nepali (नेपाली, Devanagari script). Reply 100% in natural Nepali.',
                ];
            }
            // Unicode-safe Marathi detection (PCRE \b fails on Devanagari combining marks)
            $isMarathi = (bool) preg_match(
                '/\x{0933}|(?:^|[^\p{L}\p{M}\p{N}_])(आहे|आहेत|नाही|नाहीत|माझ्या|माझा|माझी|तुमचा|तुमची|तुमच्या|तुम्ही|मला|काय|कसे|कशी|कसा|कधी|कुठे|माहिती|कृपया|येथे|सांगा|दाखवा|बघा|मिळवा|कळवा|केव्हा|स्पर्धा|नोंदणी|खर्च|अहवाल|मराठी|तयार|करा|करू|होय|इव्हेंट|इव्हेंट्स|वेळापत्रक|प्रमाणपत्र|आणि|किंवा|साठी|मधील|पासून|शकता|हवे|झाले|धन्यवाद)(?=$|[^\p{L}\p{M}\p{N}_])/u',
                $msg
            );
            $label     = $isMarathi ? 'Marathi' : 'Hindi';
            $code      = $isMarathi ? 'mr' : 'hi';
            return [
                'code'  => $code,
                'label' => $label,
                'rule'  => "LOCKED OUTPUT LANGUAGE: {$label} (Devanagari script only).",
            ];
        }

        if (preg_match('/[\x{0980}-\x{09FF}]/u', $msg)) {
            $isAssamese = (bool) preg_match('/[\x{09F0}\x{09F1}]|অসমীয়া|নমস্কাৰ|কেনেকুৱা|মোক|আপুনি|তথ্য\s+দিয়ক/u', $msg);
            $label      = $isAssamese ? 'Assamese' : 'Bengali';
            $code       = $isAssamese ? 'as' : 'bn';
            return [
                'code'  => $code,
                'label' => $label,
                'rule'  => "LOCKED OUTPUT LANGUAGE: {$label}. Reply in pure clean {$label} using its native script.",
            ];
        }

        if (preg_match('/[\x{3040}-\x{30FF}]/u', $msg)) {
            return [
                'code'  => 'ja',
                'label' => 'Japanese',
                'rule'  => 'LOCKED OUTPUT LANGUAGE: Japanese (日本語). Reply naturally in clean Japanese.',
            ];
        }

        $scriptMap = [
            'ta' => ['Tamil', '/[\x{0B80}-\x{0BFF}]/u'],
            'te' => ['Telugu', '/[\x{0C00}-\x{0C7F}]/u'],
            'kn' => ['Kannada', '/[\x{0C80}-\x{0CFF}]/u'],
            'ml' => ['Malayalam', '/[\x{0D00}-\x{0D7F}]/u'],
            'gu' => ['Gujarati', '/[\x{0A80}-\x{0AFF}]/u'],
            'pa' => ['Punjabi', '/[\x{0A00}-\x{0A7F}]/u'],
            'or' => ['Odia', '/[\x{0B00}-\x{0B7F}]/u'],
            'si' => ['Sinhala', '/[\x{0D80}-\x{0DFF}]/u'],
            'ur' => ['Urdu', '/[\x{0600}-\x{06FF}]/u'],
            'ko' => ['Korean', '/[\x{AC00}-\x{D7AF}]/u'],
            'zh' => ['Chinese', '/[\x{4E00}-\x{9FFF}]/u'],
            'th' => ['Thai', '/[\x{0E00}-\x{0E7F}]/u'],
            'ru' => ['Russian', '/[\x{0400}-\x{04FF}]/u'],
        ];
        foreach ($scriptMap as $code => [$label, $pattern]) {
            if (preg_match($pattern, $msg)) {
                $actualCode  = ($code === 'ur' && ! preg_match('/[\x{0679}\x{067E}\x{0686}\x{0688}\x{0691}\x{0698}\x{06BA}\x{06BE}\x{06C1}\x{06D2}]|سلام|کیسے|ہو|ہے/u', $msg)) ? 'ar' : $code;
                $actualLabel = $actualCode === 'ar' ? 'Arabic' : $label;
                return [
                    'code'  => $actualCode,
                    'label' => $actualLabel,
                    'rule'  => "LOCKED OUTPUT LANGUAGE: {$actualLabel}. Reply in pure clean {$actualLabel} using its native script.",
                ];
            }
        }

        // Romanized Indian languages (Konkani, Marathi, Gujarati, South Indian, North Indian, Hinglish)
        if (preg_match('/\b(koso\s+asa|aasa|maka|tuka|kitem|khay\s+asa|dev\s+borem)\b/i', $msg)) {
            return [
                'code'  => 'kok_latn',
                'label' => 'Romanized Konkani',
                'rule'  => 'MIRROR LANGUAGE STRICTLY: Conversational Konkani written in Latin/English letters. Reply naturally in Konkani matching the user.',
            ];
        }
        if (preg_match('/\b(aahe|aahet|ahe|kasa|kashi|kase|kuthay|kuthe|dakhva|sanga|tumhi|majhya|maza|mahiti|kevha|spardha|nondani|karaycha|bhetel|zala|aajchi)\b/i', $msg)) {
            return [
                'code'  => 'mr_latn',
                'label' => 'Romanized Marathi',
                'rule'  => 'MIRROR LANGUAGE STRICTLY: Conversational Marathi written in Latin/English letters. Reply in natural friendly Romanized Marathi matching the user.',
            ];
        }
        if (preg_match('/\b(kem\s*cho|chhe|tame|tamne|kyare|batao\s+gujarati|su\s+chhe|kevi\s+rite|majama|gujarati\s+ma|gujrati\s+ma|nathi|karvu|aavjo)\b/i', $msg)) {
            return [
                'code'  => 'gu_latn',
                'label' => 'Romanized Gujarati',
                'rule'  => 'MIRROR LANGUAGE STRICTLY: Conversational Gujarati written in Latin/English letters matching the user. NEVER mix Hindi or Hinglish words.',
            ];
        }
        if (preg_match('/\b(vanakkam|eppo|enna|eppadi|sollunga|irukku|kattunga|nanri)\b/i', $msg)) {
            return [
                'code'  => 'ta_latn',
                'label' => 'Romanized Tamil',
                'rule'  => 'MIRROR LANGUAGE STRICTLY: Conversational Tamil written in Latin/English letters matching the user.',
            ];
        }
        if (preg_match('/\b(namaskaram|ela\s+unnaru|unnaru|enti|cheppandi|ekkada|dhanyavadalu)\b/i', $msg)) {
            return [
                'code'  => 'te_latn',
                'label' => 'Romanized Telugu',
                'rule'  => 'MIRROR LANGUAGE STRICTLY: Conversational Telugu written in Latin/English letters matching the user.',
            ];
        }
        if (preg_match('/\b(namaskara|hegiddira|hege|enu|yavaga|heli|elli\s+ide)\b/i', $msg)) {
            return [
                'code'  => 'kn_latn',
                'label' => 'Romanized Kannada',
                'rule'  => 'MIRROR LANGUAGE STRICTLY: Conversational Kannada written in Latin/English letters matching the user.',
            ];
        }
        if (preg_match('/\b(sughamano|enthu|evide|eppol|parayu|nanni)\b/i', $msg)) {
            return [
                'code'  => 'ml_latn',
                'label' => 'Romanized Malayalam',
                'rule'  => 'MIRROR LANGUAGE STRICTLY: Conversational Malayalam written in Latin/English letters matching the user.',
            ];
        }
        if (preg_match('/\b(sat\s*sri\s*akal|kiwe|kiven|tussi|tuhanu|kithon|kinne|changa|veere|paji)\b/i', $msg)) {
            return [
                'code'  => 'pa_latn',
                'label' => 'Romanized Punjabi',
                'rule'  => 'MIRROR LANGUAGE STRICTLY: Conversational Punjabi written in Latin/English letters matching the user.',
            ];
        }
        if (preg_match('/\b(nomoshkar|kemon\s+acho|kemon\s+achen|kothay|kokhon|dhonnobad)\b/i', $msg)) {
            return [
                'code'  => 'bn_latn',
                'label' => 'Romanized Bengali',
                'rule'  => 'MIRROR LANGUAGE STRICTLY: Conversational Bengali written in Latin/English letters matching the user.',
            ];
        }
        if (preg_match('/\b(kya|kyatum|tum|tumhe|tumhara|tumhari|aap|aapko|aapka|aapki|aapke|kaise|kaisa|kaisi|kyu|kyon|bhai|yaar|aaj|kal|abhi|kab|kaun|kitna|kitne|kahan|kidhar|kuch|sab|koi|mujhe|mujhko|mera|meri|mere|tera|batao|bataiye|dikhao|samjhao|likho|chahiye|nahi|nhi|haan|namaste|dhanyawad|shukriya|accha|theek|thik|kar|karo|karna|karni|karne|karenge|karta|karti|sakte|sakta|sakti|hoga|hogi|honge|hoon|hun|raha|rahi|rahe|rha|rhi|chalu|mtlab|matlab|agar|toh|phir|bhi|sirf|bas|vala|wali|wale|mein|idhar|udhar|yaha|waha|banao|banado|bhejo|nikalo|konsa|kaunsa|haal\s+hai|list\s+karo|daal|isko|usmai|bolo|sunao|samjhe|de\s+do|kar\s+do|itna|itni|zyada|bahut|madad|baat\s+kar\w*|hinglish|hineglish)\b/i', $msg)) {
            return [
                'code'  => 'hi_latn',
                'label' => 'Hinglish',
                'rule'  => 'MIRROR LANGUAGE STRICTLY: Hinglish (warm, polite, friendly Hindi+English written in Roman/English letters only). Tone: gentle, sweet, helpful — NEVER sound rude, sarcastic, or defensive. Example: "Haanji bilkul! Main aapki help karne ke liye ready hoon...". Reply strictly using English alphabet ONLY — NEVER switch to Devanagari, Gujarati, or Marathi script and NEVER mix Gujarati words.',
            ];
        }

        return [
            'code'  => 'en',
            'label' => 'Auto-Mirrored (English / User Language)',
            'rule'  => 'LOCKED OUTPUT LANGUAGE: English (Latin script only for English inputs — never switch to Hindi/Marathi/Devanagari on English prompts; if the user wrote in another language such as Spanish, French, Konkani, Tamil, Telugu, etc., mirror that exact language and script).',
        ];
    }

    /**
     * Detect follow-up complaints about missing images so artwork concepts are regenerated instead of text apologies.
     *
     * @param array<int, array<string, mixed>> $recentTurns
     */
    private function detectImageFollowUpPrompt(string $msg, array $recentTurns): ?string
    {
        if (! preg_match('/\b(where\s+is\s+(the\s+|my\s+)?(image|poster|banner|logo|artwork|picture|pic)|can\s*\'?\s*t\s+see|cannot\s+see|not\s+showing|not\s+visible|did\s+not\s+appear|didn\s*\'?\s*t\s+appear|no\s+image|missing\s+(the\s+|my\s+)?(image|poster|logo))\b/i', $msg)) {
            return null;
        }

        for ($i = count($recentTurns) - 1; $i >= 0; $i--) {
            $turn  = $recentTurns[$i];
            $uMsg  = (string) ($turn['user_message'] ?? '');
            $bMsg  = (string) ($turn['bot_reply'] ?? '');
            $rType = (string) ($turn['response_type'] ?? '');
            if ($rType === 'error' || preg_match('/^(Access restricted:|Only College President, Teacher \/ Coordinator)/iu', $bMsg)) {
                continue;
            }
            $isVis = $rType === 'image' || preg_match('/\b(image|poster|banner|logo|emblem|flyer|artwork|design)\b/i', $uMsg);
            if ($isVis && trim($uMsg) !== '') {
                return $uMsg;
            }
        }

        return null;
    }

    /**
     * Guarantee Indic scripts never leak when English is locked.
     */
    private function enforceLockedLanguageOutput(string $replyText, array $targetLang, bool $hasImages): string
    {
        if ($replyText === '') {
            return $replyText;
        }

        // Ensure polite feminine first-person grammar across Hindi, Hinglish, and Marathi
        $replyText = $this->fixFemaleIndicGrammar($replyText);

        $code = (string) ($targetLang['code'] ?? 'en');
        if ($code === 'hi_latn' && (preg_match('/[\x{0900}-\x{0D7F}]/u', $replyText) || preg_match('/\b(chhe|tame|tamne|nathi|karvu|majama|kem\s*cho)\b/i', $replyText))) {
            $rewrite = $this->ai->chatCompletion(
                'Rewrite the assistant message strictly in natural conversational Hinglish (Hindi + English written using Latin/English letters ONLY). Remove all Gujarati or Devanagari characters and NEVER use Gujarati words like chhe/tame. Return ONLY the Hinglish message.',
                [['role' => 'user', 'content' => $replyText]],
                ['temperature' => 0.1, 'max_tokens' => 800]
            );
            if (! empty($rewrite['ok'])) {
                $candidate = trim((string) ($rewrite['content'] ?? ''));
                if ($candidate !== '' && ! preg_match('/[\x{0900}-\x{0D7F}]/u', $candidate)) {
                    return $this->fixFemaleIndicGrammar($candidate);
                }
            }
        }

        if ($code === 'gu' && ! preg_match('/[\x{0A80}-\x{0AFF}]/u', $replyText)) {
            $rewrite = $this->ai->chatCompletion(
                'Translate the assistant message strictly into pure natural Gujarati (ગુજરાતી script only). NEVER include Hindi, Hinglish, or English sentences. Return ONLY the Gujarati message.',
                [['role' => 'user', 'content' => $replyText]],
                ['temperature' => 0.1, 'max_tokens' => 800]
            );
            if (! empty($rewrite['ok'])) {
                $candidate = trim((string) ($rewrite['content'] ?? ''));
                if ($candidate !== '' && preg_match('/[\x{0A80}-\x{0AFF}]/u', $candidate)) {
                    return $candidate;
                }
            }
        }

        if ($code !== 'en') {
            return $replyText;
        }

        if (! preg_match('/[\x{0900}-\x{0D7F}]/u', $replyText)) {
            return $replyText;
        }

        $rewrite = $this->ai->chatCompletion(
            'Translate the assistant message strictly into clear, concise natural English (Latin script only). Preserve Markdown formatting and numbers. Return ONLY the English message.',
            [['role' => 'user', 'content' => $replyText]],
            ['temperature' => 0.1, 'max_tokens' => 800]
        );
        if (! empty($rewrite['ok'])) {
            $candidate = trim((string) ($rewrite['content'] ?? ''));
            if ($candidate !== '' && ! preg_match('/[\x{0900}-\x{0D7F}]/u', $candidate)) {
                return $candidate;
            }
        }

        return $hasImages
            ? 'Here are the generated event visual concepts below. Click **PNG** or **SVG** on any card to download.'
            : 'I can help you in English. Could you please share a little more detail about what you need?';
    }

    private function isSimpleGreeting(string $msg): bool
    {
        $trimmed = trim($msg);
        if (preg_match('/^(good\s+(morning|afternoon|evening|night)|gm|gn|hi+|hii+|hey+|hello+|helo+|hlo|namaste|namaskar|vanakkam|kem\s*cho|how\s+are\s+(you|u)|how\s+r\s+u|whats?\s*up|what\'?s\s+up|supp|yo+|thanks?|thank\s+you|thx|ok|okay|cool|great|kaise\s+ho|kaise\s+hain|kya\s+haal\s+hai|kasa\s+aahes|kase\s+aahat|all\s+good)(\s+(outplay|ai|assistant|bot|bro|dude|friend|sir|madam|ji|kaise\s+ho|kya\s+haal\s+hai|aahe))?[\s!.,?]*$/iu', $trimmed)) {
            return true;
        }

        return (bool) preg_match('/^(नमस्ते|नमस्कार|सुप्रभात|शुभ\s*प्रभात|शुभ\s*संध्या|कैसे\s*हैं|कैसे\s*हो|कैसी\s*हो|क्या\s*हाल\s*है|कसे\s*आहात|कशी\s*आहेस|કેમ\s*છો|મજામાં|વણક્કમ|வணக்கம்|நலமா|నమస్కారం|ನಮಸ್ಕಾರ|নমস্কার|ഹലോ|ਸਤਿ\s*ਸ੍ਰੀ\s*ਅਕਾਲ|धन्यवाद|शुक्रिया)([\s,!.]*(कैसे\s*(हो|हैं)|क्या\s*हाल\s*(है|हैं)|કહે|મજામાં|कसे\s*आहात))?[\s!.,?]*$/iu', $trimmed);
    }

    private function looksLikeLabAllocationQuery(string $msg): bool
    {
        return (bool) preg_match('/\b(lab|labs|laboratory|seat|seats|allocate|allocated|allotted|workstation|room\s*code|desk)\b|लैब|सीट/iu', $msg)
            && ! preg_match('/\b(all\s+participants|everyone|other\s+student)\b/iu', $msg);
    }

    private function looksLikeDeadlineQuery(string $msg): bool
    {
        return (bool) preg_match('/\b(deadline|deadlines|dedline|last\s+date|due\s+date|kab\s+tak|closing\s+date|submission\s+date)\b|अंतिम\s*तिथि|डेडलाइन|शेवटची\s*तारीख/iu', $msg);
    }

    private function extractMultiCompetitionThreshold(string $msg): ?int
    {
        $words = ['once' => 1, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5];

        if (preg_match('/\bmore\s+than\s+(once|one|two|three|four|five|\d+)\b.{0,25}\b(?:compet\w*|events?|hackathons?|contests?|challenges?|times?)/i', $msg, $m)) {
            $raw = strtolower($m[1]);
            return $words[$raw] ?? max(1, (int) $raw);
        }

        if (preg_match('/\b(participat\w*|register\w*|enroll\w*|joined)\b.{0,35}\bmore\s+than\s+(once|one|two|three|four|five|\d+)\b/i', $msg, $m)) {
            $raw = strtolower($m[2]);
            return $words[$raw] ?? max(1, (int) $raw);
        }

        if (preg_match('/\b(students?|participants?)\b.{0,45}\b(multiple|more\s+than\s+(?:one|1))\b/i', $msg)) {
            return 1;
        }

        return null;
    }

    private function recordUnauthorizedTurn(
        string $msg,
        array $thread,
        array $targetLang,
        ?int $userId,
        string $sessionToken,
        string $role,
        string $denied
    ): array {
        $msgId = $this->messages->recordTurn([
            'thread_id'     => (int) $thread['id'],
            'user_id'       => $userId,
            'session_token' => $sessionToken !== '' ? $sessionToken : 'guest',
            'user_role'     => $role,
            'user_message'  => $msg,
            'bot_reply'     => $denied,
            'response_type' => 'error',
            'meta_json'     => json_encode(['mode' => 'unauthorized', 'lang' => $targetLang['code']], JSON_UNESCAPED_UNICODE),
        ]);
        $this->threads->touchThread((int) $thread['id'], $msg);
        return [
            'ok'            => true,
            'message_id'    => $msgId,
            'thread_uid'    => $thread['thread_uid'],
            'reply'         => $denied,
            'response_type' => 'error',
            'images'        => [],
            'data_grounded' => false,
        ];
    }

    private function isExplicitImageGenerationRequest(string $msg): bool
    {
        if (preg_match('/(?:generate|create|make|draw|design|render|paint|sketch|produce|give\s+me|want|need|show\s+me|another|more|variant|variation|banao|banava|banado|तयार\s*करा|बनवा).{0,40}\b(?:images?|imgs?|iamges?|photos?|pictures?|posters?|banners?|logos?|emblems?|badges?|flyers?|artwork|illustrations?|thumbnails?|avatars?|visuals?|concepts?|designs?|चित्र|फोटो|इमेज|तस्वीर)\b/iu', $msg)) {
            return true;
        }

        if (preg_match('/^\s*(?:images?|imgs?|posters?|banners?|logos?|flyers?|illustrations?)\s+(?:of|for)\b/iu', $msg)) {
            return true;
        }

        return (bool) preg_match('/\b(?:image|poster|banner|logo|flyer|avatar)\s+(?:generator|generation|maker|concept)\b/iu', $msg);
    }

    private function isConfidentialAdminDataRequest(string $msg): bool
    {
        return (bool) preg_match(
            '/(participant\s+list|participants\s+list|student\s+list|students?\s+(?:name|list|who)|all\s+participants|all\s+students|registered\s+students|other\s+student|another\s+student|expense\s+(report|pdf|list|details|data|total|summary)|download\s+expense|audit\s+log|login\s+log|user\s+list|all\s+users|kyc\s+documents?\s+of|phone\s+number\s+of|email\s+of\s+(another|other|all)|सभी\s+छात्रों|सबका\s+नाम|खर्च\s*(रिपोर्ट|पीडीएफ|pdf)|पार्टिसिपेंट\s*लिस्ट)/iu',
            $msg
        );
    }

    private function looksLikeEventsOrScheduleQuery(string $msg): bool
    {
        return (bool) preg_match('/(event|events|schedule|hackathon|competition|deadline|upcoming|इवेंट|इवेंट्स|कार्यक्रम|इव्हेंट|इव्हेंट्स|स्पर्धा|प्रतियोगिता|ઇવેન્ટ|ઇવેન્ટ્સ|સ્પર્ધા|કાર્યક્રમ|நிகழ்வு|நிகழ்வுகள்|போட்டி|ఈవెంట్|పోటీ|ಕಾರ್ಯಕ್ರಮ|ಸ್ಪರ್ಧೆ|ইভেন্ট|প্রতিযোগিতা|প্ৰতিযোগিতা|ਇਵੈਂਟ|ਮੁਕਾਬਲਾ|प्रतियोगिताको|ઇવેન્ટ\s*ક્યારે|लिस्ट\s*करो|कब\s*है)/iu', $msg);
    }

    /**
     * Detect pure ChatGPT-style general knowledge / coding / brainstorming prompts that
     * do not need database schema inspection or follow-up DB/image state.
     *
     * @param array<int, array<string, mixed>> $recentTurns
     */
    private function isPlatformHowToQuery(string $msg): bool
    {
        if (! preg_match('/\b(how\s+(do|can|to)\s+i|how\s+to|steps\s+to|guide\s+me|process\s+(of|for|to)|kaise\s+(kare|karu|hota|banaye|register)|kasa\s+karaycha)\b/iu', $msg)) {
            return false;
        }
        if (preg_match('/\b(how\s+many|registered\s+for|my\s+lab|which\s+lab|deadline|report|pdf|generate\s+.*(image|poster|logo|report)|expense|participant\s+list)\b/iu', $msg)) {
            return false;
        }

        return (bool) preg_match('/\b(register|signup|account|otp|team|kyc|submit|submission|video|certificate|verify|pass|reset\s+password|login|lab|outplay)\b/iu', $msg);
    }

    private function looksLikeSimpleEventsListQuery(string $msg): bool
    {
        if (! $this->looksLikeEventsOrScheduleQuery($msg)) {
            return false;
        }

        // Skip complex organizer queries ("report", "participants registered", "expenses", "how many users", "average")
        return ! preg_match('/\b(report|pdf|expense|expenses|judge|judges|audit|more\s+than|how\s+many|count|rank|winner|winners|registered\s+for\s+recently|image|poster|logo)\b/iu', $msg);
    }

    private function isPureGeneralChatGptQuery(string $msg, array $recentTurns): bool
    {
        if ($this->detectImageFollowUpPrompt($msg, $recentTurns) !== null) {
            return false;
        }
        if (
            $this->extractMultiCompetitionThreshold($msg) !== null
            || $this->isConfidentialAdminDataRequest($msg)
            || $this->looksLikeLabAllocationQuery($msg)
            || $this->looksLikeDeadlineQuery($msg)
            || $this->looksLikeEventsOrScheduleQuery($msg)
        ) {
            return false;
        }

        // Only enter heavy SQL/report/image planner if prompt mentions OUTPLAY domain entities or explicit follow-ups to DB history
        $hasDbContextInHistory = false;
        if ($recentTurns !== []) {
            $last = end($recentTurns);
            if (! empty($last['meta_json']) && str_contains((string) $last['meta_json'], '"context_hint"')) {
                $hasDbContextInHistory = (bool) preg_match('/\b(their|those|them|above|deadlines?|students?|events?|same)\b/i', $msg);
            }
        }
        if ($hasDbContextInHistory) {
            return false;
        }

        $platformPattern = '/\b(outplay|events?|compet\w*|hackathons?|rounds?|register|registrations?|teams?|kyc|submit|submissions?|judges?|rubrics?|marks|scores?|ranks?|results?|certificates?|passes?|qr|checkins?|expenses?|budget|audits?|logs?|students?|participat\w*|colleges?|presidents?|coordinators?|super\s*admins?|approval|approved|pending|forward|forwarded|verify|verified|reports?|pdf|csv|images?|imgs?|iamges?|photos?|pictures?|posters?|banners?|logos?|emblems?|badges?|flyers?|artwork|sketch|designs?|registered\s+for|another\s+student|platform)\b|स्पर्धा|प्रतियोगिता|इव्हेंट|इवेंट|अहवाल|रिपोर्ट|पीडीएफ|चित्र|फोटो|इमेज|तस्वीर|नोंदणी|प्रमाणपत्र|खर्च|लैब|सीट|डेडलाइन|पार्टिसिपेंट|ઇવેન્ટ|સ્પર્ધા|પ્રમાણપત્ર|நிகழ்வு|போட்டி|சான்றிதழ்|ఈవెంట్|పోటీ|ಕಾರ್ಯಕ್ರಮ|ಸ್ಪರ್ಧೆ|ইভেন্ট|প্রতিযোগিতা|প্ৰতিযোগিতা|ਇਵੈਂਟ|ਮੁਕਾਬਲਾ/iu';

        return ! preg_match($platformPattern, $msg);
    }

    private function isDateOrTimeQuery(string $msg): bool
    {
        return (bool) preg_match('/^\s*(what\s+is\s+(the\s+)?(date|day|time)\s*(today|now)?|today\'?s\s+date|current\s+(date|time)|date\s+today|aaj\s+(ki\s+)?(date|tarikh|din)|kya\s+date\s+hai)\s*[?!.]*\s*$/i', $msg);
    }

    private function recordDirectSystemTurn(
        string $msg,
        array $thread,
        array $targetLang,
        ?int $userId,
        string $sessionToken,
        string $role,
        string $replyText
    ): array {
        $msgId = $this->messages->recordTurn([
            'thread_id'     => (int) $thread['id'],
            'user_id'       => $userId,
            'session_token' => $sessionToken !== '' ? $sessionToken : 'guest',
            'user_role'     => $role,
            'user_message'  => $msg,
            'bot_reply'     => $replyText,
            'response_type' => 'text',
            'meta_json'     => json_encode(['mode' => 'general', 'provider' => 'system_clock', 'lang' => $targetLang['code']], JSON_UNESCAPED_UNICODE),
        ]);
        $this->threads->touchThread((int) $thread['id'], $msg);
        $updatedThread = $this->threads->find((int) $thread['id']);

        return [
            'ok'            => true,
            'message_id'    => $msgId,
            'thread_uid'    => $thread['thread_uid'],
            'thread_title'  => $updatedThread['title'] ?? $thread['title'],
            'reply'         => $replyText,
            'response_type' => 'text',
            'report_title'  => null,
            'report_html'   => null,
            'image_url'     => null,
            'images'        => [],
            'data_grounded' => false,
        ];
    }

    private function runSingleStepSqlAnswer(
        string $msg,
        string $sql,
        string $purpose,
        array $actor,
        array $thread,
        array $targetLang,
        ?int $userId,
        string $sessionToken,
        string $role,
        string $extraHint = ''
    ): ?array {
        $exec = $this->dbQuery->executeAuthorizedSelect($sql, $actor);
        if (empty($exec['ok'])) {
            return null;
        }

        $rows     = is_array($exec['rows'] ?? null) ? $exec['rows'] : [];
        $langCode = (string) ($targetLang['code'] ?? 'en');
        $provider = (string) ($this->ai->getStatus()['provider'] ?? '');

        // Live local CPU Ollama: render verified SQL results directly in <5ms instead of waiting for a heavy synthesis pass
        if (! $this->ai->hasHttpTransport() && $provider === 'ollama' && in_array($langCode, ['en', 'hi_latn', 'mr_latn'], true)) {
            $replyText    = $this->formatSqlRowsAsMarkdown($purpose, $rows, $extraHint);
            $responseType = ($rows !== [] && str_contains($replyText, '|')) ? 'table' : 'text';
            $messageId    = $this->messages->recordTurn([
                'thread_id'     => (int) $thread['id'],
                'user_id'       => $userId,
                'session_token' => $sessionToken !== '' ? $sessionToken : 'guest',
                'user_role'     => $role,
                'user_message'  => $msg,
                'bot_reply'     => $replyText,
                'response_type' => $responseType,
                'meta_json'     => json_encode([
                    'mode'         => 'database',
                    'provider'     => 'ollama_fast_sql',
                    'model'        => $this->ai->getStatus()['model'] ?? '',
                    'lang'         => $langCode,
                    'context_hint' => $purpose . ' (' . count($rows) . ' rows)',
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);

            $this->threads->touchThread((int) $thread['id'], $msg);
            $updatedThread = $this->threads->find((int) $thread['id']);

            return [
                'ok'            => true,
                'message_id'    => $messageId,
                'thread_uid'    => $thread['thread_uid'],
                'thread_title'  => $updatedThread['title'] ?? $thread['title'],
                'reply'         => $replyText,
                'response_type' => $responseType,
                'report_title'  => null,
                'report_html'   => null,
                'image_url'     => null,
                'images'        => [],
                'data_grounded' => true,
            ];
        }

        $synthSystem = $this->buildDatabaseSynthesisPrompt($actor, $targetLang['rule']);
        $synthInput  = "User Question: {$msg}\n\n"
            . "Verified Database Retrieval Results (JSON):\n"
            . json_encode([[
                'purpose'   => $purpose,
                'ok'        => true,
                'row_count' => $exec['row_count'] ?? 0,
                'rows'      => $rows,
                'error'     => null,
            ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            . ($extraHint !== '' ? "\n\n" . $extraHint : '')
            . "\n\nNote: Format concisely using a clean Markdown table or bullet list strictly in the user's locked language.";

        $synthRes = $this->ai->chatCompletion($synthSystem, [['role' => 'user', 'content' => $synthInput]], [
            'temperature' => 0.25,
            'max_tokens'  => 450,
        ]);

        if (empty($synthRes['ok'])) {
            return [
                'ok'         => false,
                'thread_uid' => $thread['thread_uid'],
                'error_code' => $synthRes['error_code'] ?? 'provider_error',
                'error'      => $synthRes['error'] ?? 'Unable to reach AI provider.',
            ];
        }

        $replyText    = $this->stripStrayHtmlFromMarkdown(trim((string) ($synthRes['content'] ?? '')));
        $replyText    = $this->enforceLockedLanguageOutput($replyText, $targetLang, false);
        $responseType = str_contains($replyText, '|') ? 'table' : 'text';

        $messageId = $this->messages->recordTurn([
            'thread_id'     => (int) $thread['id'],
            'user_id'       => $userId,
            'session_token' => $sessionToken !== '' ? $sessionToken : 'guest',
            'user_role'     => $role,
            'user_message'  => $msg,
            'bot_reply'     => $replyText,
            'response_type' => $responseType,
            'meta_json'     => json_encode([
                'mode'         => 'database',
                'provider'     => $synthRes['provider'] ?? '',
                'model'        => $synthRes['model'] ?? '',
                'lang'         => $targetLang['code'],
                'context_hint' => $purpose . ' (' . ($exec['row_count'] ?? 0) . ' rows)',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $this->threads->touchThread((int) $thread['id'], $msg);
        $updatedThread = $this->threads->find((int) $thread['id']);

        return [
            'ok'            => true,
            'message_id'    => $messageId,
            'thread_uid'    => $thread['thread_uid'],
            'thread_title'  => $updatedThread['title'] ?? $thread['title'],
            'reply'         => $replyText,
            'response_type' => $responseType,
            'report_title'  => null,
            'report_html'   => null,
            'image_url'     => null,
            'images'        => [],
            'data_grounded' => true,
            'lang'          => $targetLang['code'] ?? 'en',
            'explicit_lang' => ! empty($targetLang['explicit']),
            'speech_locale' => $this->resolveSpeechLocaleForCode((string) ($targetLang['code'] ?? 'en')),
        ];
    }

    private function detectDynamicRequestedLanguage(string $msg): ?array
    {
        $aliases = [
            'maithli'       => ['mai', 'Maithili', 'Devanagari (मैथिली)'],
            'maithili'      => ['mai', 'Maithili', 'Devanagari (मैथिली)'],
            'mithila'       => ['mai', 'Maithili', 'Devanagari (मैथिली)'],
            'bhojpuri'      => ['bho', 'Bhojpuri', 'Devanagari (भोजपुरी)'],
            'bhojpri'       => ['bho', 'Bhojpuri', 'Devanagari (भोजपुरी)'],
            'sanskrit'      => ['sa', 'Sanskrit', 'Devanagari (संस्कृतम्)'],
            'sankrit'       => ['sa', 'Sanskrit', 'Devanagari (संस्कृतम्)'],
            'sindhi'        => ['sd', 'Sindhi', 'native Sindhi script'],
            'kashmiri'      => ['ks', 'Kashmiri', 'native Kashmiri script'],
            'dogri'         => ['doi', 'Dogri', 'Devanagari (डोगरी)'],
            'manipuri'      => ['mni', 'Manipuri', 'Meitei / native Manipuri script'],
            'meitei'        => ['mni', 'Manipuri', 'Meitei / native Manipuri script'],
            'santali'       => ['sat', 'Santali', 'native Santali / Ol Chiki or Devanagari'],
            'bodo'          => ['brx', 'Bodo', 'Devanagari (बड़ो)'],
            'tulu'          => ['tcy', 'Tulu', 'Kannada / native Tulu style'],
            'kodava'        => ['kfa', 'Kodava', 'native Kodava style'],
            'marwari'       => ['mwr', 'Marwari', 'Devanagari (मारवाड़ी)'],
            'marwadi'       => ['mwr', 'Marwari', 'Devanagari (मारवाड़ी)'],
            'rajasthani'    => ['raj', 'Rajasthani', 'Devanagari (राजस्थानी)'],
            'haryanvi'      => ['bgc', 'Haryanvi', 'Devanagari (हरियाणवी)'],
            'harayanvi'     => ['bgc', 'Haryanvi', 'Devanagari (हरियाणवी)'],
            'awadhi'        => ['awa', 'Awadhi', 'Devanagari (अवधी)'],
            'magahi'        => ['mag', 'Magahi', 'Devanagari (मगही)'],
            'chhattisgarhi' => ['hne', 'Chhattisgarhi', 'Devanagari (छत्तीसगढ़ी)'],
            'garhwali'      => ['gbm', 'Garhwali', 'Devanagari (गढ़वाली)'],
            'kumaoni'       => ['kfy', 'Kumaoni', 'Devanagari (कुमाऊँनी)'],
            'bundeli'       => ['bns', 'Bundeli', 'Devanagari (बुन्देली)'],
            'kutchi'        => ['kfr', 'Kutchi', 'Gujarati / Devanagari'],
            'dutch'         => ['nl', 'Dutch', 'Dutch'],
            'polish'        => ['pl', 'Polish', 'Polish'],
            'swedish'       => ['sv', 'Swedish', 'Swedish'],
            'norwegian'     => ['no', 'Norwegian', 'Norwegian'],
            'danish'        => ['da', 'Danish', 'Danish'],
            'finnish'       => ['fi', 'Finnish', 'Finnish'],
            'greek'         => ['el', 'Greek', 'Greek script'],
            'hebrew'        => ['he', 'Hebrew', 'Hebrew script'],
            'persian'       => ['fa', 'Persian', 'Persian script'],
            'farsi'         => ['fa', 'Persian', 'Persian script'],
            'pashto'        => ['ps', 'Pashto', 'Pashto script'],
            'swahili'       => ['sw', 'Swahili', 'Swahili'],
            'zulu'          => ['zu', 'Zulu', 'Zulu'],
            'amharic'       => ['am', 'Amharic', 'Geʽez script'],
            'yoruba'        => ['yo', 'Yoruba', 'Yoruba'],
            'malay'         => ['ms', 'Malay', 'Malay'],
            'tagalog'       => ['tl', 'Filipino', 'Filipino'],
            'filipino'      => ['tl', 'Filipino', 'Filipino'],
            'ukrainian'     => ['uk', 'Ukrainian', 'Cyrillic'],
            'czech'         => ['cs', 'Czech', 'Czech'],
            'romanian'      => ['ro', 'Romanian', 'Romanian'],
            'hungarian'     => ['hu', 'Hungarian', 'Hungarian'],
            'turkish'       => ['tr', 'Turkish', 'Turkish'],
            'indonesian'    => ['id', 'Indonesian', 'Indonesian'],
            'vietnamese'    => ['vi', 'Vietnamese', 'Vietnamese'],
            'latin'         => ['la', 'Latin', 'Latin'],
            'burmese'       => ['my', 'Burmese', 'Burmese script'],
            'khmer'         => ['km', 'Khmer', 'Khmer script'],
            'lao'           => ['lo', 'Lao', 'Lao script'],
            'tibetan'       => ['bo', 'Tibetan', 'Tibetan script'],
            'cantonese'     => ['zh', 'Cantonese', 'Traditional Chinese'],
        ];

        $candidate = '';
        if (preg_match('/\b(?:speak|talk|reply|answer|chat|write|converse|respond)\s+(?:to\s+me\s+)?(?:in\s+)?([a-z]{3,22})\b/i', $msg, $m)) {
            $candidate = strtolower($m[1]);
        } elseif (preg_match('/\b([a-z]{3,22})\s+(?:me|mein|ma|madhe|il|lo|vich|te)\s+(?:bol\w*|baat|reply|speak|chat|bata\w*)\b/i', $msg, $m)) {
            $candidate = strtolower($m[1]);
        } elseif (preg_match('/\bin\s+([a-z]{4,22})\b/i', $msg, $m)) {
            $w = strtolower($m[1]);
            if (isset($aliases[$w])) {
                $candidate = $w;
            }
        }

        if ($candidate === '') {
            return null;
        }

        $nonLanguageWords = [
            'detail', 'details', 'short', 'brief', 'simple', 'points', 'bullet', 'bullets', 'table', 'plain',
            'general', 'code', 'json', 'text', 'list', 'steps', 'easy', 'fast', 'good', 'clear', 'voice',
            'audio', 'outplay', 'public', 'guest', 'mode', 'chat', 'help', 'this', 'that', 'what', 'more',
            'full', 'here', 'mind', 'fact', 'case', 'time', 'line', 'home', 'page', 'turn', 'part', 'step',
            'form', 'work', 'test', 'play', 'make', 'know', 'need', 'find', 'show', 'give', 'take', 'wait',
            'well', 'next', 'last', 'only', 'just', 'very', 'some', 'many', 'each', 'both', 'same', 'sure',
            'true', 'none', 'else', 'such', 'much', 'even', 'most', 'best', 'fine', 'soon', 'back', 'down',
            'over', 'from', 'with', 'into', 'onto', 'upon', 'about', 'after', 'under', 'above', 'below',
            'between', 'person', 'words', 'minute', 'seconds', 'hours', 'today', 'tomorrow', 'event', 'events',
            'report', 'reports', 'labs', 'seat', 'seats', 'pass', 'score', 'marks', 'judge', 'team', 'college',
            'student', 'admin', 'format', 'style', 'order', 'tone', 'another', 'other', 'every', 'first', 'second',
        ];
        if (in_array($candidate, $nonLanguageWords, true)) {
            return null;
        }

        if (isset($aliases[$candidate])) {
            [$code, $label, $script] = $aliases[$candidate];
            return [
                'code'     => $code,
                'label'    => $label,
                'rule'     => "LOCKED OUTPUT LANGUAGE: {$label} ({$script}). Write the ENTIRE response strictly in natural {$label} — NEVER reply in English.",
                'explicit' => true,
            ];
        }

        // Only match verified known language aliases so normal English phrases ("speak clearly", "write python") are never hijacked
        return null;
    }

    private function resolveSpeechLocaleForCode(string $code): string
    {
        return match ($code) {
            'hi', 'hi_latn', 'mai', 'bho', 'sa', 'awa', 'mag', 'hne', 'bgc', 'raj', 'mwr', 'doi', 'brx', 'kok' => 'hi-IN',
            'mr', 'mr_latn' => 'mr-IN',
            'ne'            => 'ne-NP',
            'gu', 'gu_latn' => 'gu-IN',
            'ta', 'ta_latn' => 'ta-IN',
            'te', 'te_latn' => 'te-IN',
            'kn', 'kn_latn', 'tcy', 'kfa' => 'kn-IN',
            'ml', 'ml_latn' => 'ml-IN',
            'bn', 'bn_latn', 'as' => 'bn-IN',
            'pa', 'pa_latn' => 'pa-IN',
            'or'            => 'or-IN',
            'si'            => 'si-LK',
            'ur'            => 'ur-PK',
            'ar', 'fa'      => 'ar-SA',
            'ja'            => 'ja-JP',
            'ko'            => 'ko-KR',
            'zh'            => 'zh-CN',
            'th'            => 'th-TH',
            'ru', 'uk'      => 'ru-RU',
            'es'            => 'es-ES',
            'fr'            => 'fr-FR',
            'de'            => 'de-DE',
            'pt'            => 'pt-BR',
            'it'            => 'it-IT',
            'nl'            => 'nl-NL',
            'pl'            => 'pl-PL',
            'tr'            => 'tr-TR',
            'id'            => 'id-ID',
            'vi'            => 'vi-VN',
            default         => 'en-IN',
        };
    }

    /**
     * Render verified SQL rows into a clean Markdown table cleanly in PHP (<1ms).
     *
     * @param list<array<string, mixed>> $rows
     */
    private function formatSqlRowsAsMarkdown(string $purpose, array $rows, string $emptyHint = ''): string
    {
        if ($rows === []) {
            if ($emptyHint !== '' && preg_match('/politely state that (.+)$/i', $emptyHint, $m)) {
                return 'No records found — ' . lcfirst(trim($m[1]));
            }
            if ($emptyHint !== '' && preg_match('/clearly state that (.+)$/i', $emptyHint, $m)) {
                return ucfirst(trim($m[1]));
            }

            return "No matching live records were found for **{$purpose}**.";
        }

        $cols    = array_slice(array_keys($rows[0]), 0, 6);
        $headers = array_map(static fn (string $c): string => ucwords(str_replace('_', ' ', $c)), $cols);
        $md      = "**{$purpose}** (" . count($rows) . " found, live database):\n\n";
        $md     .= '| ' . implode(' | ', $headers) . " |\n";
        $md     .= '| ' . implode(' | ', array_fill(0, count($cols), '---')) . " |\n";

        foreach ($rows as $row) {
            $cells = [];
            foreach ($cols as $col) {
                $val     = trim((string) ($row[$col] ?? '—'));
                $val     = $val === '' ? '—' : str_replace(['|', "\r", "\n"], ['/', ' ', ' '], $val);
                $cells[] = mb_strimwidth($val, 0, 60, '...');
            }
            $md .= '| ' . implode(' | ', $cells) . " |\n";
        }

        return trim($md);
    }

    private function handleDirectChatGptTurn(
        string $msg,
        array $actor,
        array $thread,
        array $historyMsgs,
        array $targetLang,
        ?int $userId,
        string $sessionToken,
        string $role
    ): array {
        $howToGuide = '';
        if ($this->isPlatformHowToQuery($msg)) {
            $howToGuide = "\nOUTPLAY WORKFLOW GUIDE (use only if relevant):\n"
                . "- Register & OTP: Open `/register`, submit details, and enter the 6-digit OTP to activate.\n"
                . "- Event Registration & Teams: Sign in at `/login` -> Browse Events (`/student/events`) -> click Register (Choose Individual or Create/Join Team by code; manage members & KYC ID under `/student/teams`).\n"
                . "- Submissions & Video: Open `/student/submissions`, attach repo URL, docs, and live-recorded working website video; submissions go to College President for verification before judging.\n"
                . "- Passes & Certificates: QR passes at `/student/passes`; certificates at `/student/certificates` or `/verify-certificate`.\n";
        }

        $nowIst = date('l, d F Y, h:i A') . ' IST';
        $langCode = (string) ($targetLang['code'] ?? 'en');
        $grammarRule = in_array($langCode, ['en', 'hi', 'hi_latn', 'mr', 'mr_latn'], true)
            ? 'When speaking Hindi, Hinglish, or Marathi, ALWAYS use natural feminine self-reference grammar ("samjhati hoon", "bata rahi hoon", "kar sakti hoon", "कर सकती हूँ", "बता रही हूँ", "सांगते" — NEVER masculine "samjhata hoon", "sakta hoon", "raha hoon", or "bhai/bro" slang). '
            : 'Use natural polite feminine self-reference grammar strictly in the locked target language — NEVER mix Hindi, Hinglish, or Marathi words into the response. ';

        $sys = "You are OUTPLAY AI Assistant — a friendly female ChatGPT-style assistant. "
            . "Current Real-Time Date & Time: {$nowIst}. "
            . "{$targetLang['rule']} "
            . $grammarRule
            . 'Answer clearly, accurately, and concisely in clean Markdown. If asked for today\'s date, day, year, or time, use the exact Current Real-Time Date & Time provided above. Never return JSON.'
            . $howToGuide;

        $msgs = array_merge($historyMsgs, [['role' => 'user', 'content' => $msg]]);
        $res  = $this->ai->chatCompletion($sys, $msgs, [
            'temperature' => 0.4,
            'max_tokens'  => 380,
        ]);

        if (empty($res['ok'])) {
            return [
                'ok'         => false,
                'thread_uid' => $thread['thread_uid'],
                'error_code' => $res['error_code'] ?? 'provider_error',
                'error'      => $res['error'] ?? 'Unable to reach the AI provider right now.',
            ];
        }

        $raw   = trim((string) ($res['content'] ?? ''));
        $reply = $raw;
        $maybeJson = $this->ai->extractJson($raw);
        if (is_array($maybeJson) && ! empty($maybeJson['direct_reply'])) {
            $reply = trim((string) $maybeJson['direct_reply']);
        }
        $reply = $this->stripStrayHtmlFromMarkdown($reply);
        $reply = $this->enforceLockedLanguageOutput($reply, $targetLang, false);

        if ($reply === '') {
            return [
                'ok'         => false,
                'thread_uid' => $thread['thread_uid'],
                'error_code' => 'invalid_response',
                'error'      => 'The AI provider returned an empty reply. Please try again.',
            ];
        }

        $messageId = $this->messages->recordTurn([
            'thread_id'     => (int) $thread['id'],
            'user_id'       => $userId,
            'session_token' => $sessionToken !== '' ? $sessionToken : 'guest',
            'user_role'     => $role,
            'user_message'  => $msg,
            'bot_reply'     => $reply,
            'response_type' => 'text',
            'meta_json'     => json_encode([
                'mode'     => 'general',
                'provider' => $res['provider'] ?? '',
                'model'    => $res['model'] ?? '',
                'lang'     => $targetLang['code'],
                'explicit' => ! empty($targetLang['explicit']),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $this->threads->touchThread((int) $thread['id'], $msg);
        $updatedThread = $this->threads->find((int) $thread['id']);

        return [
            'ok'            => true,
            'message_id'    => $messageId,
            'thread_uid'    => $thread['thread_uid'],
            'thread_title'  => $updatedThread['title'] ?? $thread['title'],
            'reply'         => $reply,
            'response_type' => 'text',
            'report_title'  => null,
            'report_html'   => null,
            'image_url'     => null,
            'images'        => [],
            'data_grounded' => false,
            'lang'          => $targetLang['code'] ?? 'en',
            'explicit_lang' => ! empty($targetLang['explicit']),
            'speech_locale' => $this->resolveSpeechLocaleForCode((string) ($targetLang['code'] ?? 'en')),
        ];
    }

    private function stripStrayHtmlFromMarkdown(string $text): string
    {
        if ($text === '') {
            return $text;
        }
        // Strip fabricated Markdown image URLs (e.g., https://yourserver.com/path/to/image.png) from small models
        $clean = (string) preg_replace('/!\[[^\]]*\]\([^)]*\)/u', '', $text);
        if (str_contains($clean, '<')) {
            $clean = preg_replace('/<\s*br\s*\/?\s*>/i', "\n", $clean);
            $clean = preg_replace('/<\/\s*(p|div|li|tr)\s*>/i', "\n", (string) $clean);
            $clean = preg_replace('/<\s*(p|div|ul|ol|li|strong|em|b|i)\b[^>]*>/i', '', (string) $clean);
            $clean = preg_replace('/<\/\s*(ul|ol|strong|em|b|i)\s*>/i', '', (string) $clean);
        }
        return trim((string) preg_replace("/\n{3,}/", "\n\n", (string) $clean));
    }

    /**
     * Handle short greetings cleanly through the active AI provider without stale history or planner JSON clutter.
     */
    private function handleGreetingTurn(
        string $msg,
        array $actor,
        array $thread,
        array $targetLang,
        ?int $userId,
        string $sessionToken,
        string $role
    ): array {
        $userName    = trim((string) ($actor['name'] ?? ''));
        $firstName   = $userName !== '' ? explode(' ', $userName)[0] : 'there';
        $roleDisplay = (string) ($actor['role_display'] ?? 'User');

        $nowIst    = date('l, d F Y, h:i A') . ' IST';
        $langCode  = (string) ($targetLang['code'] ?? 'en');
        $greetGrammar = in_array($langCode, ['en', 'hi', 'hi_latn', 'mr', 'mr_latn'], true)
            ? 'When greeting in Hindi/Hinglish/Marathi, always use feminine self-reference grammar ("kar sakti hoon", "bata rahi hoon", "कर सकती हूँ" — never masculine "raha hoon"/"sakta hoon"). '
            : 'Use natural feminine self-reference grammar strictly in the locked target language without mixing Hindi or Hinglish words. ';
        $sysPrompt = "You are the OUTPLAY Intelligent AI Assistant (friendly female assistant) talking to {$firstName} ({$roleDisplay}). "
            . "Current Real-Time Date & Time: {$nowIst}. "
            . "{$targetLang['rule']} {$greetGrammar}Reply warmly, naturally, and concisely in 1-2 short sentences matching their greeting and offering help with OUTPLAY events, registrations, evaluations, or reports. "
            . 'NEVER mention permissions, access restrictions, images, or internal rules.';

        $res = $this->ai->chatCompletion(
            $sysPrompt,
            [['role' => 'user', 'content' => $msg]],
            ['temperature' => 0.35, 'max_tokens' => 140]
        );

        $replyText = '';
        if (! empty($res['ok'])) {
            $candidate = trim((string) ($res['content'] ?? ''));
            if (
                $candidate !== ''
                && ! preg_match('/(Only College President|Access restricted|generate images)/iu', $candidate)
            ) {
                $replyText = $candidate;
            }
        }

        if ($replyText === '') {
            if (! empty($res['error_code']) && $res['error_code'] === 'network_error') {
                return [
                    'ok'         => false,
                    'thread_uid' => $thread['thread_uid'],
                    'error_code' => 'network_error',
                    'error'      => $res['error'] ?? 'Unable to reach the AI provider right now.',
                ];
            }
            $lowerMsg = mb_strtolower($msg);
            $langCode = (string) ($targetLang['code'] ?? 'en');
            if ($langCode === 'mr') {
                $replyText = 'नमस्कार' . ($userId ? ", {$firstName}" : '') . '! OUTPLAY वर तुमचे स्वागत आहे. आज मी तुम्हाला कशी मदत करू शकते?';
            } elseif ($langCode === 'hi') {
                $replyText = 'नमस्ते' . ($userId ? ", {$firstName}" : '') . '! OUTPLAY में आपका स्वागत है। आज मैं आपकी क्या सहायता कर सकती हूँ?';
            } elseif (str_contains($lowerMsg, 'good morning') || $lowerMsg === 'gm') {
                $replyText = "Good morning" . ($userId ? ", {$firstName}" : '') . "! Welcome to OUTPLAY. How can I assist you today?";
            } elseif (str_contains($lowerMsg, 'good afternoon')) {
                $replyText = "Good afternoon" . ($userId ? ", {$firstName}" : '') . "! How can I assist you on OUTPLAY today?";
            } elseif (str_contains($lowerMsg, 'good evening')) {
                $replyText = "Good evening" . ($userId ? ", {$firstName}" : '') . "! How can I help you with OUTPLAY today?";
            } elseif (str_contains($lowerMsg, 'thank')) {
                $replyText = "You're welcome! Let me know if you need anything else on OUTPLAY.";
            } else {
                $replyText = "Hello" . ($userId ? ", {$firstName}" : '') . "! How can I assist you with OUTPLAY today?";
            }
        }

        $replyText = $this->enforceLockedLanguageOutput($replyText, $targetLang, false);
        $status    = $this->ai->getStatus();

        $messageId = $this->messages->recordTurn([
            'thread_id'     => (int) $thread['id'],
            'user_id'       => $userId,
            'session_token' => $sessionToken !== '' ? $sessionToken : 'guest',
            'user_role'     => $role,
            'user_message'  => $msg,
            'bot_reply'     => $replyText,
            'response_type' => 'text',
            'report_title'  => null,
            'report_html'   => null,
            'meta_json'     => json_encode([
                'mode'     => 'general',
                'provider' => $res['provider'] ?? ($status['provider'] ?? ''),
                'model'    => $res['model'] ?? ($status['model'] ?? ''),
                'lang'     => $targetLang['code'],
                'explicit' => ! empty($targetLang['explicit']),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $this->threads->touchThread((int) $thread['id'], $msg);
        $updatedThread = $this->threads->find((int) $thread['id']);

        return [
            'ok'            => true,
            'message_id'    => $messageId,
            'thread_uid'    => $thread['thread_uid'],
            'thread_title'  => $updatedThread['title'] ?? $thread['title'],
            'reply'         => $replyText,
            'response_type' => 'text',
            'report_title'  => null,
            'report_html'   => null,
            'image_url'     => null,
            'images'        => [],
            'data_grounded' => false,
            'lang'          => $targetLang['code'] ?? 'en',
            'explicit_lang' => ! empty($targetLang['explicit']),
            'speech_locale' => $this->resolveSpeechLocaleForCode((string) ($targetLang['code'] ?? 'en')),
        ];
    }

    /**
     * Prevent smaller local models from parroting image-permission boilerplate on ordinary prompts.
     */
    private function fixFemaleIndicGrammar(string $text): string
    {
        $patterns = [
            '/\b(samjhata|batata|dikhaata|dikhata|karta|likhta|bolta|sunata|sochta)\s+(hoon|hun|hu)\b/i' => static function (array $m): string {
                $stem = strtolower($m[1]);
                $map  = [
                    'samjhata' => 'samjhati',
                    'batata'   => 'batati',
                    'dikhaata' => 'dikhaati',
                    'dikhata'  => 'dikhati',
                    'karta'    => 'karti',
                    'likhta'   => 'likhti',
                    'bolta'    => 'bolti',
                    'sunata'   => 'sunati',
                    'sochta'   => 'sochti',
                ];
                $rep = $map[$stem] ?? $m[1];
                if (ctype_upper($m[1][0])) {
                    $rep = ucfirst($rep);
                }
                return $rep . ' ' . $m[2];
            },
            '/\b(kar|de|bata|dikha|samjha|bol|sun|ja|aa|le|ho)\s+raha\s+(hoon|hun|hu)\b/i' => static fn (array $m): string => $m[1] . ' rahi ' . $m[2],
            '/\b(kar|de|bata|dikha|samjha|bol|sun)\s+sakta\s+(hoon|hun|hu)\b/i'          => static fn (array $m): string => $m[1] . ' sakti ' . $m[2],
            '/\bmain\s+aapka\s+(assistant|sahayak)\s+(hoon|hun|hu)\b/i'                    => static fn (array $m): string => 'main aapki ' . $m[1] . ' ' . $m[2],
            '/समझाता\s+(हूँ|हुँ)/u'                                                       => static fn (array $m): string => 'समझाती ' . $m[1],
            '/बताता\s+(हूँ|हुँ)/u'                                                         => static fn (array $m): string => 'बताती ' . $m[1],
            '/करता\s+(हूँ|हुँ)/u'                                                          => static fn (array $m): string => 'करती ' . $m[1],
            '/रहा\s+(हूँ|हुँ)/u'                                                           => static fn (array $m): string => 'रही ' . $m[1],
            '/सकता\s+(हूँ|हुँ)/u'                                                         => static fn (array $m): string => 'सकती ' . $m[1],
        ];

        foreach ($patterns as $regex => $cb) {
            $text = (string) preg_replace_callback($regex, $cb, $text);
        }

        return $text;
    }

    private function sanitizeFalsePermissionRefusal(
        string $replyText,
        string $userMsg,
        string $mode,
        bool $isVisualRequest,
        array $actor,
        array $targetLang
    ): string {
        if ($replyText === '' || $mode === 'unauthorized') {
            return $replyText;
        }

        $isEcho = (bool) preg_match('/only\s+(?:logged-in\s+)?college\s+president.{0,80}generate\s+images/iu', $replyText);
        if (! $isEcho) {
            return $replyText;
        }

        if ($this->permissions->canGenerateImages($actor) || ! $isVisualRequest) {
            $retry = $this->ai->chatCompletion(
                "You are the OUTPLAY Intelligent AI Assistant. {$targetLang['rule']} Answer the user's message directly, helpfully, and concisely without mentioning permissions or access restrictions.",
                [['role' => 'user', 'content' => $userMsg]],
                ['temperature' => 0.3, 'max_tokens' => 500]
            );
            if (! empty($retry['ok'])) {
                $clean = trim((string) ($retry['content'] ?? ''));
                if ($clean !== '' && ! preg_match('/only\s+(?:logged-in\s+)?college\s+president.{0,80}generate\s+images/iu', $clean)) {
                    return $clean;
                }
            }

            return 'Hello! How can I assist you with OUTPLAY events, registrations, evaluations, or reports today?';
        }

        return $replyText;
    }
}

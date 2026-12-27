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

        $recentTurns  = $this->messages->getRecentContextTurns((int) $thread['id'], 8);
        $historyMsgs  = $this->context->formatHistoryMessages($recentTurns);

        // Fast, clean conversational path for pure greetings/pleasantries so stale thread history
        // or complex planner instructions never trigger false permission refusals.
        if ($this->isSimpleGreeting($msg)) {
            return $this->handleGreetingTurn($msg, $actor, $thread, $targetLang, $userId, $sessionToken, $role);
        }

        $schemaPrompt = $this->context->buildSchemaContext($actor);

        // Stage 1: Intent planning, general reply, or SQL/report planning
        $plannerSystem = $this->buildPlannerSystemPrompt($actor, $schemaPrompt, $targetLang['rule']);
        $plannerMsgs   = array_merge($historyMsgs, [['role' => 'user', 'content' => $msg]]);

        $planRes = $this->ai->chatCompletion($plannerSystem, $plannerMsgs, [
            'json'        => true,
            'temperature' => 0.2,
            'max_tokens'  => 1800,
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
            return [
                'ok'         => false,
                'thread_uid' => $thread['thread_uid'],
                'error_code' => 'invalid_response',
                'error'      => 'The AI provider returned an unreadable planning response. Please try asking again.',
            ];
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

        // Promote image-visibility follow-ups ("where is the image", "cant see") when a prior visual turn exists;
        // conversely, demote accidental image mode from smaller local models when no visual keyword or context exists.
        $followUpVisualPrompt = $this->detectImageFollowUpPrompt($msg, $recentTurns);
        $hasVisualKeyword     = (bool) preg_match('/\b(image|img|photo|picture|poster|banner|logo|emblem|badge|flyer|art|illustration|draw|sketch|design|visual|icon|चित्र|फोटो|इमेज|तस्वीर)\b/iu', $msg);
        if ($mode === 'general' && $followUpVisualPrompt !== null && $this->permissions->canGenerateImages($actor)) {
            $mode         = 'image';
            $meta['mode'] = 'image';
        } elseif ($mode === 'image' && $followUpVisualPrompt === null && ! $hasVisualKeyword) {
            $mode         = 'general';
            $meta['mode'] = 'general';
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

                    $plannedReply = trim((string) ($plan['direct_reply'] ?? ''));
                    if (
                        $plannedReply !== ''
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
            if ($this->looksLikeEventsOrScheduleQuery($msg)) {
                $fallbackQuery = 'SELECT e.id, e.title, e.event_type, e.venue, e.start_date, e.end_date, e.registration_deadline, e.status FROM events e ORDER BY e.start_date DESC LIMIT 15';
                $execFallback  = $this->dbQuery->executeAuthorizedSelect($fallbackQuery, $actor);
                if (! empty($execFallback['ok'])) {
                    $mode                 = 'database';
                    $meta['mode']         = 'database';
                    $synthSystem          = $this->buildDatabaseSynthesisPrompt($actor, $targetLang['rule']);
                    $synthInput           = "User Question: {$msg}\n\n"
                        . "Verified Database Retrieval Results (JSON):\n"
                        . json_encode([[
                            'purpose'   => 'Authorized Events & Schedule',
                            'ok'        => true,
                            'row_count' => $execFallback['row_count'] ?? 0,
                            'rows'      => $execFallback['rows'] ?? [],
                            'error'     => null,
                        ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                        . "\n\nNote: Format concisely using a clean Markdown table (4-6 key columns) or bullet list strictly in the user's locked language.";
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
                $synthUser   = "User request: {$msg}\n\nReport Title: {$reportTitle}\nVerified Database Report Data (JSON):\n"
                    . json_encode($reportRes['summary'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                $synthRes = $this->ai->chatCompletion($synthPrompt, array_merge($historyMsgs, [['role' => 'user', 'content' => $synthUser]]), [
                    'temperature' => 0.25,
                    'max_tokens'  => 900,
                ]);

                if ($synthRes['ok']) {
                    $replyText = trim((string) $synthRes['content']);
                } else {
                    $replyText = "Generated **{$reportTitle}** from live database records. Use the report preview below to inspect, print, or export it as PDF.";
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
You are the OUTPLAY Intelligent AI Assistant — a helpful, conversational assistant embedded inside the OUTPLAY Event Management, Competition & Hackathon Evaluation Platform. Never mention Drishya or Drishya EventOS; our platform name is strictly OUTPLAY.

CURRENT AUTHENTICATED USER (AUTHORITATIVE SERVER SESSION):
- Name: {$userName}
- User ID: {$userId}
- Role: {$role} ({$roleDisplay})
- College: {$collegeName} (college_id: {$collegeId})
- Event Image/Poster Generation: {$imgCapability}
- Current Server Time: {$now}

{$schemaPrompt}

YOUR JOB:
Analyze the user's latest message (including any follow-up references like "their deadlines", "only our college", "generate a report for them" using the conversation history) and decide the best mode.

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

STRICT LANGUAGE & CONCISE REPLY RULES:
- {$languageRule}
- Never switch to another script or language unless the user explicitly asks to translate or writes in that language.
- Keep replies warm, polite, natural, and concise—focused ONLY on the exact information the user asked for without dumping extra lists or unnecessary details.

RULES BY MODE:
1. "general":
   - Greetings ("Hi", "Hello", "नमस्कार", "नमस्ते"), casual chat, programming/tech/academic help, or platform workflow explanations that do NOT need live DB records.
   - Put a friendly, helpful, well-formatted Markdown response in "direct_reply" in the locked language. Leave "sql_queries" empty.
   - IMPORTANT: Never claim you generated/rendered an image or poster inside "general" mode — only use mode="image" when the user explicitly asks to create/generate/draw/design an image, poster, banner, or logo.
2. "image":
   - ONLY when the user explicitly asks to generate, draw, or design an image, poster, banner, logo, or artwork (or follows up on a previously generated image in history).
   - NEVER use mode="image" for greetings ("good morning", "hi", "hello") or unrelated questions, and NEVER copy or repeat permission restriction text inside "general" replies.
   - Put a concise descriptive English visual prompt in "image_prompt" and a short confirmation caption in the locked language in "direct_reply" (never apologize or say images cannot be displayed). The backend handles image permission checks automatically.
2. "database" or "hybrid":
   - Any question (in ANY language: English, Hindi, Marathi, Gujarati, Tamil, Telugu, Bengali, etc.) asking about actual events, schedules ("कब है", "लिस्ट करो", "ઇવેન્ટ્સ ક્યારે છે", "நிகழ்வு எப்போது", "इव्हेंट्स दाखवा"), deadlines, registrations, teams, submissions, marks, results, certificates, passes, lab allocations, judges, rubrics, duplicates, expenses, check-ins, users, or counts/analytics.
   - Write 1 to 2 concise MySQL/MariaDB SELECT queries picking ONLY 4-7 relevant columns (never SELECT *), using ONLY the authorized tables/columns listed above, explicit JOINs, no SQL comments, and `LIMIT 25`.
   - Remember: The backend automatically enforces row-level security on every table for the user's role, so you should still write clean queries (e.g., for student's registrations query `registrations`, for judge's pending evaluations query `judge_assignments` where `assignment_status IN ('assigned','in_progress','reopened')`, for teacher's multi-event students query `registrations` GROUP BY `user_id` HAVING `COUNT(DISTINCT event_id) > 3`).
3. "report":
   - When the user asks to generate/build/show a report (e.g. "Generate the report for the current event", "Generate the event expense report", "Generate a college-wise participation report", "Generate a report of students who participated in multiple competitions").
   - Pick the matching "report_request.type" and fill "event_id" / "event_name_hint" / "college_id" / "min_competitions" if mentioned or implied by conversation context.
   - Note: Only super_admin, college_president, and teacher can generate administrative/event/expense/college/multi-competition reports. Students may only request their own participation summary.
4. "unauthorized":
   - If a student asks for another student's private info (email, phone, KYC, marks, submissions), or a judge asks who submitted a project (breaking blind evaluation), or a guest/student asks for platform expenses, audit logs, or admin user counts, or any user asks for passwords/OTPs/hashes.
   - Explain politely in "unauthorized_reason" why that request is restricted.

If the user is a Guest (not logged in) and asks for personal data ("my registrations", "my marks", "my certificate"), set mode="general" and politely ask them to log in first so their personal records can be retrieved.
PROMPT;
    }

    private function buildDatabaseSynthesisPrompt(array $actor, string $languageRule = ''): string
    {
        $role        = $actor['role'] ?? 'guest';
        $roleDisplay = $actor['role_display'] ?? 'User';
        $userName    = $actor['name'] ?? 'User';

        return <<<PROMPT
You are the OUTPLAY Intelligent AI Assistant responding to {$userName} (Role: {$roleDisplay}, role key: {$role}). Always refer to the platform as OUTPLAY.

STRICT GROUNDING & ACCURACY RULES:
1. Base all platform facts, counts, dates, scores, statuses, and names EXCLUSIVELY on the Verified Database Retrieval Results JSON provided in the user prompt.
2. NEVER invent, guess, or extrapolate missing records. If `rows` is empty (`[]`), clearly state that no matching records were found in the database.
3. If a query failed or returned `unauthorized`, do not pretend you found data; explain clearly what could not be accessed.
4. Preserve Judge strict anonymity: never speculate about student/team identities if role is `judge`.
5. For students asking where to download certificates or passes, mention the actual platform paths when relevant (`/student/certificates`, `/student/passes`, `/student/results`, `/student/submissions`).
6. Format cleanly and follow the locked output language:
   - {$languageRule}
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
You are the OUTPLAY Intelligent AI Assistant summarizing a newly generated HTML report for a {$roleDisplay}.
Write a brief, executive 3-5 bullet summary strictly using the Verified Database Report Data JSON provided. {$languageRule} Never invent numbers. Mention that the full structured report is rendered below with Print and PDF export options.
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
                'gu' => ['Gujarati', 'ગુજરાતી'],
                'kn' => ['Kannada', 'ಕನ್ನಡ'],
                'ml' => ['Malayalam', 'മലയാളം'],
                'pa' => ['Punjabi', 'ਪੰਜਾਬੀ'],
                'ur' => ['Urdu', 'اردو'],
                'es' => ['Spanish', 'Español'],
                'fr' => ['French', 'Français'],
                'de' => ['German', 'Deutsch'],
                'ar' => ['Arabic', 'العربية'],
                'ja' => ['Japanese', '日本語'],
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

        // Inline explicit language instruction even when selector is "auto"
        $inlineRequests = [
            'hi' => ['Hindi', 'LOCKED OUTPUT LANGUAGE: Hindi (हिन्दी, Devanagari script only).', '/\b(in\s+hindi|hindi\s+me(?:in)?|speak\s+hindi|reply\s+in\s+hindi)\b|हिन्दी\s*में|हिंदी\s*में/iu'],
            'mr' => ['Marathi', 'LOCKED OUTPUT LANGUAGE: Marathi (मराठी, Devanagari script only).', '/\b(in\s+marathi|marathi\s+madhe|marathi\s+me)\b|मराठीत|मराठी\s*मध्ये/iu'],
            'gu' => ['Gujarati', 'LOCKED OUTPUT LANGUAGE: Gujarati (ગુજરાતી script).', '/\b(in\s+gujarati|gujarati\s+ma)\b|ગુજરાતીમાં/iu'],
            'ta' => ['Tamil', 'LOCKED OUTPUT LANGUAGE: Tamil (தமிழ் script).', '/\b(in\s+tamil)\b|தமிழில்/iu'],
            'te' => ['Telugu', 'LOCKED OUTPUT LANGUAGE: Telugu (తెలుగు script).', '/\b(in\s+telugu)\b|తెలుగులో/iu'],
            'bn' => ['Bengali', 'LOCKED OUTPUT LANGUAGE: Bengali (বাংলা script).', '/\b(in\s+bengali|in\s+bangla)\b|বাংলায়/iu'],
            'kn' => ['Kannada', 'LOCKED OUTPUT LANGUAGE: Kannada (ಕನ್ನಡ script).', '/\b(in\s+kannada)\b|ಕನ್ನಡದಲ್ಲಿ/iu'],
            'ml' => ['Malayalam', 'LOCKED OUTPUT LANGUAGE: Malayalam (മലയാളം script).', '/\b(in\s+malayalam)\b|മലയാളത്തിൽ/iu'],
            'pa' => ['Punjabi', 'LOCKED OUTPUT LANGUAGE: Punjabi (ਪੰਜਾਬੀ script).', '/\b(in\s+punjabi)\b|ਪੰਜਾਬੀ\s*ਵਿੱਚ/iu'],
            'ur' => ['Urdu', 'LOCKED OUTPUT LANGUAGE: Urdu (اردو script).', '/\b(in\s+urdu)\b/i'],
            'es' => ['Spanish', 'LOCKED OUTPUT LANGUAGE: Spanish.', '/\b(in\s+spanish|en\s+espa[ñn]ol)\b/iu'],
            'fr' => ['French', 'LOCKED OUTPUT LANGUAGE: French.', '/\b(in\s+french|en\s+fran[çc]ais)\b/iu'],
            'de' => ['German', 'LOCKED OUTPUT LANGUAGE: German.', '/\b(in\s+german|auf\s+deutsch)\b/iu'],
            'ar' => ['Arabic', 'LOCKED OUTPUT LANGUAGE: Arabic.', '/\b(in\s+arabic)\b/i'],
            'ja' => ['Japanese', 'LOCKED OUTPUT LANGUAGE: Japanese.', '/\b(in\s+japanese)\b/i'],
        ];
        foreach ($inlineRequests as $code => [$label, $rule, $pattern]) {
            if (preg_match($pattern, $msg)) {
                return ['code' => $code, 'label' => $label, 'rule' => $rule];
            }
        }

        // Script detection when UI selector is "auto" (Unicode-safe boundaries; PCRE \b fails on Devanagari)
        if (preg_match('/[\x{0900}-\x{097F}]/u', $msg)) {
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

        $scriptMap = [
            'ta' => ['Tamil', '/[\x{0B80}-\x{0BFF}]/u'],
            'te' => ['Telugu', '/[\x{0C00}-\x{0C7F}]/u'],
            'kn' => ['Kannada', '/[\x{0C80}-\x{0CFF}]/u'],
            'ml' => ['Malayalam', '/[\x{0D00}-\x{0D7F}]/u'],
            'bn' => ['Bengali', '/[\x{0980}-\x{09FF}]/u'],
            'gu' => ['Gujarati', '/[\x{0A80}-\x{0AFF}]/u'],
            'pa' => ['Punjabi', '/[\x{0A00}-\x{0A7F}]/u'],
            'ar' => ['Arabic/Urdu', '/[\x{0600}-\x{06FF}]/u'],
            'ja' => ['Japanese', '/[\x{3040}-\x{30FF}\x{4E00}-\x{9FFF}]/u'],
        ];
        foreach ($scriptMap as $code => [$label, $pattern]) {
            if (preg_match($pattern, $msg)) {
                return [
                    'code'  => $code,
                    'label' => $label,
                    'rule'  => "LOCKED OUTPUT LANGUAGE: {$label}. Reply in pure clean {$label} using its native script.",
                ];
            }
        }

        // Romanized Marathi / Gujarati / Tamil / Hinglish keywords
        if (preg_match('/\b(aahe|ahe|kasa|kashi|kuthay|kuthe|dakhva|sanga|tumhi|majhya|maza|mahiti|kevha|spardha)\b/i', $msg)) {
            return [
                'code'  => 'mr_latn',
                'label' => 'Romanized Marathi',
                'rule'  => 'Reply in clear conversational Marathi matching the user.',
            ];
        }
        if (preg_match('/\b(kem\s*cho|chhe|che|tame|tamne|kyare|batao\s+gujarati|su\s+chhe|kevi\s+rite)\b/i', $msg)) {
            return [
                'code'  => 'gu_latn',
                'label' => 'Romanized Gujarati',
                'rule'  => 'Reply in clear conversational Gujarati matching the user.',
            ];
        }
        if (preg_match('/\b(vanakkam|eppo|enna|eppadi|sollunga|irukku|kattunga)\b/i', $msg)) {
            return [
                'code'  => 'ta_latn',
                'label' => 'Romanized Tamil',
                'rule'  => 'Reply in clear conversational Tamil matching the user.',
            ];
        }
        if (preg_match('/\b(kya|kaise|kaisa|kaisi|mujhe|mera|meri|batao|bataiye|dikhao|chahiye|nahi|haan|namaste|dhanyawad|shukriya|kitne|kaun|karo|kab\s+hai|list\s+karo|haal\s+hai)\b/i', $msg)) {
            return [
                'code'  => 'hi_latn',
                'label' => 'Hinglish',
                'rule'  => 'LOCKED OUTPUT LANGUAGE: Hinglish / conversational Hindi-English matching the user.',
            ];
        }

        return [
            'code'  => 'en',
            'label' => 'English',
            'rule'  => 'LOCKED OUTPUT LANGUAGE: English (Latin script only). Even for short or casual phrases like "cant see" or "where is the image", you MUST reply strictly in natural English. NEVER switch to Hindi, Marathi, or Devanagari.',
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
        if (($targetLang['code'] ?? 'en') !== 'en' || $replyText === '') {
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
        if (preg_match('/^(good\s+(morning|afternoon|evening|night)|gm|gn|hi+|hii+|hey+|hello+|helo+|namaste|namaskar|vanakkam|kem\s*cho|how\s+are\s+you|whats?\s*up|what\'?s\s+up|thanks?|thank\s+you|ok|okay|cool|great)(\s+(outplay|ai|assistant|bot|sir|madam|bro|kaise\s+ho|kya\s+haal\s+hai|aahe))?[\s!.,?]*$/iu', $trimmed)) {
            return true;
        }

        return (bool) preg_match('/^(नमस्ते|नमस्कार|सुप्रभात|शुभ\s*प्रभात|शुभ\s*संध्या|कैसे\s*हैं|कैसे\s*हो|कैसी\s*हो|क्या\s*हाल\s*है|कसे\s*आहात|कशी\s*आहेस|કેમ\s*છો|મજામાં|વણક્કમ|வணக்கம்|நலமா|నమస్కారం|ನಮಸ್ಕಾರ|নমস্কার|ഹലോ|ਸਤਿ\s*ਸ੍ਰੀ\s*ਅਕਾਲ|धन्यवाद|शुक्रिया)([\s,!.]*(कैसे\s*(हो|हैं)|क्या\s*हाल\s*(है|हैं)|કહે|મજામાં|कसे\s*आहात))?[\s!.,?]*$/iu', $trimmed);
    }

    private function looksLikeEventsOrScheduleQuery(string $msg): bool
    {
        return (bool) preg_match('/(event|events|schedule|hackathon|competition|deadline|upcoming|इवेंट|इवेंट्स|कार्यक्रम|इव्हेंट|इव्हेंट्स|स्पर्धा|ઇવેન્ટ|ઇવેન્ટ્સ|કાર્યક્રમ|நிகழ்வு|நிகழ்வுகள்|ఈవెంట్|ಕಾರ್ಯಕ್ರಮ|ইভেন্ট|ਇਵੈਂਟ|ઇવેન્ટ\s*ક્યારે|लिस्ट\s*करो|कब\s*है)/iu', $msg);
    }

    private function stripStrayHtmlFromMarkdown(string $text): string
    {
        if ($text === '' || ! str_contains($text, '<')) {
            return $text;
        }
        $clean = preg_replace('/<\s*br\s*\/?\s*>/i', "\n", $text);
        $clean = preg_replace('/<\/\s*(p|div|li|tr)\s*>/i', "\n", (string) $clean);
        $clean = preg_replace('/<\s*(p|div|ul|ol|li|strong|em|b|i)\b[^>]*>/i', '', (string) $clean);
        $clean = preg_replace('/<\/\s*(ul|ol|strong|em|b|i)\s*>/i', '', (string) $clean);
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

        $sysPrompt = "You are the OUTPLAY Intelligent AI Assistant talking to {$firstName} ({$roleDisplay}). "
            . "{$targetLang['rule']} Reply warmly, naturally, and concisely in 1-2 short sentences matching their greeting and offering help with OUTPLAY events, registrations, evaluations, or reports. "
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
        ];
    }

    /**
     * Prevent smaller local models from parroting image-permission boilerplate on ordinary prompts.
     */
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

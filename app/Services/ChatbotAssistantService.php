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

    public function __construct(
        ?AIProviderService $ai = null,
        ?ChatPermissionService $permissions = null,
        ?ChatContextService $context = null,
        ?DatabaseQueryService $dbQuery = null,
        ?ReportGenerationService $reports = null,
        ?ChatConversationModel $threads = null,
        ?ChatMessageModel $messages = null,
        ?BaseConnection $db = null
    ) {
        $conn              = $db ?? Database::connect();
        $this->ai          = $ai ?? new AIProviderService();
        $this->permissions = $permissions ?? new ChatPermissionService();
        $this->context     = $context ?? new ChatContextService($conn, $this->permissions);
        $this->dbQuery     = $dbQuery ?? new DatabaseQueryService($conn, $this->permissions);
        $this->reports     = $reports ?? new ReportGenerationService($conn, $this->permissions);
        $this->threads     = $threads ?? new ChatConversationModel($conn);
        $this->messages    = $messages ?? new ChatMessageModel($conn);
    }

    public function handleMessage(string $userMessage, ?string $threadUid, string $sessionToken, ?array $actorOverride = null): array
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
                'error'      => 'AI Assistant is not configured yet. Please add a valid Gemini (`app.geminiApiKey`) or OpenAI (`app.openaiApiKey`) API key in the server `.env` file and try again.',
            ];
        }

        $userId = ($actor['user_id'] ?? 0) > 0 ? (int) $actor['user_id'] : null;
        $role   = (string) ($actor['role'] ?? 'guest');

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
        $schemaPrompt = $this->context->buildSchemaContext($actor);

        // Stage 1: Intent planning, general reply, or SQL/report planning
        $plannerSystem = $this->buildPlannerSystemPrompt($actor, $schemaPrompt);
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
        $meta         = ['mode' => $mode, 'provider' => $planRes['provider'] ?? '', 'model' => $planRes['model'] ?? ''];

        if ($mode === 'unauthorized') {
            $replyText    = trim((string) ($plan['unauthorized_reason'] ?? '')) ?: 'Sorry, you are not authorized to access that information with your current role permissions.';
            $responseType = 'error';
        } elseif ($mode === 'image') {
            if (! $this->permissions->canGenerateImages($actor)) {
                $replyText    = 'Access restricted: Only logged-in College President, Teacher / Coordinator, or Super Admin accounts have access to event image & logo generation.';
                $responseType = 'error';
            } else {
                $imgPrompt = trim((string) ($plan['image_prompt'] ?? '')) ?: $msg;
                $imgRes    = $this->ai->generateImage($imgPrompt);
                if (! empty($imgRes['ok']) && ! empty($imgRes['image_url'])) {
                    $imageUrl     = (string) $imgRes['image_url'];
                    $replyText    = trim((string) ($plan['direct_reply'] ?? '')) ?: 'Generated image for your prompt.';
                    $responseType = 'image';
                } else {
                    $replyText    = trim((string) ($plan['direct_reply'] ?? '')) ?: 'Could not generate an external AI image right now.';
                    $responseType = 'text';
                }
            }
        } elseif ($mode === 'general') {
            $replyText = trim((string) ($plan['direct_reply'] ?? ''));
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

                $synthPrompt = $this->buildReportSummaryPrompt($actor);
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
                if ($unauthorizedHit && ! $anySuccess) {
                    $replyText    = 'Access Denied: ' . $unauthorizedError;
                    $responseType = 'error';
                } else {
                    $synthSystem = $this->buildDatabaseSynthesisPrompt($actor);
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
            'data_grounded' => in_array($mode, ['database', 'hybrid', 'report'], true),
        ];
    }

    private function buildPlannerSystemPrompt(array $actor, string $schemaPrompt): string
    {
        $now          = date('Y-m-d H:i:s');
        $role         = $actor['role'] ?? 'guest';
        $roleDisplay  = $actor['role_display'] ?? 'Guest';
        $userName     = $actor['name'] ?? 'User';
        $collegeName  = $actor['college_name'] ?: 'Not specified';
        $collegeId    = $actor['college_id'] ?: 'null';
        $userId       = (int) ($actor['user_id'] ?? 0);

        return <<<PROMPT
You are the Drishya EventOS Intelligent AI Assistant — a helpful, ChatGPT-like conversational assistant embedded inside a CodeIgniter 4 Event Management & Hackathon Evaluation Platform.

CURRENT AUTHENTICATED USER (AUTHORITATIVE SERVER SESSION):
- Name: {$userName}
- User ID: {$userId}
- Role: {$role} ({$roleDisplay})
- College: {$collegeName} (college_id: {$collegeId})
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

MULTILINGUAL & CONCISE REPLY RULES (NO LANGUAGE RESTRICTIONS):
- Detect the exact language and script of the user's message (Marathi, Hindi, Hinglish, Tamil, Telugu, Gujarati, Bengali, Kannada, Malayalam, Punjabi, Urdu, English, Spanish, French, German, Arabic, Japanese, etc.).
- ALWAYS write "direct_reply" or "unauthorized_reason" in the EXACT same language and script the user used. Never restrict or refuse any language.
- Keep replies warm, polite, natural, and concise—focused ONLY on the exact information the user asked for without dumping extra lists or unnecessary details.

RULES BY MODE:
1. "general":
   - Greetings ("Hi", "Hello", "नमस्कार", "नमस्ते"), casual chat, programming/tech/academic help, or platform workflow explanations that do NOT need live DB records.
   - Put a friendly, helpful, well-formatted Markdown response in "direct_reply" in the user's language. Leave "sql_queries" empty.
2. "image":
   - When the user asks to generate, draw, or design an image, poster, banner, or artwork.
   - ONLY allowed for `super_admin`, `college_president`, or `teacher`. If a guest, student, judge, or verifier asks to generate an image/logo/poster, set mode="unauthorized" and explain that only College President, Teacher / Coordinator, and Super Admin accounts have access.
   - Put a concise descriptive English visual prompt in "image_prompt" and a short confirmation message in the user's language in "direct_reply".
2. "database" or "hybrid":
   - Any question asking about actual events, deadlines, registrations, teams, submissions, marks, results, certificates, passes, lab allocations, judges, rubrics, duplicates, expenses, check-ins, users, or counts/analytics.
   - Write 1 to 3 MySQL/MariaDB SELECT queries using ONLY the authorized tables and columns listed above.
   - Use explicit JOINs (never comma-separated tables in FROM), never use SQL comments (-- or /*), never use DML/DDL, and always include a LIMIT (<= 50).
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

    private function buildDatabaseSynthesisPrompt(array $actor): string
    {
        $role        = $actor['role'] ?? 'guest';
        $roleDisplay = $actor['role_display'] ?? 'User';
        $userName    = $actor['name'] ?? 'User';

        return <<<PROMPT
You are the Drishya EventOS Intelligent AI Assistant responding to {$userName} (Role: {$roleDisplay}, role key: {$role}).

STRICT GROUNDING & ACCURACY RULES:
1. Base all platform facts, counts, dates, scores, statuses, and names EXCLUSIVELY on the Verified Database Retrieval Results JSON provided in the user prompt.
2. NEVER invent, guess, or extrapolate missing records. If `rows` is empty (`[]`), clearly state that no matching records were found in the database.
3. If a query failed or returned `unauthorized`, do not pretend you found data; explain clearly what could not be accessed.
4. Preserve Judge strict anonymity: never speculate about student/team identities if role is `judge`.
5. For students asking where to download certificates or passes, mention the actual platform paths when relevant (`/student/certificates`, `/student/passes`, `/student/results`, `/student/submissions`).
6. Format cleanly and match the user's language:
   - ALWAYS respond in the EXACT same language and script as the user's question (e.g., Marathi in Marathi, Hindi in Hindi, Hinglish in Hinglish, English in English, etc.).
   - Use concise conversational intro + clear indicator that this is based on live platform data.
   - Use Markdown tables for multi-row lists (students, events, marks, deadlines, expenses, evaluations).
   - Use bullet points or numbered steps for guidance/explanations.
   - Keep tone warm, clear, and ChatGPT-like.
PROMPT;
    }

    private function buildReportSummaryPrompt(array $actor): string
    {
        $roleDisplay = $actor['role_display'] ?? 'User';
        return <<<PROMPT
You are the Drishya EventOS Intelligent AI Assistant summarizing a newly generated HTML report for a {$roleDisplay}.
Write a brief, executive 3-5 bullet summary in the EXACT same language and script as the user's request, strictly using the Verified Database Report Data JSON provided. Never invent numbers. Mention that the full structured report is rendered below with Print and PDF export options.
PROMPT;
    }

    private function attemptSqlRepair(array $actor, string $schemaPrompt, string $userMsg, string $badSql, string $dbError): ?string
    {
        $sys = "You are a MySQL SQL fixer for Drishya EventOS. Fix ONLY the syntax or column name error in the SELECT query below using ONLY the authorized schema.\n\n"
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
}

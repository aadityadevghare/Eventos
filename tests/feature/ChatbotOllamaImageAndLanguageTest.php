<?php

namespace Tests\Feature;

use App\Models\ChatConversationModel;
use App\Models\ChatMessageModel;
use App\Services\AIProviderService;
use App\Services\ChatbotAssistantService;
use App\Services\ChatContextService;
use App\Services\ChatPermissionService;
use App\Services\DatabaseQueryService;
use App\Services\EventDesignService;
use App\Services\ReportGenerationService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Database;

/**
 * Verifies:
 * 1. Ollama local AI provider payload, response parsing, and offline/missing-model diagnostics.
 * 2. AIProviderService::generateImage() reading decoded $res['json'] for OpenAI and Gemini Imagen.
 * 3. Strict English language locking and Devanagari-leak guard on ASCII/short inputs like "cant see".
 * 4. EventDesignService + ChatbotAssistantService image generation, follow-up promotion, and DB history persistence.
 */
class ChatbotOllamaImageAndLanguageTest extends CIUnitTestCase
{
    /** @var array{threads: list<int>, messages: list<int>} */
    private array $cleanupIds = [
        'threads'  => [],
        'messages' => [],
    ];

    protected function tearDown(): void
    {
        try {
            $db = Database::connect('default');
            if ($this->cleanupIds['messages'] !== []) {
                $db->table('chatbot_conversations')->whereIn('id', $this->cleanupIds['messages'])->delete();
            }
            if ($this->cleanupIds['threads'] !== []) {
                $db->table('chatbot_threads')->whereIn('id', $this->cleanupIds['threads'])->delete();
            }
        } catch (\Throwable $e) {
        }

        $this->cleanupIds = ['threads' => [], 'messages' => []];
        parent::tearDown();
    }

    public function testOllamaChatCompletionSendsExpectedPayloadAndParsesReply(): void
    {
        $captured = [];
        $mockHttp = static function (string $url, string $body) use (&$captured): array {
            $captured = [
                'url'     => $url,
                'payload' => json_decode($body, true),
            ];
            return [
                'status' => 200,
                'error'  => '',
                'body'   => json_encode([
                    'model'   => 'llama3.2',
                    'message' => [
                        'role'    => 'assistant',
                        'content' => '{"mode":"general","direct_reply":"Hello from local Ollama!"}',
                    ],
                ]),
            ];
        };

        $ai = new AIProviderService([
            'provider'        => 'ollama',
            'ollama_base_url' => 'http://127.0.0.1:11434/',
            'ollama_model'    => 'llama3.2',
        ], $mockHttp);

        $this->assertTrue($ai->isConfigured());
        $status = $ai->getStatus();
        $this->assertSame('ollama', $status['provider']);
        $this->assertSame('llama3.2', $status['model']);

        $res = $ai->chatCompletion(
            'System instruction',
            [['role' => 'user', 'content' => 'hi']],
            ['json' => true, 'temperature' => 0.15, 'max_tokens' => 400]
        );

        $this->assertTrue($res['ok']);
        $this->assertSame('ollama', $res['provider']);
        $this->assertSame('llama3.2', $res['model']);
        $this->assertStringContainsString('Hello from local Ollama!', $res['content']);

        $this->assertSame('http://127.0.0.1:11434/api/chat', $captured['url']);
        $this->assertSame('llama3.2', $captured['payload']['model']);
        $this->assertFalse($captured['payload']['stream']);
        $this->assertSame('json', $captured['payload']['format']);
        $this->assertSame('system', $captured['payload']['messages'][0]['role']);
        $this->assertSame('user', $captured['payload']['messages'][1]['role']);
        $this->assertSame(400, $captured['payload']['options']['num_predict']);
    }

    public function testOllamaErrorStringHandlingAndOfflineGuidance(): void
    {
        // Ollama returns {"error": "..."} as a string rather than OpenAI's {"error":{"message": "..."}}
        $missingModelAi = new AIProviderService([
            'provider'        => 'ollama',
            'ollama_base_url' => 'http://127.0.0.1:11434',
            'ollama_model'    => 'llama3.2',
        ], static fn (): array => [
            'status' => 404,
            'error'  => '',
            'body'   => json_encode(['error' => "model 'llama3.2' not found"]),
        ]);

        $resMissing = $missingModelAi->chatCompletion('Sys', [['role' => 'user', 'content' => 'hi']]);
        $this->assertFalse($resMissing['ok']);
        $this->assertStringContainsString('ollama pull llama3.2', (string) ($resMissing['error'] ?? ''));

        $offlineAi = new AIProviderService([
            'provider'        => 'ollama',
            'ollama_base_url' => 'http://127.0.0.1:11434',
            'ollama_model'    => 'llama3.2',
        ], static fn (): array => [
            'status' => 0,
            'error'  => 'Connection refused',
            'body'   => '',
        ]);

        $resOffline = $offlineAi->chatCompletion('Sys', [['role' => 'user', 'content' => 'hi']]);
        $this->assertFalse($resOffline['ok']);
        $this->assertSame('network_error', $resOffline['error_code']);
        $this->assertStringContainsString('ollama serve', (string) ($resOffline['error'] ?? ''));
    }

    public function testGenerateImageReadsJsonFieldForOpenAiAndGemini(): void
    {
        $pngB64   = base64_encode('fake-png-binary');
        $openaiAi = new AIProviderService([
            'provider'   => 'openai',
            'openai_key' => 'sk-test-valid-openai-key',
            'gemini_key' => '',
        ], static fn (): array => [
            'status' => 200,
            'error'  => '',
            'body'   => json_encode(['data' => [['b64_json' => $pngB64]]]),
        ]);

        $resOpenai = $openaiAi->generateImage('coding hackathon poster');
        $this->assertTrue($resOpenai['ok']);
        $this->assertSame('openai', $resOpenai['provider']);
        $this->assertSame('data:image/png;base64,' . $pngB64, $resOpenai['image_url']);

        $gemAi = new AIProviderService([
            'provider'   => 'gemini',
            'gemini_key' => 'AIzaSyFakeGeminiKeyForUnitTesting123456',
            'openai_key' => '',
        ], static fn (): array => [
            'status' => 200,
            'error'  => '',
            'body'   => json_encode(['predictions' => [['bytesBase64Encoded' => $pngB64]]]),
        ]);

        $resGemini = $gemAi->generateImage('coding hackathon poster');
        $this->assertTrue($resGemini['ok']);
        $this->assertSame('gemini', $resGemini['provider']);
        $this->assertSame('data:image/png;base64,' . $pngB64, $resGemini['image_url']);
    }

    public function testEnglishInputLocksLanguageAndPreventsHindiDevanagariLeak(): void
    {
        $db           = Database::connect('default');
        $callNum      = 0;
        $plannerSys   = '';
        $ai           = new AIProviderService([
            'provider'        => 'ollama',
            'ollama_base_url' => 'http://127.0.0.1:11434',
            'ollama_model'    => 'llama3.2',
        ], static function (string $url, string $rawBody) use (&$callNum, &$plannerSys): array {
            $callNum++;
            $decoded = json_decode($rawBody, true);
            $sys     = (string) ($decoded['messages'][0]['content'] ?? '');
            if ($callNum === 1) {
                $plannerSys = $sys;
                return [
                    'status' => 200,
                    'error'  => '',
                    'body'   => json_encode([
                        'message' => [
                            'content' => json_encode([
                                'mode'         => 'general',
                                'direct_reply' => 'क्षमा करें, तकनीकी कारणों से जवाब हिंदी में आ गया।',
                            ], JSON_UNESCAPED_UNICODE),
                        ],
                    ]),
                ];
            }

            // Call 2 is enforceLockedLanguageOutput() rewriting leaked Indic script to English
            return [
                'status' => 200,
                'error'  => '',
                'body'   => json_encode([
                    'message' => [
                        'content' => 'I can help you in English right away. What would you like me to assist with?',
                    ],
                ]),
            ];
        });

        $assistant = $this->buildAssistant($ai, $db);
        $actor     = $this->presidentActor();
        $res       = $assistant->handleMessage('cant see', null, 'phpunit_lang_lock', $actor, 'auto');

        $this->trackCleanup($db, $res);

        $this->assertTrue($res['ok']);
        $this->assertStringContainsString('LOCKED OUTPUT LANGUAGE: English', $plannerSys);
        $this->assertSame(2, $callNum, 'Expected language guard rewrite call when Devanagari leaked on English input.');
        $this->assertDoesNotMatchRegularExpression('/[\x{0900}-\x{097F}]/u', (string) $res['reply']);
        $this->assertStringContainsString('English', (string) $res['reply']);
    }

    public function testImageRequestAndFollowUpAlwaysAttachRenderableImagesAndPersistInMeta(): void
    {
        $db      = Database::connect('default');
        $turnNum = 0;
        $ai      = new AIProviderService([
            'provider'        => 'ollama',
            'ollama_base_url' => 'http://127.0.0.1:11434',
            'ollama_model'    => 'llama3.2',
        ], static function (string $url) use (&$turnNum): array {
            $turnNum++;
            if ($turnNum !== 2) {
                return [
                    'status' => 200,
                    'error'  => '',
                    'body'   => json_encode([
                        'message' => [
                            'content' => json_encode([
                                'mode'         => 'image',
                                'image_prompt' => 'coding event poster neon cyberpunk',
                                'direct_reply' => 'Here is the poster generated for your coding event!',
                            ]),
                        ],
                    ]),
                ];
            }

            // Simulate LLM wrongly responding in general mode with apology on follow-up "where is the image"
            return [
                'status' => 200,
                'error'  => '',
                'body'   => json_encode([
                    'message' => [
                        'content' => json_encode([
                            'mode'         => 'general',
                            'direct_reply' => 'Sorry, I am unable to display the image right now.',
                        ]),
                    ],
                ]),
            ];
        });

        $assistant = $this->buildAssistant($ai, $db);
        $actor     = $this->presidentActor();

        // Turn 1: explicit image request
        $res1 = $assistant->handleMessage('generate the image for me for coding event', null, 'phpunit_img_test', $actor, 'auto');
        $this->trackCleanup($db, $res1);

        $this->assertTrue($res1['ok']);
        $this->assertSame('image', $res1['response_type']);
        $this->assertNotEmpty($res1['image_url']);
        $this->assertCount(3, $res1['images']);
        $this->assertStringContainsString('Event Poster', $res1['images'][0]['title']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $res1['images'][0]['url']);

        // Turn 2: follow-up complaint "where is the image" should be promoted to real artwork instead of text apology
        $res2 = $assistant->handleMessage('where is the image', $res1['thread_uid'], 'phpunit_img_test', $actor, 'en-IN');
        $this->trackCleanup($db, $res2);

        $this->assertTrue($res2['ok']);
        $this->assertSame('image', $res2['response_type']);
        $this->assertNotEmpty($res2['image_url']);
        $this->assertCount(3, $res2['images']);
        $this->assertStringNotContainsString('unable to display', strtolower((string) $res2['reply']));

        // Verify persisted meta_json restores images in thread history
        $msgRow = $db->table('chatbot_conversations')->where('id', (int) $res1['message_id'])->get()->getRowArray();
        $this->assertNotEmpty($msgRow);
        $meta = json_decode((string) ($msgRow['meta_json'] ?? ''), true);
        $this->assertIsArray($meta);
        $this->assertNotEmpty($meta['images']);
        $this->assertSame($res1['image_url'], $meta['image_url']);

        // Unauthorized role (student) must remain blocked
        $studentActor = [
            'logged_in'    => true,
            'user_id'      => 0,
            'role'         => 'student',
            'role_display' => 'Student / Participant',
            'name'         => 'Test Student',
            'email'        => 'student@example.test',
            'college_id'   => null,
            'college_name' => '',
            'permissions'  => [],
        ];
        $resDenied = $assistant->handleMessage('generate coding poster', null, 'phpunit_img_denied', $studentActor, 'en-IN');
        $this->trackCleanup($db, $resDenied);
        $this->assertSame('error', $resDenied['response_type']);
        $this->assertEmpty($resDenied['images']);
    }

    public function testGreetingInPollutedThreadNeverRepeatsFalsePermissionRefusal(): void
    {
        $db      = Database::connect('default');
        $threads = new ChatConversationModel($db);
        $msgs    = new ChatMessageModel($db);

        $thread = $threads->createThread(null, 'phpunit_greet_polluted', 'college_president', 'polluted chat');
        $this->cleanupIds['threads'][] = (int) $thread['id'];

        $msgId1 = $msgs->recordTurn([
            'thread_id'     => (int) $thread['id'],
            'user_id'       => null,
            'session_token' => 'phpunit_greet_polluted',
            'user_role'     => 'college_president',
            'user_message'  => 'where is the image',
            'bot_reply'     => 'Only College President, Teacher / Coordinator, and Super Admin accounts have access to generate images.',
            'response_type' => 'text',
            'created_at'    => date('Y-m-d H:i:s'),
        ]);
        $this->cleanupIds['messages'][] = $msgId1;

        // Verify ChatContextService excludes polluted refusal boilerplate from future prompt context
        $contextSvc = new ChatContextService($db, new ChatPermissionService());
        $formatted  = $contextSvc->formatHistoryMessages($msgs->getRecentContextTurns((int) $thread['id'], 8));
        $this->assertSame([], $formatted);

        // Even if model hallucinates repeating that refusal text on "good morning", assistant recovers cleanly
        $ai = new AIProviderService([
            'provider'        => 'ollama',
            'ollama_base_url' => 'http://127.0.0.1:11434',
            'ollama_model'    => 'llama3.2',
        ], static fn (): array => [
            'status' => 200,
            'error'  => '',
            'body'   => json_encode([
                'message' => [
                    'content' => 'Only College President, Teacher / Coordinator, and Super Admin accounts have access to generate images.',
                ],
            ]),
        ]);

        $assistant = $this->buildAssistant($ai, $db);
        $res       = $assistant->handleMessage('good morning', $thread['thread_uid'], 'phpunit_greet_polluted', $this->presidentActor(), 'auto');
        $this->trackCleanup($db, $res);

        $this->assertTrue($res['ok']);
        $this->assertSame('text', $res['response_type']);
        $this->assertStringNotContainsString('Only College President', (string) $res['reply']);
        $this->assertStringContainsString('Good morning', (string) $res['reply']);
    }

    public function testDeleteOwnedThreadRemovesMessagesAndRespectsOwnership(): void
    {
        $db      = Database::connect('default');
        $threads = new ChatConversationModel($db);
        $msgs    = new ChatMessageModel($db);

        $tA = $threads->createThread(null, 'phpunit_del_sess_a', 'student', 'Session A Chat');
        $tB = $threads->createThread(null, 'phpunit_del_sess_b', 'student', 'Session B Chat');
        $this->cleanupIds['threads'][] = (int) $tA['id'];
        $this->cleanupIds['threads'][] = (int) $tB['id'];

        $mA = $msgs->recordTurn([
            'thread_id'     => (int) $tA['id'],
            'user_id'       => null,
            'session_token' => 'phpunit_del_sess_a',
            'user_role'     => 'student',
            'user_message'  => 'hi',
            'bot_reply'     => 'Hello!',
            'response_type' => 'text',
        ]);
        $mB = $msgs->recordTurn([
            'thread_id'     => (int) $tB['id'],
            'user_id'       => null,
            'session_token' => 'phpunit_del_sess_b',
            'user_role'     => 'student',
            'user_message'  => 'hey',
            'bot_reply'     => 'Hey!',
            'response_type' => 'text',
        ]);
        $this->cleanupIds['messages'][] = $mA;
        $this->cleanupIds['messages'][] = $mB;

        // Session B cannot delete Session A's conversation
        $this->assertFalse($threads->deleteOwnedThread($tA['thread_uid'], null, 'phpunit_del_sess_b'));
        $this->assertNotNull($threads->find((int) $tA['id']));

        // Session A deletes its own thread + child messages while Session B remains untouched
        $this->assertTrue($threads->deleteOwnedThread($tA['thread_uid'], null, 'phpunit_del_sess_a'));
        $this->assertNull($threads->find((int) $tA['id']));
        $this->assertSame([], $msgs->getThreadMessages((int) $tA['id']));
        $this->assertNotNull($threads->find((int) $tB['id']));
    }

    public function testIndicGreetingsAndInlineLanguageLockWorkCorrectly(): void
    {
        $db           = Database::connect('default');
        $capturedSys  = [];
        $ai           = new AIProviderService([
            'provider'        => 'ollama',
            'ollama_base_url' => 'http://127.0.0.1:11434',
            'ollama_model'    => 'llama3.2',
        ], static function (string $url, string $rawBody) use (&$capturedSys): array {
            $decoded       = json_decode($rawBody, true);
            $capturedSys[] = (string) ($decoded['messages'][0]['content'] ?? '');
            return [
                'status' => 200,
                'error'  => '',
                'body'   => json_encode([
                    'message' => ['content' => 'नमस्ते! मैं बिल्कुल ठीक हूँ, आउटप्ले पर आपकी क्या सहायता कर सकता हूँ?'],
                ], JSON_UNESCAPED_UNICODE),
            ];
        });

        $assistant = $this->buildAssistant($ai, $db);
        $resHi     = $assistant->handleMessage('नमस्ते, कैसे हो?', null, 'phpunit_indic_greet', $this->presidentActor(), 'auto');
        $this->trackCleanup($db, $resHi);

        $this->assertTrue($resHi['ok']);
        $this->assertSame('text', $resHi['response_type']);
        $this->assertStringContainsString('LOCKED OUTPUT LANGUAGE: Hindi', $capturedSys[0]);
        $this->assertStringContainsString('नमस्ते', (string) $resHi['reply']);

        // Inline language request ("in hindi") must lock Hindi even when dropdown is "auto"
        $aiInline = new AIProviderService([
            'provider'        => 'ollama',
            'ollama_base_url' => 'http://127.0.0.1:11434',
            'ollama_model'    => 'llama3.2',
        ], static function (string $url, string $rawBody) use (&$capturedSys): array {
            $decoded       = json_decode($rawBody, true);
            $capturedSys[] = (string) ($decoded['messages'][0]['content'] ?? '');
            return [
                'status' => 200,
                'error'  => '',
                'body'   => json_encode([
                    'message' => [
                        'content' => json_encode([
                            'mode'         => 'general',
                            'direct_reply' => 'अभी प्लेटफॉर्म पर टेक इवेंट्स खुले हैं।',
                        ], JSON_UNESCAPED_UNICODE),
                    ],
                ], JSON_UNESCAPED_UNICODE),
            ];
        });

        $assistantInline = $this->buildAssistant($aiInline, $db);
        $resInline       = $assistantInline->handleMessage('help me register in hindi', null, 'phpunit_inline_lang', $this->presidentActor(), 'auto');
        $this->trackCleanup($db, $resInline);

        $this->assertTrue($resInline['ok']);
        $this->assertStringContainsString('LOCKED OUTPUT LANGUAGE: Hindi', end($capturedSys));
    }

    public function testNonEnglishScheduleFallbackGroundsOnDatabaseAndStripsHtml(): void
    {
        $db   = Database::connect('default');
        $call = 0;
        $ai   = new AIProviderService([
            'provider'        => 'ollama',
            'ollama_base_url' => 'http://127.0.0.1:11434',
            'ollama_model'    => 'llama3.2',
        ], static function () use (&$call): array {
            $call++;
            if ($call === 1) {
                // Simulate planner failing to emit SQL on Gujarati schedule question
                return [
                    'status' => 200,
                    'error'  => '',
                    'body'   => json_encode([
                        'message' => [
                            'content' => json_encode([
                                'mode'         => 'general',
                                'direct_reply' => '<p>આજે કોઈ ઇવેન્ટ છે.</p>',
                            ], JSON_UNESCAPED_UNICODE),
                        ],
                    ], JSON_UNESCAPED_UNICODE),
                ];
            }

            // Stage 2 synthesis from verified DB rows (includes stray <p> tags to test sanitizer)
            return [
                'status' => 200,
                'error'  => '',
                'body'   => json_encode([
                    'message' => [
                        'content' => "<p>OUTPLAY પર સક્રિય ઇવેન્ટ્સ:</p>\n| ઇવેન્ટ | સ્થળ |\n| --- | --- |\n| TechForge | TSEC |",
                    ],
                ], JSON_UNESCAPED_UNICODE),
            ];
        });

        $assistant = $this->buildAssistant($ai, $db);
        $res       = $assistant->handleMessage('ઇવેન્ટ્સ ક્યારે છે?', null, 'phpunit_gu_db', $this->presidentActor(), 'gu-IN');
        $this->trackCleanup($db, $res);

        $this->assertTrue($res['ok']);
        $this->assertTrue($res['data_grounded']);
        $this->assertSame('table', $res['response_type']);
        $this->assertStringNotContainsString('<p>', (string) $res['reply']);
        $this->assertStringContainsString('TechForge', (string) $res['reply']);
    }

    public function testMarathiAutoDetectionLocksMarathiPromptAndPreservesScript(): void
    {
        try {
            $db = Database::connect('default');
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $capturedSystem = '';
        $ai = new AIProviderService([
            'provider'        => 'ollama',
            'ollama_base_url' => 'http://127.0.0.1:11434',
            'ollama_model'    => 'llama3.2',
        ], static function (string $url, string $body) use (&$capturedSystem): array {
            $decoded        = json_decode($body, true);
            $capturedSystem = (string) ($decoded['messages'][0]['content'] ?? '');
            return [
                'status' => 200,
                'error'  => '',
                'body'   => json_encode([
                    'model'   => 'llama3.2',
                    'message' => [
                        'role'    => 'assistant',
                        'content' => json_encode([
                            'mode'         => 'general',
                            'direct_reply' => 'नमस्कार! मी तुमची मदत करायला तयार आहे.',
                        ], JSON_UNESCAPED_UNICODE),
                    ],
                ], JSON_UNESCAPED_UNICODE),
            ];
        });

        $assistant = $this->buildAssistant($ai, $db);
        $res       = $assistant->handleMessage('तुमच्या स्पर्धा बद्दल माहिती आहे का?', null, 'phpunit_mr_auto', $this->presidentActor(), 'auto');
        $this->trackCleanup($db, $res);

        $this->assertTrue($res['ok']);
        $this->assertStringContainsString('LOCKED OUTPUT LANGUAGE: Marathi', $capturedSystem);
        $this->assertStringContainsString('नमस्कार', (string) $res['reply']);
    }

    public function testRegionalGoogleLanguagesDetectionAndTtsMapping(): void
    {
        try {
            $db = Database::connect('default');
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $ai        = new AIProviderService(['provider' => 'gemini', 'gemini_key' => 'test-key']);
        $assistant = $this->buildAssistant($ai, $db);

        $resolveLang = new \ReflectionMethod($assistant, 'resolveTargetLanguage');
        $resolveLang->setAccessible(true);

        $langSamples = [
            'speak in gujrati'                      => 'gu',
            'gujrati me baat karo'                  => 'gu',
            'speak in hineglish'                    => 'hi_latn',
            'hineglish mai baat karo'               => 'hi_latn',
            'speak in maithli'                      => 'mai',
            'speak in bhojpuri'                     => 'bho',
            'speak in sanskrit'                     => 'sa',
            'speak in tulu'                         => 'tcy',
            'speak in rajasthani'                   => 'raj',
            'speak in swahili'                      => 'sw',
            'speak in daya language'                => 'en',
            'write python script'                   => 'en',
            'speak clearly please'                  => 'en',
            'pagal chuppp'                          => 'en',
            'talk in telgu'                         => 'te',
            'in marati'                             => 'mr',
            'मला स्पर्धांची माहिती सांगा'       => 'mr',
            'मुझे इवेंट्स के बारे में बताओ'       => 'hi',
            'मलाई प्रतियोगिताको जानकारी दिनुहोस्' => 'ne',
            'तुका कितें जाय सांगा'               => 'kok',
            'મારે સ્પર્ધા વિશે જાણવું છે'         => 'gu',
            'எனக்கு போட்டி விவரங்கள் வேண்டும்'    => 'ta',
            'నాకు పోటీ వివరాలు కావాలి'           => 'te',
            'ನನಗೆ ಸ್ಪರ್ಧೆಯ ಮಾಹಿತಿ ಬೇಕು'           => 'kn',
            'എനിക്ക് മത്സര വിവരങ്ങൾ വേണം'       => 'ml',
            'আমাকে প্রতিযোগিতার তথ্য দিন'         => 'bn',
            'মোক প্ৰতিযোগিতাৰ তথ্য দিয়ক'          => 'as',
            'ਮੈਨੂੰ ਮੁਕਾਬਲੇ ਦੀ ਜਾਣਕਾਰੀ ਦਿਓ'       => 'pa',
            'ମୋତେ ପ୍ରତିଯୋଗିତାର ତଥ୍ୟ ଦିଅନ୍ତୁ'      => 'or',
            'السلام علیکم مجھے مقابلے کی تفصیل بتائیں' => 'ur',
            '안녕하세요 경쟁 안내 부탁해요'            => 'ko',
            '你好，请告诉我比赛信息'                   => 'zh',
            'こんにちは、イベントを教えてください'       => 'ja',
        ];

        foreach ($langSamples as $input => $expectedCode) {
            $resolved = $resolveLang->invoke($assistant, $input, 'auto');
            $this->assertSame($expectedCode, $resolved['code'], "Failed detection for: {$input}");
        }

        $this->assertTrue($ai->isAudioTtsAvailable());

        $ttsResolve = new \ReflectionMethod($ai, 'resolveGoogleTtsLang');
        $ttsResolve->setAccessible(true);

        $this->assertSame('mr', $ttsResolve->invoke($ai, 'नमस्कार तुमची माहिती येथे आहे', 'mr-IN'));
        $this->assertSame('gu', $ttsResolve->invoke($ai, 'નમસ્તે માહિતી અહીં છે', 'auto'));
        $this->assertSame('ta', $ttsResolve->invoke($ai, 'வணக்கம் தகவல் இங்கே உள்ளது', 'auto'));
        $this->assertSame('te', $ttsResolve->invoke($ai, 'నమస్కారం వివరాలు ఇక్కడ ఉన్నాయి', 'auto'));
        $this->assertSame('kn', $ttsResolve->invoke($ai, 'ನಮಸ್ಕಾರ ಮಾಹಿತಿ ಇಲ್ಲಿದೆ', 'auto'));
        $this->assertSame('ml', $ttsResolve->invoke($ai, 'നമസ്കാരം വിവരങ്ങൾ ഇവിടെയുണ്ട്', 'auto'));
        $this->assertSame('bn', $ttsResolve->invoke($ai, 'নমস্কার তথ্য এখানে আছে', 'auto'));
        $this->assertSame('pa', $ttsResolve->invoke($ai, 'ਸਤ ਸ੍ਰੀ ਅਕਾਲ ਜਾਣਕਾਰੀ ਇੱਥੇ ਹੈ', 'auto'));
        $this->assertSame('zh-CN', $ttsResolve->invoke($ai, '你好', 'zh-CN'));
        $this->assertSame('ko', $ttsResolve->invoke($ai, '안녕하세요', 'auto'));
        $this->assertSame('en-in', $ttsResolve->invoke($ai, 'Hello welcome to OUTPLAY', 'en-IN'));
    }

    public function testGujaratiStickyLockDoesNotBreakOnSingleNoiseTokenAndHinglishSwitchStaysClean(): void
    {
        try {
            $db = Database::connect('default');
            $db->initialize();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MySQL unavailable: ' . $e->getMessage());
            return;
        }

        $prompts = [];
        $turn    = 0;
        $ai      = new AIProviderService([
            'provider'        => 'ollama',
            'ollama_base_url' => 'http://127.0.0.1:11434',
            'ollama_model'    => 'llama3.2',
        ], static function (string $url, string $body) use (&$prompts, &$turn): array {
            $turn++;
            $decoded   = json_decode($body, true);
            $prompts[] = (string) ($decoded['messages'][0]['content'] ?? '');

            $reply = match ($turn) {
                1       => 'નમસ્તે! હું તમારી શું મદદ કરી શકું?',
                2       => 'હા, હું ગુજરાતીમાં જ વાત કરી રહી છું.',
                default => 'Haan bilkul! Ab hum Hinglish mein baat kar rahe hain.',
            };

            return [
                'status' => 200,
                'error'  => '',
                'body'   => json_encode([
                    'model'   => 'llama3.2',
                    'message' => ['role' => 'assistant', 'content' => $reply],
                ], JSON_UNESCAPED_UNICODE),
            ];
        });

        $assistant = $this->buildAssistant($ai, $db);

        $r1 = $assistant->handleMessage('speak in gujrati', null, 'phpunit_gu_hing', $this->presidentActor(), 'auto');
        $this->trackCleanup($db, $r1);
        $this->assertTrue($r1['ok']);
        $this->assertSame('gu', $r1['lang']);
        $this->assertTrue($r1['explicit_lang']);

        // Single ambiguous overlap word "koi" should NOT break the explicit Gujarati thread lock
        $r2 = $assistant->handleMessage('Or something camera show mari koi', (string) $r1['thread_uid'], 'phpunit_gu_hing', $this->presidentActor(), 'auto');
        $this->trackCleanup($db, $r2);
        $this->assertTrue($r2['ok']);
        $this->assertSame('gu', $r2['lang']);
        $this->assertStringContainsString('LOCKED OUTPUT LANGUAGE: Gujarati', $prompts[1] ?? '');

        // Explicit Hinglish request cleanly switches out of Gujarati with pure Hinglish prompt rules
        $r3 = $assistant->handleMessage('ab hinglish me baat karo yaar', (string) $r1['thread_uid'], 'phpunit_gu_hing', $this->presidentActor(), 'auto');
        $this->trackCleanup($db, $r3);
        $this->assertTrue($r3['ok']);
        $this->assertSame('hi_latn', $r3['lang']);
        $this->assertStringNotContainsString('Gujarati (ગુજરાતી', $prompts[2] ?? '');
    }

    private function buildAssistant(AIProviderService $ai, $db): ChatbotAssistantService
    {
        $perm    = new ChatPermissionService();
        $context = new ChatContextService($db, $perm);
        $dbQuery = new DatabaseQueryService($db, $perm);
        $reports = new ReportGenerationService($db, $perm);
        $threads = new ChatConversationModel($db);
        $msgs    = new ChatMessageModel($db);
        $designs = new EventDesignService(false);

        return new ChatbotAssistantService($ai, $perm, $context, $dbQuery, $reports, $threads, $msgs, $db, $designs);
    }

    /**
     * @return array<string, mixed>
     */
    private function presidentActor(): array
    {
        return [
            'logged_in'    => true,
            'user_id'      => 0,
            'role'         => 'college_president',
            'role_display' => 'College President',
            'name'         => 'Test President',
            'email'        => 'president@example.test',
            'college_id'   => null,
            'college_name' => 'Test Engineering College',
            'permissions'  => [],
        ];
    }

    private function trackCleanup($db, array $res): void
    {
        if (! empty($res['message_id'])) {
            $this->cleanupIds['messages'][] = (int) $res['message_id'];
        }
        if (! empty($res['thread_uid'])) {
            $row = $db->table('chatbot_threads')->select('id')->where('thread_uid', $res['thread_uid'])->get()->getRowArray();
            if (! empty($row['id']) && ! in_array((int) $row['id'], $this->cleanupIds['threads'], true)) {
                $this->cleanupIds['threads'][] = (int) $row['id'];
            }
        }
    }
}

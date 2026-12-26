<?php

namespace App\Services;

/**
 * Isolated server-side LLM provider integration supporting Google Gemini API
 * and OpenAI / OpenAI-compatible APIs via PHP cURL.
 * Never exposes credentials to client code or fabricates responses on failure.
 */
class AIProviderService
{
    private string $provider;
    private string $geminiKey;
    private string $geminiModel;
    private bool $geminiModelPinned;
    private string $openaiKey;
    private string $openaiModel;
    private string $ollamaUrl;
    private string $ollamaModel;
    private string $aiBaseUrl;
    private int $timeoutSeconds;
    /** @var callable|null */
    private $httpTransport;
    /** @var array<string, string>|null */
    private ?array $dotEnvCache = null;
    /** @var array<string, string>|null */
    private ?array $dbSettingsCache = null;
    private ?string $lastWorkingGeminiModel = null;
    private ?bool $ollamaAvailableCache = null;
    private ?string $resolvedOllamaModel = null;
    private string $ollamaActiveUrl = '';

    public function __construct(array $config = [], ?callable $httpTransport = null)
    {
        $appCfg = function_exists('config') ? config('App') : null;

        $this->provider = strtolower(trim((string) (
            $config['provider']
            ?? $this->readEnv(['app.aiProvider', 'app_aiProvider', 'AI_PROVIDER'], (string) ($appCfg->aiProvider ?? 'auto'))
        )));

        $rawGeminiKey = (string) (
            $config['gemini_key']
            ?? $this->readEnv(
                ['app.geminiApiKey', 'app_geminiApiKey', 'GEMINI_API_KEY', 'GOOGLE_API_KEY'],
                (string) ($appCfg->geminiApiKey ?? '')
            )
        );
        $this->geminiKey = $this->sanitizeApiKey($rawGeminiKey);

        $configuredGeminiModel   = (string) ($config['gemini_model'] ?? $this->readEnv(['app.geminiModel', 'app_geminiModel', 'GEMINI_MODEL'], ''));
        $this->geminiModelPinned = trim($configuredGeminiModel) !== '';
        $this->geminiModel       = trim($configuredGeminiModel) !== ''
            ? trim($configuredGeminiModel)
            : ((string) ($appCfg->geminiModel ?? 'gemini-3.5-flash-lite'));

        $rawOpenaiKey = (string) (
            $config['openai_key']
            ?? $this->readEnv(
                ['app.openaiApiKey', 'app_openaiApiKey', 'OPENAI_API_KEY'],
                (string) ($appCfg->openaiApiKey ?? '')
            )
        );
        $this->openaiKey = $this->sanitizeApiKey($rawOpenaiKey);

        $this->openaiModel = trim((string) (
            $config['openai_model']
            ?? $this->readEnv(['app.openaiModel', 'app_openaiModel', 'OPENAI_MODEL'], (string) ($appCfg->openaiModel ?? 'gpt-4o-mini'))
        ));
        $this->aiBaseUrl = rtrim(trim((string) (
            $config['base_url']
            ?? $this->readEnv(['app.aiBaseUrl', 'app_aiBaseUrl', 'OPENAI_BASE_URL'], (string) ($appCfg->aiBaseUrl ?? 'https://api.openai.com/v1'))
        )), '/');

        $rawOllamaUrl = trim((string) (
            $config['ollama_url']
            ?? $this->readEnv(['app.ollamaUrl', 'app_ollamaUrl', 'OLLAMA_BASE_URL', 'OLLAMA_HOST'], (string) ($appCfg->ollamaUrl ?? ''))
        ));
        if ($rawOllamaUrl === '' && preg_match('#^https?://(127\.0\.0\.1|localhost):11434(/v1)?$#i', $this->aiBaseUrl)) {
            $rawOllamaUrl = preg_replace('#/v1$#i', '', $this->aiBaseUrl) ?? $this->aiBaseUrl;
        }
        $ollamaUrl = rtrim($rawOllamaUrl !== '' ? $rawOllamaUrl : 'http://127.0.0.1:11434', '/');
        if ($ollamaUrl !== '' && !preg_match('#^https?://#i', $ollamaUrl)) {
            $ollamaUrl = 'http://' . $ollamaUrl;
        }
        $this->ollamaUrl = $ollamaUrl;

        $this->ollamaModel = trim((string) (
            $config['ollama_model']
            ?? $this->readEnv(['app.ollamaModel', 'app_ollamaModel', 'OLLAMA_MODEL'], (string) ($appCfg->ollamaModel ?? ''))
        ));

        $this->timeoutSeconds = max(5, (int) ($config['timeout'] ?? $this->readEnv(['app.aiTimeout', 'app_aiTimeout', 'AI_TIMEOUT'], '30')));
        $this->httpTransport  = $httpTransport;
    }

    public function isConfigured(): bool
    {
        return $this->resolveActiveProvider() !== null;
    }

    public function getStatus(): array
    {
        $active = $this->resolveActiveProvider();
        $model  = '';
        if ($active === 'gemini') {
            $model = $this->geminiModel;
        } elseif ($active === 'openai') {
            $model = $this->openaiModel;
        } elseif ($active === 'ollama') {
            $model = $this->resolveOllamaModel();
        }

        return [
            'configured' => $active !== null,
            'provider'   => $active ?? 'none',
            'model'      => $model,
        ];
    }

    /**
     * Execute a chat completion request against the configured LLM provider.
     *
     * @param string $systemPrompt
     * @param array<int, array{role: string, content: string}> $messages
     * @param array{json?: bool, temperature?: float, max_tokens?: int} $options
     * @return array{ok: bool, content?: string, provider?: string, model?: string, error_code?: string, error?: string}
     */
    public function chatCompletion(string $systemPrompt, array $messages, array $options = []): array
    {
        $active = $this->resolveActiveProvider();
        if ($active === null) {
            return [
                'ok'         => false,
                'error_code' => 'missing_key',
                'error'      => 'AI Assistant is not configured yet. Please add a valid Gemini (`app.geminiApiKey`), OpenAI (`app.openaiApiKey`), or run local Ollama (`app.aiProvider = ollama`) in `.env`.',
            ];
        }

        if ($active === 'ollama') {
            return $this->callOllama($systemPrompt, $messages, $options);
        }

        if ($active === 'gemini') {
            $res = $this->callGemini($systemPrompt, $messages, $options);
            if (
                empty($res['ok'])
                && $this->provider === 'auto'
                && in_array($res['error_code'] ?? '', ['provider_unavailable', 'rate_limited', 'network_error'], true)
            ) {
                if ($this->openaiKey !== '') {
                    return $this->callOpenAI($systemPrompt, $messages, $options);
                }
                if ($this->httpTransport === null && $this->isOllamaReachable()) {
                    return $this->callOllama($systemPrompt, $messages, $options);
                }
            }

            return $res;
        }

        return $this->callOpenAI($systemPrompt, $messages, $options);
    }

    /**
     * Parse JSON from a model reply, tolerating optional markdown code fences.
     */
    public function extractJson(string $rawText): ?array
    {
        $trimmed = trim($rawText);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/is', $trimmed, $m)) {
            $trimmed = trim($m[1]);
        }

        $decoded = json_decode($trimmed, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        $firstBrace = strpos($trimmed, '{');
        $lastBrace  = strrpos($trimmed, '}');
        if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
            $slice   = substr($trimmed, $firstBrace, $lastBrace - $firstBrace + 1);
            $decoded = json_decode($slice, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    private function resolveActiveProvider(): ?string
    {
        if ($this->provider === 'gemini') {
            return $this->geminiKey !== '' ? 'gemini' : null;
        }

        if ($this->provider === 'openai') {
            if ($this->openaiKey !== '' || $this->isLocalUrl($this->aiBaseUrl)) {
                return 'openai';
            }

            return null;
        }

        if ($this->provider === 'ollama') {
            return 'ollama';
        }

        if ($this->geminiKey !== '') {
            return 'gemini';
        }
        if ($this->openaiKey !== '') {
            return 'openai';
        }
        if ($this->ollamaModel !== '') {
            return 'ollama';
        }
        if ($this->httpTransport === null && $this->isOllamaReachable()) {
            return 'ollama';
        }

        return null;
    }

    private function isLocalUrl(string $url): bool
    {
        return (bool) preg_match('#^https?://(127\.0\.0\.1|localhost)(:\d+)?(/|$)#i', trim($url));
    }

    /**
     * @return list<string>
     */
    private function getOllamaCandidateUrls(): array
    {
        $urls = [];
        if ($this->ollamaActiveUrl !== '') {
            $urls[] = $this->ollamaActiveUrl;
        }
        if ($this->ollamaUrl !== '') {
            $urls[] = $this->ollamaUrl;
        }
        if ($this->ollamaUrl === 'http://127.0.0.1:11434') {
            $urls[] = 'http://localhost:11434';
        } elseif ($this->ollamaUrl === 'http://localhost:11434') {
            $urls[] = 'http://127.0.0.1:11434';
        }

        return array_values(array_unique(array_filter($urls)));
    }

    private function isOllamaReachable(): bool
    {
        if ($this->ollamaAvailableCache !== null) {
            return $this->ollamaAvailableCache;
        }

        if ($this->fetchOllamaModels() !== []) {
            $this->ollamaAvailableCache = true;
            return true;
        }

        foreach ($this->getOllamaCandidateUrls() as $base) {
            $res = $this->httpGetJson($base . '/api/version', 1);
            if (!empty($res['ok'])) {
                $this->ollamaActiveUrl      = $base;
                $this->ollamaAvailableCache = true;
                return true;
            }
        }

        $this->ollamaAvailableCache = false;
        return false;
    }

    /**
     * @return list<string>
     */
    private function fetchOllamaModels(): array
    {
        foreach ($this->getOllamaCandidateUrls() as $base) {
            $res = $this->httpGetJson($base . '/api/tags', 2);
            if (!empty($res['ok']) && is_array($res['json']['models'] ?? null)) {
                $this->ollamaActiveUrl = $base;
                $names                 = [];
                foreach ($res['json']['models'] as $entry) {
                    $name = trim((string) ($entry['name'] ?? $entry['model'] ?? ''));
                    if ($name !== '') {
                        $names[] = $name;
                    }
                }
                if ($names !== []) {
                    return $names;
                }
            }
        }

        return [];
    }

    private function resolveOllamaModel(): string
    {
        if ($this->ollamaModel !== '') {
            return $this->ollamaModel;
        }

        if ($this->resolvedOllamaModel !== null && $this->resolvedOllamaModel !== '') {
            return $this->resolvedOllamaModel;
        }

        $installed = $this->fetchOllamaModels();
        foreach ($installed as $name) {
            if (!preg_match('/embed|nomic|minilm/i', $name)) {
                $this->resolvedOllamaModel = $name;
                return $name;
            }
        }
        if ($installed !== []) {
            $this->resolvedOllamaModel = $installed[0];
            return $installed[0];
        }

        return '';
    }

    private function callOllama(string $systemPrompt, array $messages, array $options = []): array
    {
        $model = $this->resolveOllamaModel();
        if ($model === '') {
            return [
                'ok'         => false,
                'error_code' => 'provider_unavailable',
                'error'      => 'Ollama is enabled, but no local model was found. Run `ollama pull llama3.2` on your machine or set `app.ollamaModel` in `.env`.',
            ];
        }

        $ollamaMessages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];
        foreach ($messages as $m) {
            $role    = ($m['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $content = trim((string) ($m['content'] ?? ''));
            if ($content === '') {
                continue;
            }
            $ollamaMessages[] = ['role' => $role, 'content' => $content];
        }

        $buildPayload = static function (string $targetModel) use ($ollamaMessages, $options): array {
            $payload = [
                'model'    => $targetModel,
                'messages' => $ollamaMessages,
                'stream'   => false,
                'options'  => [
                    'temperature' => (float) ($options['temperature'] ?? 0.25),
                    'num_predict' => (int) ($options['max_tokens'] ?? 1000),
                ],
            ];
            if (!empty($options['json'])) {
                $payload['format'] = 'json';
            }
            return $payload;
        };

        $lastRes = [
            'ok'         => false,
            'error_code' => 'network_error',
            'error'      => 'Unable to reach local Ollama at ' . $this->ollamaUrl . '. Please make sure `ollama serve` is running.',
        ];

        foreach ($this->getOllamaCandidateUrls() as $base) {
            $res     = $this->httpPostJson($base . '/api/chat', $buildPayload($model), []);
            $lastRes = $res;

            if (empty($res['ok']) && ($res['error_code'] ?? '') === 'provider_unavailable' && $this->httpTransport === null) {
                // Retry once with another locally installed model if configured model isn't pulled
                $installed = $this->fetchOllamaModels();
                foreach ($installed as $fallbackModel) {
                    if ($fallbackModel !== $model && !preg_match('/embed|nomic|minilm/i', $fallbackModel)) {
                        $retry = $this->httpPostJson($base . '/api/chat', $buildPayload($fallbackModel), []);
                        if (!empty($retry['ok'])) {
                            $model                     = $fallbackModel;
                            $this->resolvedOllamaModel = $fallbackModel;
                            $res                       = $retry;
                            break;
                        }
                    }
                }
            }

            if (!empty($res['ok'])) {
                $this->ollamaActiveUrl = $base;
                $body                  = $res['json'] ?? [];
                $text                  = trim((string) ($body['message']['content'] ?? $body['response'] ?? ''));
                $text                  = trim((string) (preg_replace('/<think>[\s\S]*?<\/think>/i', '', $text) ?? $text));
                if ($text === '') {
                    return [
                        'ok'         => false,
                        'error_code' => 'invalid_response',
                        'error'      => 'Ollama returned an empty completion. Please try again.',
                    ];
                }

                return [
                    'ok'       => true,
                    'content'  => $text,
                    'provider' => 'ollama',
                    'model'    => $model,
                ];
            }

            if (($res['error_code'] ?? '') !== 'network_error') {
                return $res;
            }
        }

        return $lastRes;
    }

    private function httpGetJson(string $url, int $timeout = 2): array
    {
        if ($this->httpTransport !== null) {
            $transportResult = ($this->httpTransport)($url, '', ['Accept: application/json'], $timeout);
            $status          = (int) ($transportResult['status'] ?? 0);
            $rawBody         = (string) ($transportResult['body'] ?? '');
            $err             = (string) ($transportResult['error'] ?? '');
            if ($err !== '' || $status < 200 || $status >= 300) {
                return ['ok' => false, 'status' => $status, 'json' => []];
            }
            $decoded = json_decode($rawBody, true);
            return ['ok' => is_array($decoded), 'status' => $status, 'json' => is_array($decoded) ? $decoded : []];
        }

        if (!function_exists('curl_init')) {
            return ['ok' => false, 'status' => 0, 'json' => []];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPGET           => true,
            CURLOPT_HTTPHEADER        => ['Accept: application/json'],
            CURLOPT_RETURNTRANSFER    => true,
            CURLOPT_CONNECTTIMEOUT_MS => 450,
            CURLOPT_TIMEOUT           => max(1, $timeout),
            CURLOPT_SSL_VERIFYPEER    => !$this->isLocalUrl($url),
        ]);

        $raw     = curl_exec($ch);
        $status  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $curlErr !== '' || $status < 200 || $status >= 300) {
            return ['ok' => false, 'status' => $status, 'json' => []];
        }

        $decoded = json_decode((string) $raw, true);
        return ['ok' => is_array($decoded), 'status' => $status, 'json' => is_array($decoded) ? $decoded : []];
    }

    private function callGemini(string $systemPrompt, array $messages, array $options): array
    {
        $contents = [];
        foreach ($messages as $m) {
            $role = ($m['role'] ?? 'user') === 'assistant' ? 'model' : 'user';
            $text = trim((string) ($m['content'] ?? ''));
            if ($text !== '') {
                $contents[] = [
                    'role'  => $role,
                    'parts' => [['text' => $text]],
                ];
            }
        }

        if ($contents === []) {
            $contents[] = ['role' => 'user', 'parts' => [['text' => 'Hello']]];
        }

        $genConfig = [
            'temperature'     => (float) ($options['temperature'] ?? 0.3),
            'maxOutputTokens' => (int) ($options['max_tokens'] ?? 2048),
        ];
        if (! empty($options['json'])) {
            $genConfig['responseMimeType'] = 'application/json';
        }
        $genConfigMinimal = $genConfig;
        $genConfigMinimal['thinkingConfig'] = ['thinkingLevel' => 'MINIMAL'];

        $modelsToTry = array_values(array_unique(array_filter([
            $this->lastWorkingGeminiModel,
            $this->geminiModel,
            'gemini-3.1-flash-lite',
            'gemini-3.5-flash-lite',
            'gemini-3.1-flash-lite-preview',
            'gemini-flash-lite-latest',
        ], static fn (?string $m): bool => is_string($m) && $m !== '')));

        $lastRes = null;
        $usedModel = $this->geminiModel;

        foreach ($modelsToTry as $modelName) {
            $usedModel = $modelName;
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
                . rawurlencode($modelName)
                . ':generateContent?key=' . urlencode($this->geminiKey);

            $useMinimalThinking = str_contains($modelName, 'gemini-3') || str_contains($modelName, 'flash-lite');
            $payload = [
                'systemInstruction' => [
                    'parts' => [['text' => $systemPrompt]],
                ],
                'contents'         => $contents,
                'generationConfig' => $useMinimalThinking ? $genConfigMinimal : $genConfig,
            ];

            $res = $this->httpPostJson($url, $payload, []);
            if (empty($res['ok']) && $useMinimalThinking && (int) ($res['http_status'] ?? 0) === 400) {
                $payload['generationConfig'] = $genConfig;
                $res = $this->httpPostJson($url, $payload, []);
            }
            $lastRes = $res;

            if ($res['ok']) {
                $this->lastWorkingGeminiModel = $modelName;
                break;
            }

            // Retry with the next healthy Gemini model if this model is missing, rate-limited, timed out, or unavailable
            $status = (int) ($res['http_status'] ?? 0);
            $errCode = (string) ($res['error_code'] ?? '');
            if ($errCode !== 'network_error' && ! in_array($status, [404, 429, 500, 502, 503, 504], true)) {
                return $res;
            }
        }

        if (! is_array($lastRes) || ! $lastRes['ok']) {
            return $lastRes ?? [
                'ok'         => false,
                'error_code' => 'provider_error',
                'error'      => 'Gemini API request failed.',
            ];
        }

        $body = $lastRes['json'];
        if (isset($body['error'])) {
            return $this->mapHttpError((int) ($lastRes['status'] ?? 502), (string) ($body['error']['message'] ?? 'Gemini API error'), 'Gemini');
        }

        $text  = '';
        $parts = $body['candidates'][0]['content']['parts'] ?? [];
        if (is_array($parts)) {
            foreach ($parts as $part) {
                if (isset($part['text'])) {
                    $text .= (string) $part['text'];
                }
            }
        }

        if (trim($text) === '') {
            $blockReason = $body['promptFeedback']['blockReason'] ?? ($body['candidates'][0]['finishReason'] ?? '');
            return [
                'ok'         => false,
                'error_code' => 'invalid_response',
                'error'      => 'The AI provider returned an empty response' . ($blockReason ? ' (' . $blockReason . ')' : '') . '. Please rephrase your request.',
            ];
        }

        return [
            'ok'       => true,
            'content'  => trim($text),
            'provider' => 'gemini',
            'model'    => $usedModel,
        ];
    }

    private function callOpenAI(string $systemPrompt, array $messages, array $options): array
    {
        $chatMessages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];
        foreach ($messages as $m) {
            $role = in_array($m['role'] ?? 'user', ['user', 'assistant', 'system'], true) ? $m['role'] : 'user';
            $text = trim((string) ($m['content'] ?? ''));
            if ($text !== '') {
                $chatMessages[] = ['role' => $role, 'content' => $text];
            }
        }

        $payload = [
            'model'       => $this->openaiModel,
            'messages'    => $chatMessages,
            'temperature' => (float) ($options['temperature'] ?? 0.3),
            'max_tokens'  => (int) ($options['max_tokens'] ?? 2048),
        ];
        if (! empty($options['json'])) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        $url     = $this->aiBaseUrl . '/chat/completions';
        $headers = $this->openaiKey !== '' ? ['Authorization: Bearer ' . $this->openaiKey] : [];

        $res = $this->httpPostJson($url, $payload, $headers);
        if (! $res['ok']) {
            return $res;
        }

        $body = $res['json'];
        if (isset($body['error'])) {
            return $this->mapHttpError((int) ($res['status'] ?? 502), (string) ($body['error']['message'] ?? 'OpenAI API error'), 'OpenAI');
        }

        $text = (string) ($body['choices'][0]['message']['content'] ?? '');
        if (trim($text) === '') {
            return [
                'ok'         => false,
                'error_code' => 'invalid_response',
                'error'      => 'The AI provider returned an invalid or empty completion.',
            ];
        }

        return [
            'ok'       => true,
            'content'  => trim($text),
            'provider' => 'openai',
            'model'    => $this->openaiModel,
        ];
    }

    private function httpPostJson(string $url, array $payload, array $extraHeaders): array
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            return [
                'ok'         => false,
                'error_code' => 'invalid_request',
                'error'      => 'Failed to encode AI request payload.',
            ];
        }

        $headers = array_merge(['Content-Type: application/json', 'Accept: application/json'], $extraHeaders);

        if ($this->httpTransport !== null) {
            $transportResult = ($this->httpTransport)($url, $encoded, $headers, $this->timeoutSeconds);
            $status          = (int) ($transportResult['status'] ?? 0);
            $rawBody         = (string) ($transportResult['body'] ?? '');
            $err             = (string) ($transportResult['error'] ?? '');

            if ($err !== '' || $status === 0) {
                return [
                    'ok'         => false,
                    'error_code' => 'network_error',
                    'error'      => 'Unable to reach the AI provider (' . ($err ?: 'connection failed') . '). Please check your internet connection and try again.',
                ];
            }

            $decoded = json_decode($rawBody, true);
            if ($status >= 400) {
                $msg = is_array($decoded) ? (string) ($decoded['error']['message'] ?? $rawBody) : $rawBody;
                return $this->mapHttpError($status, $msg, 'AI');
            }
            if (! is_array($decoded)) {
                return [
                    'ok'         => false,
                    'error_code' => 'invalid_response',
                    'error'      => 'The AI provider returned a non-JSON response.',
                ];
            }

            return ['ok' => true, 'status' => $status, 'json' => $decoded];
        }

        if (! function_exists('curl_init')) {
            return [
                'ok'         => false,
                'error_code' => 'provider_error',
                'error'      => 'PHP cURL extension is required to contact the AI provider.',
            ];
        }

        $isLocalHttp = $this->isLocalUrl($url);
        $ch          = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $encoded,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $isLocalHttp ? max(35, $this->timeoutSeconds) : min(8, $this->timeoutSeconds),
            CURLOPT_CONNECTTIMEOUT => $isLocalHttp ? 5 : 4,
            CURLOPT_SSL_VERIFYPEER => !$isLocalHttp,
        ]);

        $rawBody = curl_exec($ch);
        $curlErr = curl_error($ch);
        $status  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($rawBody === false || $curlErr !== '') {
            return [
                'ok'         => false,
                'error_code' => 'network_error',
                'error'      => 'Unable to connect to the AI provider (' . ($curlErr ?: 'network timeout') . '). Please verify internet connectivity and try again.',
            ];
        }

        $decoded = json_decode((string) $rawBody, true);
        if ($status >= 400) {
            $msg = is_array($decoded) ? (string) ($decoded['error']['message'] ?? $rawBody) : (string) $rawBody;
            return $this->mapHttpError($status, $msg, 'AI');
        }

        if (! is_array($decoded)) {
            return [
                'ok'         => false,
                'error_code' => 'invalid_response',
                'error'      => 'Received an unexpected non-JSON response from the AI provider.',
            ];
        }

        return ['ok' => true, 'status' => $status, 'json' => $decoded];
    }

    private function mapHttpError(int $status, string $message, string $label): array
    {
        $cleanMsg = mb_strimwidth(trim(strip_tags($message)), 0, 220, '...');

        if ($status === 429) {
            return [
                'ok'          => false,
                'http_status' => $status,
                'error_code'  => 'rate_limited',
                'error'       => "{$label} API rate limit or quota exceeded. Please wait a moment and try again.",
            ];
        }
        if ($status === 401 || $status === 403) {
            return [
                'ok'          => false,
                'http_status' => $status,
                'error_code'  => 'invalid_key',
                'error'       => "{$label} API authentication failed ({$status}). Please verify the API key in the server .env configuration.",
            ];
        }
        if ($status >= 500) {
            return [
                'ok'          => false,
                'http_status' => $status,
                'error_code'  => 'provider_unavailable',
                'error'       => "The {$label} service is temporarily unavailable (HTTP {$status}). Please try again shortly.",
            ];
        }

        return [
            'ok'          => false,
            'http_status' => $status,
            'error_code'  => 'provider_error',
            'error'       => "{$label} API request failed (HTTP {$status}): {$cleanMsg}",
        ];
    }

    private function sanitizeApiKey(string $raw): string
    {
        $val = trim($raw, " \t\n\r\0\x0B'\"");
        if ($val === '') {
            return '';
        }

        $lower = strtolower($val);
        foreach (['your_gemini_api_key', 'your-gemini-api-key', 'your_openai_api_key', 'your-openai-api-key', 'your_api_key', 'changeme', 'null', 'false', 'empty'] as $placeholder) {
            if ($lower === $placeholder) {
                return '';
            }
        }

        return $val;
    }

    private function readEnv(array $keys, string $default = ''): string
    {
        foreach ($keys as $key) {
            $candidates = [
                function_exists('env') ? env($key) : null,
                $_ENV[$key] ?? null,
                $_SERVER[$key] ?? null,
                getenv($key),
            ];

            foreach ($candidates as $val) {
                if ($val !== null && $val !== false && is_scalar($val)) {
                    $s = trim((string) $val, " \t\n\r\0\x0B'\"");
                    if ($s !== '') {
                        return $s;
                    }
                }
            }
        }

        // Direct .env file fallback if runtime did not populate environment globals
        $dotEnvVars = $this->loadRootDotEnvFallback();
        foreach ($keys as $key) {
            if (isset($dotEnvVars[$key]) && trim($dotEnvVars[$key]) !== '') {
                return trim($dotEnvVars[$key]);
            }
        }

        // Database system_settings fallback (configured via Super Admin -> Platform Settings)
        $dbMap    = $this->loadDbSettingsFallback();
        $keyToCol = [
            'app.aiProvider'   => 'ai_provider',
            'app_aiProvider'   => 'ai_provider',
            'AI_PROVIDER'      => 'ai_provider',
            'app.geminiApiKey' => 'gemini_api_key',
            'app_geminiApiKey' => 'gemini_api_key',
            'GEMINI_API_KEY'   => 'gemini_api_key',
            'GOOGLE_API_KEY'   => 'gemini_api_key',
            'app.geminiModel'  => 'gemini_model',
            'app_geminiModel'  => 'gemini_model',
            'GEMINI_MODEL'     => 'gemini_model',
            'app.openaiApiKey' => 'openai_api_key',
            'app_openaiApiKey' => 'openai_api_key',
            'OPENAI_API_KEY'   => 'openai_api_key',
            'app.openaiModel'  => 'openai_model',
            'app_openaiModel'  => 'openai_model',
            'OPENAI_MODEL'     => 'openai_model',
            'app.aiBaseUrl'    => 'ai_base_url',
            'app_aiBaseUrl'    => 'ai_base_url',
            'OPENAI_BASE_URL'  => 'ai_base_url',
            'app.ollamaUrl'    => 'ollama_url',
            'app_ollamaUrl'    => 'ollama_url',
            'OLLAMA_BASE_URL'  => 'ollama_url',
            'OLLAMA_HOST'      => 'ollama_url',
            'app.ollamaModel'  => 'ollama_model',
            'app_ollamaModel'  => 'ollama_model',
            'OLLAMA_MODEL'     => 'ollama_model',
        ];
        foreach ($keys as $key) {
            $dbKey = $keyToCol[$key] ?? null;
            if ($dbKey !== null && isset($dbMap[$dbKey]) && trim($dbMap[$dbKey]) !== '') {
                return trim($dbMap[$dbKey]);
            }
        }

        return $default;
    }

    /**
     * @return array<string, string>
     */
    private function loadDbSettingsFallback(): array
    {
        if ($this->dbSettingsCache !== null) {
            return $this->dbSettingsCache;
        }

        $this->dbSettingsCache = [];
        try {
            $db = \Config\Database::connect();
            if (! $db->tableExists('system_settings')) {
                return $this->dbSettingsCache;
            }
            $rows = $db->table('system_settings')
                ->whereIn('setting_key', ['ai_provider', 'gemini_api_key', 'gemini_model', 'openai_api_key'])
                ->get()
                ->getResultArray();
            foreach ($rows as $row) {
                $this->dbSettingsCache[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
            }
        } catch (\Throwable $e) {
        }

        return $this->dbSettingsCache;
    }

    /**
     * @return array<string, string>
     */
    private function loadRootDotEnvFallback(): array
    {
        if ($this->dotEnvCache !== null) {
            return $this->dotEnvCache;
        }

        $this->dotEnvCache = [];
        $envPath           = defined('ROOTPATH') ? rtrim(ROOTPATH, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '.env' : dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . '.env';

        if (! is_file($envPath) || ! is_readable($envPath)) {
            return $this->dotEnvCache;
        }

        $lines = @file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (! is_array($lines)) {
            return $this->dotEnvCache;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || ! str_contains($trimmed, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $trimmed, 2);
            $k = trim($k, " \t'\"");
            $v = trim($v, " \t\r\n'\"");
            if ($k !== '') {
                $this->dotEnvCache[$k] = $v;
            }
        }

        return $this->dotEnvCache;
    }

    /**
     * Generate an image using the configured OpenAI or Gemini Imagen provider.
     *
     * @return array{ok: bool, image_url?: string, provider?: string, error_code?: string, error?: string}
     */
    public function generateImage(string $prompt): array
    {
        $cleanPrompt = trim($prompt);
        if ($cleanPrompt === '') {
            return ['ok' => false, 'error_code' => 'empty_prompt', 'error' => 'Image prompt is empty.'];
        }

        if ($this->openaiKey !== '') {
            $url     = $this->aiBaseUrl . '/images/generations';
            $payload = [
                'model'  => 'dall-e-3',
                'prompt' => $cleanPrompt,
                'n'      => 1,
                'size'   => '1024x1024',
                'response_format' => 'b64_json',
            ];
            $res = $this->httpPostJson($url, $payload, [
                'Authorization: Bearer ' . $this->openaiKey,
            ]);
            if (! empty($res['ok'])) {
                $decoded = json_decode((string) ($res['raw_body'] ?? ''), true);
                $b64     = $decoded['data'][0]['b64_json'] ?? '';
                if ($b64 !== '') {
                    return ['ok' => true, 'image_url' => 'data:image/png;base64,' . $b64, 'provider' => 'openai'];
                }
                $remoteUrl = $decoded['data'][0]['url'] ?? '';
                if ($remoteUrl !== '') {
                    return ['ok' => true, 'image_url' => $remoteUrl, 'provider' => 'openai'];
                }
            }
        }

        if ($this->geminiKey !== '') {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/imagen-3.0-generate-002:predict?key='
                . urlencode($this->geminiKey);
            $payload = [
                'instances'  => [['prompt' => $cleanPrompt]],
                'parameters' => ['sampleCount' => 1, 'aspectRatio' => '16:9'],
            ];
            $res = $this->httpPostJson($url, $payload, []);
            if (! empty($res['ok'])) {
                $decoded = json_decode((string) ($res['raw_body'] ?? ''), true);
                $b64     = $decoded['predictions'][0]['bytesBase64Encoded'] ?? '';
                if ($b64 !== '') {
                    return ['ok' => true, 'image_url' => 'data:image/png;base64,' . $b64, 'provider' => 'gemini'];
                }
            }
        }

        return [
            'ok'         => false,
            'error_code' => $this->isConfigured() ? 'image_unavailable' : 'missing_key',
            'error'      => 'External image generation model is unavailable.',
        ];
    }

    /**
     * Synthesize natural human speech (MP3) via official OpenAI TTS (`nova` warm female voice)
     * when `app.openaiApiKey` is configured.
     *
     * @return array{ok: bool, audio_base64?: string, mime?: string}
     */
    public function synthesizeSpeech(string $text): array
    {
        $clean = trim(mb_substr($text, 0, 1200));
        if ($clean === '' || $this->openaiKey === '') {
            return ['ok' => false];
        }

        $url     = $this->aiBaseUrl . '/audio/speech';
        $payload = [
            'model'           => 'tts-1',
            'voice'           => 'nova',
            'input'           => $clean,
            'speed'           => 0.96,
            'response_format' => 'mp3',
        ];

        if ($this->httpTransport !== null) {
            return ['ok' => false];
        }

        if (! function_exists('curl_init')) {
            return ['ok' => false];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->openaiKey,
            ],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        $raw    = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($status >= 200 && $status < 300 && is_string($raw) && strlen($raw) > 256) {
            return [
                'ok'           => true,
                'audio_base64' => base64_encode($raw),
                'mime'         => 'audio/mpeg',
            ];
        }

        return ['ok' => false];
    }
}

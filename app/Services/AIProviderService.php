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
    private string $aiBaseUrl;
    private string $ollamaBaseUrl;
    private string $ollamaModel;
    private int $timeoutSeconds;
    /** @var callable|null */
    private $httpTransport;
    /** @var array<string, string>|null */
    private ?array $dotEnvCache = null;
    /** @var array<string, string>|null */
    private ?array $dbSettingsCache = null;
    private ?string $lastWorkingGeminiModel = null;
    private ?bool $ollamaReachableCache = null;
    private ?string $resolvedOllamaModel = null;

    public function __construct(array $config = [], ?callable $httpTransport = null)
    {
        $appCfg = function_exists('config') ? config('App') : null;

        $explicitConfigProvider = isset($config['provider']);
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
        $rawOllamaBaseUrl = trim((string) (
            $config['ollama_base_url']
            ?? $config['ollama_url']
            ?? $this->readEnv(
                ['app.ollamaBaseUrl', 'app_ollamaBaseUrl', 'app.ollamaUrl', 'app_ollamaUrl', 'OLLAMA_BASE_URL', 'OLLAMA_HOST'],
                (string) ($appCfg->ollamaBaseUrl ?? $appCfg->ollamaUrl ?? 'http://127.0.0.1:11434')
            )
        ));
        $this->ollamaBaseUrl = rtrim($rawOllamaBaseUrl !== '' ? $rawOllamaBaseUrl : 'http://127.0.0.1:11434', '/');
        $rawOllamaModel = trim((string) (
            $config['ollama_model']
            ?? $this->readEnv(['app.ollamaModel', 'app_ollamaModel', 'OLLAMA_MODEL'], (string) ($appCfg->ollamaModel ?? 'gemma3:4b'))
        ));
        $this->ollamaModel    = $rawOllamaModel !== '' ? $rawOllamaModel : 'gemma3:4b';
        $this->timeoutSeconds = max(5, (int) ($config['timeout'] ?? $this->readEnv(['app.aiTimeout', 'app_aiTimeout', 'AI_TIMEOUT'], '30')));
        $this->httpTransport  = $httpTransport;

        // If runtime config (not explicit test $config) defaulted DB ai_provider to gemini/openai without a key, allow auto fallback to local Ollama
        if (
            ! $explicitConfigProvider
            && (($this->provider === 'gemini' && $this->geminiKey === '') || ($this->provider === 'openai' && $this->openaiKey === ''))
        ) {
            $this->provider = 'auto';
        }
    }

    public function isConfigured(): bool
    {
        return $this->resolveActiveProvider() !== null;
    }

    public function hasHttpTransport(): bool
    {
        return $this->httpTransport !== null;
    }

    public function getStatus(): array
    {
        $active = $this->resolveActiveProvider();
        $model  = match ($active) {
            'gemini' => $this->geminiModel,
            'openai' => $this->openaiModel,
            'ollama' => $this->resolveOllamaModelForLiveUse(),
            default  => '',
        };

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
                'error'      => 'AI Assistant is not configured yet. Please add a valid Gemini (`app.geminiApiKey`), OpenAI (`app.openaiApiKey`), or local Ollama server configuration in Super Admin -> Platform Settings or `.env`, then try again.',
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
                if ($this->isOllamaReachable()) {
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
        if ($this->provider === 'ollama') {
            return $this->ollamaBaseUrl !== '' ? 'ollama' : null;
        }

        if ($this->provider === 'gemini') {
            return $this->geminiKey !== '' ? 'gemini' : null;
        }

        if ($this->provider === 'openai') {
            return $this->openaiKey !== '' ? 'openai' : null;
        }

        if ($this->geminiKey !== '') {
            return 'gemini';
        }
        if ($this->openaiKey !== '') {
            return 'openai';
        }
        if ($this->isOllamaReachable()) {
            return 'ollama';
        }

        return null;
    }

    /**
     * Check quickly whether a local Ollama daemon is listening on the configured host/port.
     */
    private function isOllamaReachable(): bool
    {
        if ($this->ollamaReachableCache !== null) {
            return $this->ollamaReachableCache;
        }

        if ($this->ollamaBaseUrl === '') {
            return $this->ollamaReachableCache = false;
        }

        $parts = parse_url($this->ollamaBaseUrl);
        $host  = (string) ($parts['host'] ?? '');
        if ($host === '') {
            return $this->ollamaReachableCache = false;
        }
        $port = (int) ($parts['port'] ?? (($parts['scheme'] ?? 'http') === 'https' ? 443 : 11434));

        $sock = @fsockopen($host, $port, $errno, $errstr, 0.25);
        if (is_resource($sock)) {
            fclose($sock);
            return $this->ollamaReachableCache = true;
        }

        return $this->ollamaReachableCache = false;
    }

    private function resolveOllamaModelForLiveUse(): string
    {
        if ($this->resolvedOllamaModel !== null && $this->resolvedOllamaModel !== '') {
            return $this->resolvedOllamaModel;
        }
        if ($this->httpTransport !== null) {
            return $this->ollamaModel;
        }

        $installed = $this->fetchInstalledOllamaModels();
        if ($installed !== []) {
            if (in_array($this->ollamaModel, $installed, true)) {
                return $this->resolvedOllamaModel = $this->ollamaModel;
            }
            return $this->resolvedOllamaModel = $installed[0];
        }

        return $this->ollamaModel;
    }

    /**
     * @return list<string>
     */
    private function fetchInstalledOllamaModels(): array
    {
        if ($this->ollamaBaseUrl === '' || ! function_exists('curl_init')) {
            return [];
        }

        $ch = curl_init($this->ollamaBaseUrl . '/api/tags');
        curl_setopt_array($ch, [
            CURLOPT_HTTPGET           => true,
            CURLOPT_HTTPHEADER        => ['Accept: application/json'],
            CURLOPT_RETURNTRANSFER    => true,
            CURLOPT_CONNECTTIMEOUT_MS => 400,
            CURLOPT_TIMEOUT           => 2,
        ]);
        $raw    = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false || $status < 200 || $status >= 300) {
            return [];
        }

        $decoded = json_decode((string) $raw, true);
        if (! is_array($decoded['models'] ?? null)) {
            return [];
        }

        $models = [];
        foreach ($decoded['models'] as $entry) {
            $name = trim((string) ($entry['name'] ?? $entry['model'] ?? ''));
            if ($name !== '' && ! preg_match('/embed|nomic|minilm/i', $name)) {
                $models[] = $name;
            }
        }

        return array_values(array_unique($models));
    }

    /**
     * Execute chat completion against a local or self-hosted Ollama /api/chat endpoint.
     */
    private function callOllama(string $systemPrompt, array $messages, array $options): array
    {
        $formatted = [];
        if (trim($systemPrompt) !== '') {
            $formatted[] = ['role' => 'system', 'content' => $systemPrompt];
        }
        foreach ($messages as $m) {
            $role = ($m['role'] ?? 'user') === 'assistant' ? 'assistant' : 'user';
            $text = trim((string) ($m['content'] ?? ''));
            if ($text !== '') {
                $formatted[] = ['role' => $role, 'content' => $text];
            }
        }

        $activeModel = $this->httpTransport === null ? $this->resolveOllamaModelForLiveUse() : $this->ollamaModel;
        $buildPayload = static function (string $modelName) use ($formatted, $options): array {
            $payload = [
                'model'      => $modelName,
                'messages'   => $formatted,
                'stream'     => false,
                'keep_alive' => '30m',
                'options'    => [
                    // Fixed num_ctx across all turns prevents Ollama from reloading the model KV cache (~40s CPU penalty)
                    'num_ctx'        => 2048,
                    'temperature'    => $options['temperature'] ?? 0.35,
                    'repeat_penalty' => 1.12,
                    'num_predict'    => ! empty($options['max_tokens']) ? min(600, (int) $options['max_tokens']) : 320,
                ],
            ];
            if (! empty($options['json'])) {
                $payload['format'] = 'json';
            }
            return $payload;
        };

        $url = $this->ollamaBaseUrl . '/api/chat';
        $res = $this->httpPostJson($url, $buildPayload($activeModel), [], max(75, $this->timeoutSeconds));

        if (
            empty($res['ok'])
            && $this->httpTransport === null
            && stripos((string) ($res['error'] ?? ''), 'not found') !== false
        ) {
            foreach ($this->fetchInstalledOllamaModels() as $altModel) {
                if ($altModel !== $activeModel) {
                    $retry = $this->httpPostJson($url, $buildPayload($altModel), [], max(75, $this->timeoutSeconds));
                    if (! empty($retry['ok'])) {
                        $activeModel               = $altModel;
                        $this->resolvedOllamaModel = $altModel;
                        $res                       = $retry;
                        break;
                    }
                }
            }
        }

        if (empty($res['ok'])) {
            $errCode = (string) ($res['error_code'] ?? '');
            $errText = (string) ($res['error'] ?? '');
            if ($errCode === 'network_error') {
                if (stripos($errText, 'timed out') !== false || stripos($errText, 'timeout') !== false) {
                    $res['error_code'] = 'provider_unavailable';
                    $res['error']      = 'Local Ollama model `' . $activeModel . '` timed out while preparing the response. Please send your message again now that the model is warm in memory.';
                } else {
                    $res['error'] = 'Local Ollama server is not reachable at ' . $this->ollamaBaseUrl
                        . '. Install and start Ollama (`ollama serve` and `ollama pull ' . $activeModel
                        . '`), or switch AI Provider to Gemini in Super Admin -> Platform Settings.';
                }
            } elseif (stripos($errText, 'not found') !== false) {
                $res['error'] = 'Ollama model `' . $activeModel . '` is not pulled locally yet. Run `ollama pull '
                    . $activeModel . '` and try again.';
            }
            return $res;
        }

        $body = $res['json'];
        $text = (string) ($body['message']['content'] ?? ($body['response'] ?? ''));
        $text = trim((string) (preg_replace('/<think>[\s\S]*?<\/think>/i', '', $text) ?? $text));
        if ($text === '') {
            return [
                'ok'         => false,
                'error_code' => 'invalid_response',
                'error'      => 'The local Ollama model returned an empty response.',
            ];
        }

        return [
            'ok'       => true,
            'content'  => $text,
            'provider' => 'ollama',
            'model'    => (string) ($body['model'] ?? $activeModel),
        ];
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

            $res = $this->httpPostJson($url, $payload, [], 8);
            if (empty($res['ok']) && $useMinimalThinking && (int) ($res['http_status'] ?? 0) === 400) {
                $payload['generationConfig'] = $genConfig;
                $res = $this->httpPostJson($url, $payload, [], 8);
            }
            $lastRes = $res;

            if ($res['ok']) {
                $this->lastWorkingGeminiModel = $modelName;
                break;
            }

            // Retry only on transient provider HTTP statuses (missing model, rate limit, or 5xx);
            // stop immediately on hard network/DNS failure so the user does not wait through 5 timeouts
            $status  = (int) ($res['http_status'] ?? 0);
            $errCode = (string) ($res['error_code'] ?? '');
            if ($errCode === 'network_error' || ! in_array($status, [404, 429, 500, 502, 503, 504], true)) {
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
        $headers = [
            'Authorization: Bearer ' . $this->openaiKey,
        ];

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

    private function httpPostJson(string $url, array $payload, array $extraHeaders, ?int $timeoutOverride = null): array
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
        $timeout = $timeoutOverride ?? max(20, $this->timeoutSeconds);

        if ($this->httpTransport !== null) {
            $transportResult = ($this->httpTransport)($url, $encoded, $headers, $timeout);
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
                $errField = is_array($decoded) ? ($decoded['error'] ?? null) : null;
                $msg      = is_array($errField)
                    ? (string) ($errField['message'] ?? $rawBody)
                    : (is_string($errField) && $errField !== '' ? $errField : $rawBody);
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

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST              => true,
            CURLOPT_POSTFIELDS        => $encoded,
            CURLOPT_HTTPHEADER        => $headers,
            CURLOPT_RETURNTRANSFER    => true,
            CURLOPT_TIMEOUT           => $timeout,
            CURLOPT_CONNECTTIMEOUT    => 5,
            CURLOPT_SSL_VERIFYPEER    => true,
            CURLOPT_IPRESOLVE         => CURL_IPRESOLVE_V4,
            CURLOPT_DNS_CACHE_TIMEOUT => 0,
        ]);

        $rawBody = curl_exec($ch);
        $curlErr = curl_error($ch);
        $status  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        // Fallback if a long-lived PHP server process has a stale macOS/XAMPP DNS resolver fd
        if (($rawBody === false || $curlErr !== '') && (stripos($curlErr, 'resolve') !== false || stripos((string) $curlErr, 'name lookup') !== false)) {
            $parts = parse_url($url);
            $host  = $parts['host'] ?? '';
            if ($host !== '') {
                $ip = '';
                $recs = @dns_get_record($host, DNS_A);
                if (is_array($recs) && ! empty($recs[0]['ip'])) {
                    $ip = (string) $recs[0]['ip'];
                } else {
                    $resolved = @gethostbyname($host);
                    if ($resolved !== $host && filter_var($resolved, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                        $ip = $resolved;
                    }
                }
                if ($ip !== '') {
                    $port = (int) ($parts['port'] ?? (($parts['scheme'] ?? 'https') === 'https' ? 443 : 80));
                    $ch2  = curl_init($url);
                    curl_setopt_array($ch2, [
                        CURLOPT_POST           => true,
                        CURLOPT_POSTFIELDS     => $encoded,
                        CURLOPT_HTTPHEADER     => $headers,
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_TIMEOUT        => $timeout,
                        CURLOPT_CONNECTTIMEOUT => 5,
                        CURLOPT_SSL_VERIFYPEER => true,
                        CURLOPT_RESOLVE        => ["{$host}:{$port}:{$ip}"],
                    ]);
                    $rawBody = curl_exec($ch2);
                    $curlErr = curl_error($ch2);
                    $status  = (int) curl_getinfo($ch2, CURLINFO_HTTP_CODE);
                    curl_close($ch2);
                }
            }
        }

        if ($rawBody === false || $curlErr !== '') {
            return [
                'ok'         => false,
                'error_code' => 'network_error',
                'error'      => 'Unable to connect to the AI provider (' . ($curlErr ?: 'network timeout') . '). Please verify internet connectivity and try again.',
            ];
        }

        $decoded = json_decode((string) $rawBody, true);
        if ($status >= 400) {
            $errField = is_array($decoded) ? ($decoded['error'] ?? null) : null;
            $msg      = is_array($errField)
                ? (string) ($errField['message'] ?? $rawBody)
                : (is_string($errField) && $errField !== '' ? $errField : (string) $rawBody);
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
            'app.openaiApiKey'  => 'openai_api_key',
            'app_openaiApiKey'  => 'openai_api_key',
            'OPENAI_API_KEY'    => 'openai_api_key',
            'app.ollamaBaseUrl' => 'ollama_base_url',
            'app_ollamaBaseUrl' => 'ollama_base_url',
            'app.ollamaUrl'     => 'ollama_base_url',
            'app_ollamaUrl'     => 'ollama_base_url',
            'OLLAMA_BASE_URL'   => 'ollama_base_url',
            'OLLAMA_HOST'       => 'ollama_base_url',
            'app.ollamaModel'   => 'ollama_model',
            'app_ollamaModel'   => 'ollama_model',
            'OLLAMA_MODEL'      => 'ollama_model',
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
                ->whereIn('setting_key', ['ai_provider', 'gemini_api_key', 'gemini_model', 'openai_api_key', 'ollama_base_url', 'ollama_model'])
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
            ], 8);
            if (! empty($res['ok'])) {
                $decoded = is_array($res['json'] ?? null) ? $res['json'] : [];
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
            $res = $this->httpPostJson($url, $payload, [], 8);
            if (! empty($res['ok'])) {
                $decoded = is_array($res['json'] ?? null) ? $res['json'] : [];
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

    public function isAudioTtsAvailable(): bool
    {
        return $this->geminiKey !== '' || $this->openaiKey !== '' || function_exists('curl_init');
    }

    /**
     * Synthesize natural speech across Indian regional and global Google languages:
     * 1) Gemini native TTS (`gemini-2.5-flash-preview-tts`, `gemini-3.8-flash-lite-tts`, etc.)
     * 2) OpenAI TTS (`tts-1`, voice `nova`) when configured
     * 3) Regional Google TTS (`translate.google.com/translate_tts`) across regional languages
     *    (`mr`, `hi`, `gu`, `ta`, `te`, `kn`, `ml`, `bn`, `pa`, `ne`, `si`, `ur`, `en-in`, etc.)
     *
     * @return array{ok: bool, audio_base64?: string, mime?: string, provider?: string}
     */
    public function synthesizeSpeech(string $text, string $langHint = ''): array
    {
        $clean = trim(mb_substr($text, 0, 1200));
        if ($clean === '' || $this->httpTransport !== null) {
            return ['ok' => false];
        }

        $googleTl = $this->resolveGoogleTtsLang($clean, $langHint);

        // Primary: Instant (~250ms) regional Google TTS across all supported Indian & global languages
        if (! in_array($googleTl, ['or', 'as'], true)) {
            $gRes = $this->synthesizeGoogleRegionalTts($clean, $googleTl);
            if (! empty($gRes['ok'])) {
                return $gRes;
            }
        }

        if ($this->openaiKey !== '' && function_exists('curl_init')) {
            $url     = $this->aiBaseUrl . '/audio/speech';
            $payload = [
                'model'           => 'tts-1',
                'voice'           => 'nova',
                'input'           => $clean,
                'speed'           => 0.96,
                'response_format' => 'mp3',
            ];

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 8,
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
                    'provider'     => 'openai_tts',
                ];
            }
        }

        // Secondary fallback: Gemini native TTS (for Odia/Assamese or if Google regional TTS is unreachable)
        if ($this->geminiKey !== '') {
            $payload = [
                'contents'         => [['parts' => [['text' => $clean]]]],
                'generationConfig' => [
                    'temperature'        => 0.0,
                    'responseModalities' => ['AUDIO'],
                    'speechConfig'       => [
                        'voiceConfig' => [
                            'prebuiltVoiceConfig' => ['voiceName' => 'Vindemiatrix'],
                        ],
                    ],
                ],
            ];

            foreach (['gemini-2.5-flash-preview-tts', 'gemini-3.8-flash-lite-tts'] as $ttsModel) {
                $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
                    . rawurlencode($ttsModel)
                    . ':generateContent?key=' . urlencode($this->geminiKey);

                $res = $this->httpPostJson($url, $payload, [], 10);
                if (! empty($res['ok'])) {
                    $inline = $res['json']['candidates'][0]['content']['parts'][0]['inlineData'] ?? [];
                    $b64    = (string) ($inline['data'] ?? '');
                    $mime   = strtolower((string) ($inline['mimeType'] ?? 'audio/wav'));
                    if ($b64 !== '') {
                        if (str_contains($mime, 'l16') || str_contains($mime, 'pcm')) {
                            $rate = 24000;
                            if (preg_match('/rate=(\d+)/', $mime, $rm)) {
                                $rate = max(8000, (int) $rm[1]);
                            }
                            return [
                                'ok'           => true,
                                'audio_base64' => $this->pcm16ToWavBase64($b64, $rate),
                                'mime'         => 'audio/wav',
                                'provider'     => 'gemini_tts',
                            ];
                        }

                        return [
                            'ok'           => true,
                            'audio_base64' => $b64,
                            'mime'         => $mime !== '' ? $mime : 'audio/wav',
                            'provider'     => 'gemini_tts',
                        ];
                    }
                }
            }
        }

        return $this->synthesizeGoogleRegionalTts($clean, $googleTl);
    }

    private function resolveGoogleTtsLang(string $text, string $langHint): string
    {
        $hint = strtolower(trim($langHint));
        if ($hint !== '' && $hint !== 'auto') {
            $map = [
                'mr-in' => 'mr', 'mr' => 'mr',
                'kok-in' => 'mr', 'kok' => 'mr',
                'ne-np' => 'ne', 'ne' => 'ne',
                'hi-in' => 'hi', 'hi' => 'hi',
                'gu-in' => 'gu', 'gu' => 'gu',
                'ta-in' => 'ta', 'ta' => 'ta',
                'te-in' => 'te', 'te' => 'te',
                'kn-in' => 'kn', 'kn' => 'kn',
                'ml-in' => 'ml', 'ml' => 'ml',
                'bn-in' => 'bn', 'bn' => 'bn',
                'as-in' => 'as', 'as' => 'as',
                'pa-in' => 'pa', 'pa' => 'pa',
                'or-in' => 'or', 'or' => 'or',
                'si-lk' => 'si', 'si' => 'si',
                'ur-pk' => 'ur', 'ur' => 'ur',
                'ar-sa' => 'ar', 'ar' => 'ar',
                'ja-jp' => 'ja', 'ja' => 'ja',
                'ko-kr' => 'ko', 'ko' => 'ko',
                'zh-cn' => 'zh-CN', 'zh' => 'zh-CN',
                'th-th' => 'th', 'th' => 'th',
                'ru-ru' => 'ru', 'ru' => 'ru',
                'es-es' => 'es', 'es' => 'es',
                'fr-fr' => 'fr', 'fr' => 'fr',
                'de-de' => 'de', 'de' => 'de',
                'pt-br' => 'pt', 'pt' => 'pt',
                'it-it' => 'it', 'it' => 'it',
                'id-id' => 'id', 'id' => 'id',
                'tr-tr' => 'tr', 'tr' => 'tr',
                'vi-vn' => 'vi', 'vi' => 'vi',
                'en-in' => 'en-in', 'en-us' => 'en', 'en' => 'en-in',
            ];
            if (isset($map[$hint])) {
                return $map[$hint];
            }
        }

        if (preg_match('/[\x{0900}-\x{097F}]/u', $text)) {
            if (preg_match('/(?:^|[^\p{L}\p{M}\p{N}_])(छ|छन्|छैन|तपाईं|मलाई|मेरो|नेपाली|गर्नुहोस्|दिनुहोस्)(?=$|[^\p{L}\p{M}\p{N}_])/u', $text)) {
                return 'ne';
            }
            if (preg_match('/\x{0933}|(?:^|[^\p{L}\p{M}\p{N}_])(आहे|आहेत|नाही|तुम्ही|तुमचे|तुमच्या|माझ्या|मला|काय|कसे|कशी|सांगा|दाखवा|स्पर्धा|नोंदणी|आणि|साठी|आसा|म्हाका|कितें)(?=$|[^\p{L}\p{M}\p{N}_])/u', $text)) {
                return 'mr';
            }
            return 'hi';
        }
        if (preg_match('/[\x{0980}-\x{09FF}]/u', $text)) {
            return preg_match('/[\x{09F0}\x{09F1}]|অসমীয়া|নমস্কাৰ/u', $text) ? 'as' : 'bn';
        }
        if (preg_match('/[\x{0A80}-\x{0AFF}]/u', $text)) return 'gu';
        if (preg_match('/[\x{0B80}-\x{0BFF}]/u', $text)) return 'ta';
        if (preg_match('/[\x{0C00}-\x{0C7F}]/u', $text)) return 'te';
        if (preg_match('/[\x{0C80}-\x{0CFF}]/u', $text)) return 'kn';
        if (preg_match('/[\x{0D00}-\x{0D7F}]/u', $text)) return 'ml';
        if (preg_match('/[\x{0A00}-\x{0A7F}]/u', $text)) return 'pa';
        if (preg_match('/[\x{0B00}-\x{0B7F}]/u', $text)) return 'or';
        if (preg_match('/[\x{0D80}-\x{0DFF}]/u', $text)) return 'si';
        if (preg_match('/[\x{0600}-\x{06FF}]/u', $text)) {
            return preg_match('/[\x{0679}\x{067E}\x{0686}\x{0688}\x{0691}\x{0698}\x{06BA}\x{06BE}\x{06C1}\x{06D2}]/u', $text) ? 'ur' : 'ar';
        }
        if (preg_match('/[\x{3040}-\x{30FF}]/u', $text)) return 'ja';
        if (preg_match('/[\x{AC00}-\x{D7AF}]/u', $text)) return 'ko';
        if (preg_match('/[\x{4E00}-\x{9FFF}]/u', $text)) return 'zh-CN';
        if (preg_match('/[\x{0E00}-\x{0E7F}]/u', $text)) return 'th';
        if (preg_match('/[\x{0400}-\x{04FF}]/u', $text)) return 'ru';

        return 'en-in';
    }

    /**
     * Fetch clean native regional speech from Google Translate TTS across UTF-8 sentence chunks.
     *
     * @return array{ok: bool, audio_base64?: string, mime?: string, provider?: string}
     */
    private function synthesizeGoogleRegionalTts(string $text, string $tl): array
    {
        if (! function_exists('curl_init')) {
            return ['ok' => false];
        }

        // Map closely related unsupported Google TTS codes cleanly so audio never fails silently
        $effectiveTl = match ($tl) {
            'as'    => 'bn',
            'or'    => 'hi',
            default => $tl,
        };

        $chunks  = $this->splitTtsTextChunks($text, 175);
        $mp3Data = '';

        if (count($chunks) > 1 && function_exists('curl_multi_init')) {
            $mh      = curl_multi_init();
            $handles = [];
            foreach ($chunks as $idx => $chunk) {
                $url = 'https://translate.google.com/translate_tts?ie=UTF-8&client=tw-ob&tl='
                    . rawurlencode($effectiveTl)
                    . '&q=' . rawurlencode($chunk);
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_TIMEOUT        => 6,
                    CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
                    CURLOPT_USERAGENT      => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36',
                ]);
                curl_multi_add_handle($mh, $ch);
                $handles[$idx] = $ch;
            }

            $running = null;
            do {
                curl_multi_exec($mh, $running);
                if ($running > 0) {
                    curl_multi_select($mh, 0.05);
                }
            } while ($running > 0);

            foreach ($chunks as $idx => $_) {
                $ch     = $handles[$idx];
                $raw    = curl_multi_getcontent($ch);
                $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
                if ($status >= 200 && $status < 300 && is_string($raw) && strlen($raw) > 256) {
                    $mp3Data .= $raw;
                } else {
                    curl_multi_close($mh);
                    return ['ok' => false];
                }
            }
            curl_multi_close($mh);
        } else {
            foreach ($chunks as $chunk) {
                $url = 'https://translate.google.com/translate_tts?ie=UTF-8&client=tw-ob&tl='
                    . rawurlencode($effectiveTl)
                    . '&q=' . rawurlencode($chunk);

                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_TIMEOUT        => 6,
                    CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
                    CURLOPT_USERAGENT      => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36',
                ]);
                $raw    = curl_exec($ch);
                $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($status >= 200 && $status < 300 && is_string($raw) && strlen($raw) > 256) {
                    $mp3Data .= $raw;
                } else {
                    return ['ok' => false];
                }
            }
        }

        if (strlen($mp3Data) > 256) {
            return [
                'ok'           => true,
                'audio_base64' => base64_encode($mp3Data),
                'mime'         => 'audio/mpeg',
                'provider'     => 'google_regional_tts',
            ];
        }

        return ['ok' => false];
    }

    /**
     * @return list<string>
     */
    private function splitTtsTextChunks(string $text, int $maxChars = 175): array
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ($clean === '') {
            return [];
        }
        if (mb_strlen($clean) <= $maxChars) {
            return [$clean];
        }

        $parts  = preg_split('/(?<=[।.!?؟。！？])\s+/u', $clean) ?: [$clean];
        $chunks = [];
        $buf    = '';

        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (mb_strlen($buf . ' ' . $part) <= $maxChars) {
                $buf = trim($buf . ' ' . $part);
                continue;
            }
            if ($buf !== '') {
                $chunks[] = $buf;
                $buf      = '';
            }
            if (mb_strlen($part) <= $maxChars) {
                $buf = $part;
            } else {
                $words = preg_split('/\s+/u', $part) ?: [];
                $wBuf  = '';
                foreach ($words as $w) {
                    if (mb_strlen($wBuf . ' ' . $w) <= $maxChars) {
                        $wBuf = trim($wBuf . ' ' . $w);
                    } else {
                        if ($wBuf !== '') {
                            $chunks[] = $wBuf;
                        }
                        $wBuf = mb_strlen($w) > $maxChars ? mb_substr($w, 0, $maxChars) : $w;
                    }
                }
                $buf = $wBuf;
            }
        }
        if ($buf !== '') {
            $chunks[] = $buf;
        }

        return $chunks;
    }

    private function pcm16ToWavBase64(string $pcmBase64, int $sampleRate = 24000): string
    {
        $pcm = base64_decode($pcmBase64, true);
        if ($pcm === false) {
            return $pcmBase64;
        }
        $dataSize = strlen($pcm);
        $byteRate = $sampleRate * 2;
        $header   = 'RIFF'
            . pack('V', 36 + $dataSize)
            . 'WAVEfmt '
            . pack('VvvVVvv', 16, 1, 1, $sampleRate, $byteRate, 2, 16)
            . 'data'
            . pack('V', $dataSize);

        return base64_encode($header . $pcm);
    }
}

<?php

namespace App\Services\Ai;

use App\Models\AiCall;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Thin wrapper over the Gemini REST API.
 *
 * - Retries transient failures (network, 429, 5xx) with backoff.
 * - Logs every call to ai_calls.
 * - Throws AiUnavailableException for anything the caller should fall back from.
 */
class GeminiClient
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    private string $key;

    private string $model;

    /** @var string[] tried in order when the main model is retired, overloaded or out of quota */
    private array $fallbacks;

    public function __construct(?string $key = null, ?string $model = null, ?array $fallbacks = null)
    {
        $this->key = (string) ($key ?? config('services.gemini.key'));
        $this->model = (string) ($model ?? config('services.gemini.model', 'gemini-3.8-flash'));
        $this->fallbacks = $fallbacks ?? array_values(array_filter(array_map('trim', explode(',', (string) config('services.gemini.fallback_models', '')))));
    }

    public function isConfigured(): bool
    {
        return $this->key !== '';
    }

    public function model(): string
    {
        return $this->model;
    }

    /**
     * @param  array{
     *   system?: string,
     *   search?: bool,
     *   json?: bool,
     *   schema?: array,
     *   temperature?: float,
     *   parts?: array,
     *   project_id?: string|null,
     *   timeout?: int,
     * }  $opts
     */
    public function generate(string $purpose, string $prompt, array $opts = []): AiResult
    {
        $primary = $this->model;
        $models = array_values(array_unique([$primary, ...$this->fallbacks]));
        $last = null;
        try {
            foreach ($models as $model) {
                $this->model = $model;
                try {
                    return $this->attempt($purpose, $prompt, $opts);
                } catch (AiUnavailableException $e) {
                    $last = $e;
                    // Only move on for problems another model might not have.
                    $retryable = in_array($e->reason, ['server', 'rate_limited', 'network'], true) || $e->httpStatus === 404;
                    if (! $retryable) {
                        throw $e;
                    }
                }
            }
        } finally {
            $this->model = $primary;
        }

        throw $last ?? new AiUnavailableException('No Gemini model available.', 'unavailable');
    }

    private function attempt(string $purpose, string $prompt, array $opts): AiResult
    {
        $projectId = $opts['project_id'] ?? null;

        if (! $this->isConfigured()) {
            $this->log($projectId, $purpose, 'error', null, 'GEMINI_API_KEY is not set', 0, strlen($prompt));
            throw new AiUnavailableException('GEMINI_API_KEY is not set.', 'no_key');
        }

        $body = [
            'contents' => [[
                'role' => 'user',
                'parts' => array_merge([['text' => $prompt]], $opts['parts'] ?? []),
            ]],
            'generationConfig' => [
                'temperature' => $opts['temperature'] ?? 0.2,
            ],
        ];

        if (! empty($opts['system'])) {
            $body['systemInstruction'] = ['parts' => [['text' => $opts['system']]]];
        }

        if (! empty($opts['search'])) {
            // Google Search grounding: real, citable web results.
            $body['tools'] = [['google_search' => (object) []]];
        } elseif (! empty($opts['json'])) {
            // Strict JSON mode (not allowed together with the search tool).
            $body['generationConfig']['responseMimeType'] = 'application/json';
            if (! empty($opts['schema'])) {
                $body['generationConfig']['responseSchema'] = $opts['schema'];
            }
        }

        $started = microtime(true);
        $response = null;

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $this->key])
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout($opts['timeout'] ?? 90)
                ->retry(3, function (int $attempt, Throwable $e) {
                    // 1s, 3s, 7s … honour Retry-After when Google sends it.
                    if ($e instanceof \Illuminate\Http\Client\RequestException) {
                        $after = (int) $e->response->header('Retry-After');
                        if ($after > 0 && $after <= 20) {
                            return $after * 1000;
                        }
                    }

                    return (2 ** $attempt - 1) * 1000;
                }, function (Throwable $e) {
                    if ($e instanceof ConnectionException) {
                        return true;
                    }
                    if ($e instanceof \Illuminate\Http\Client\RequestException) {
                        $s = $e->response->status();
                        // An exhausted quota won't recover in seconds; a burst limit will.
                        if ($s === 429 && str_contains(strtolower($e->response->body()), 'quota')) {
                            return false;
                        }

                        return $s === 429 || $s >= 500;
                    }

                    return false;
                }, throw: false)
                ->post(sprintf(self::ENDPOINT, $this->model), $body);
        } catch (ConnectionException $e) {
            $this->log($projectId, $purpose, 'error', null, $e->getMessage(), $started, strlen($prompt));
            throw new AiUnavailableException('Could not reach Gemini: '.$e->getMessage(), 'network');
        } catch (Throwable $e) {
            $this->log($projectId, $purpose, 'error', null, $e->getMessage(), $started, strlen($prompt));
            throw new AiUnavailableException('Gemini request failed: '.$e->getMessage(), 'unavailable');
        }

        if (! $response->successful()) {
            $status = $response->status();
            $msg = (string) data_get($response->json(), 'error.message', 'HTTP '.$status);
            $this->log($projectId, $purpose, 'error', $status, $msg, $started, strlen($prompt), $response);

            $reason = match (true) {
                $status === 429 => 'rate_limited',
                $status === 400 && str_contains(strtolower($msg), 'api key') => 'no_key',
                $status === 401, $status === 403 => 'no_key',
                $status >= 500, $status === 404 => 'server',
                default => 'bad_response',
            };
            throw new AiUnavailableException('Gemini error: '.$msg, $reason, $status);
        }

        $data = $response->json();
        $candidate = $data['candidates'][0] ?? null;
        $finish = $candidate['finishReason'] ?? null;
        $text = collect($candidate['content']['parts'] ?? [])
            ->pluck('text')->filter()->implode('');

        if ($text === '') {
            $why = $data['promptFeedback']['blockReason'] ?? $finish ?? 'empty reply';
            $this->log($projectId, $purpose, 'error', 200, 'Empty reply: '.$why, $started, strlen($prompt), $response);
            throw new AiUnavailableException('Gemini returned no text ('.$why.').', $finish === 'SAFETY' || isset($data['promptFeedback']['blockReason']) ? 'blocked' : 'bad_response');
        }

        $grounding = $candidate['groundingMetadata'] ?? [];
        $webSources = collect($grounding['groundingChunks'] ?? [])
            ->map(fn ($c) => ['title' => $c['web']['title'] ?? null, 'uri' => $c['web']['uri'] ?? null])
            ->filter(fn ($c) => $c['uri'])
            ->unique('uri')->values()->all();

        $this->log($projectId, $purpose, 'ok', 200, null, $started, strlen($prompt), $response, $data['usageMetadata'] ?? null);

        return new AiResult($text, $webSources, $grounding['webSearchQueries'] ?? []);
    }

    private function log(?string $projectId, string $purpose, string $status, ?int $http, ?string $error, float|int $started, int $promptChars, ?Response $response = null, ?array $usage = null): void
    {
        try {
            AiCall::create([
                'project_id' => $projectId,
                'purpose' => $purpose,
                'model' => $this->model,
                'status' => $status,
                'http_status' => $http,
                'error' => $error ? Str::limit($error, 2000) : null,
                'duration_ms' => $started ? (int) ((microtime(true) - $started) * 1000) : 0,
                'prompt_chars' => $promptChars,
                'response' => $response ? Str::limit($response->body(), 60000) : null,
                'usage' => $usage,
            ]);
        } catch (Throwable) {
            // Logging must never break the main flow.
        }
    }
}

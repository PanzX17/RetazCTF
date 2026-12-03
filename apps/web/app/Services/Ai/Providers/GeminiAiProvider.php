<?php

declare(strict_types=1);

namespace App\Services\Ai\Providers;

use App\Services\Ai\Contracts\AiProviderInterface;
use App\Services\AppErrorException;
use Illuminate\Support\Facades\Http;

class GeminiAiProvider implements AiProviderInterface
{
    public function __construct(
        private readonly ?string $apiKey = null,
        private readonly string $modelName = 'gemini-1.5-flash',
        private readonly int $timeoutSeconds = 20
    ) {}

    public function getName(): string
    {
        return 'gemini';
    }

    public function isHealthy(): bool
    {
        return ! empty($this->apiKey);
    }

    /**
     * @param array{
     *   systemPrompt: string,
     *   messages: list<array{role: string, content: string}>,
     *   temperature?: float,
     *   maxTokens?: int
     * } $payload
     * @param  array<string, mixed>  $options
     * @return array{
     *   content: string,
     *   promptTokens: int,
     *   completionTokens: int,
     *   totalTokens: int,
     *   model: string,
     *   provider: string
     * }
     */
    public function generateResponse(array $payload, array $options = []): array
    {
        if (empty($this->apiKey)) {
            throw new AppErrorException(500, 'AI_PROVIDER_CONFIG_ERROR', 'Kunci API Gemini institusi belum dikonfigurasi di lingkungan peladen.');
        }

        $systemPrompt = $payload['systemPrompt'] ?? '';
        $messages = $payload['messages'] ?? [];
        $temperature = $payload['temperature'] ?? 0.4;
        $maxTokens = $payload['maxTokens'] ?? 800;

        $contents = [];
        foreach ($messages as $msg) {
            $role = ($msg['role'] ?? '') === 'assistant' ? 'model' : 'user';
            $contents[] = [
                'role' => $role,
                'parts' => [
                    ['text' => (string) ($msg['content'] ?? '')],
                ],
            ];
        }

        $body = [
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => $maxTokens,
            ],
        ];

        if ($systemPrompt !== '') {
            $body['systemInstruction'] = [
                'parts' => [
                    ['text' => $systemPrompt],
                ],
            ];
        }

        // The key travels in a header: a key in the query string ends up in logs, proxies and error messages.
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$this->modelName}:generateContent";

        try {
            $response = Http::timeout($this->timeoutSeconds)
                ->withHeaders([
                    'content-type' => 'application/json',
                    'x-goog-api-key' => (string) $this->apiKey,
                ])
                ->post($url, $body);

            if ($response->status() === 429) {
                throw new AppErrorException(429, 'AI_PROVIDER_RATE_LIMIT', 'Batas laju pemanggilan API model utama Gemini tercapai.');
            }

            if (! $response->successful()) {
                // The provider's own error text is not passed on: it can echo URLs, keys or internal details.
                throw new AppErrorException($response->status(), 'AI_PROVIDER_ERROR', "Panggilan ke penyedia model AI gagal dengan status {$response->status()}.");
            }

            $json = $response->json();
            $candidateText = $json['candidates'][0]['content']['parts'][0]['text'] ?? '';
            $usage = $json['usageMetadata'] ?? [];

            $promptTokens = (int) ($usage['promptTokenCount'] ?? ceil(strlen($systemPrompt) / 4));
            $completionTokens = (int) ($usage['candidatesTokenCount'] ?? ceil(strlen($candidateText) / 4));

            return [
                'content' => trim($candidateText),
                'promptTokens' => $promptTokens,
                'completionTokens' => $completionTokens,
                'totalTokens' => $promptTokens + $completionTokens,
                'model' => $this->modelName,
                'provider' => 'gemini',
            ];
        } catch (AppErrorException $e) {
            throw $e;
        } catch (\Throwable) {
            // Exceptions from the HTTP layer can carry the full request URL; only a generic message leaves here.
            throw new AppErrorException(503, 'AI_PROVIDER_TIMEOUT', 'Koneksi ke penyedia model AI utama terputus atau batas waktu terlampaui.');
        }
    }
}

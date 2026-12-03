<?php

declare(strict_types=1);

namespace App\Services\Ai\Providers;

use App\Services\Ai\Contracts\AiProviderInterface;

class FallbackAiProvider implements AiProviderInterface
{
    public function __construct(
        private readonly AiProviderInterface $delegate
    ) {}

    public function getName(): string
    {
        return 'fallback:'.$this->delegate->getName();
    }

    public function isHealthy(): bool
    {
        return $this->delegate->isHealthy();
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
        $res = $this->delegate->generateResponse($payload, $options);
        $res['provider'] = 'fallback:'.$this->delegate->getName();

        return $res;
    }
}

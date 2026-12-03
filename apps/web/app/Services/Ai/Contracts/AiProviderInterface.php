<?php

declare(strict_types=1);

namespace App\Services\Ai\Contracts;

interface AiProviderInterface
{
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
    public function generateResponse(array $payload, array $options = []): array;

    public function isHealthy(): bool;

    public function getName(): string;
}

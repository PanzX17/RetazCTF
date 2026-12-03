<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Ai\Contracts\AiProviderInterface;
use App\Services\AppErrorException;

/**
 * Test-only AI provider. Records every payload it receives so tests can inspect what would have
 * reached a real model, and never calls the network.
 */
final class FakeAiProvider implements AiProviderInterface
{
    /** @var list<array<string, mixed>> */
    public array $payloads = [];

    public function __construct(
        private string $reply = 'Coba perhatikan bagaimana aplikasi memproses masukan Anda. Apa yang terjadi bila nilainya diubah?',
        private int $promptTokens = 10,
        private int $completionTokens = 20,
        private readonly string $name = 'fake',
        private readonly bool $fail = false,
    ) {}

    public function setReply(string $reply): void
    {
        $this->reply = $reply;
    }

    public function generateResponse(array $payload, array $options = []): array
    {
        $this->payloads[] = $payload;

        if ($this->fail) {
            throw new AppErrorException(503, 'AI_PROVIDER_ERROR', 'Penyedia uji sengaja gagal.');
        }

        return [
            'content' => $this->reply,
            'promptTokens' => $this->promptTokens,
            'completionTokens' => $this->completionTokens,
            'totalTokens' => $this->promptTokens + $this->completionTokens,
            'model' => 'fake-model-1',
            'provider' => $this->name,
        ];
    }

    public function isHealthy(): bool
    {
        return ! $this->fail;
    }

    public function getName(): string
    {
        return $this->name;
    }
}

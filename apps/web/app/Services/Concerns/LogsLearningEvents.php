<?php

declare(strict_types=1);

namespace App\Services\Concerns;

use App\Services\LearningEventService;
use Throwable;

/**
 * Recording a learning event is a side effect: if it fails, the student's action must still succeed.
 * Only the exception class and message are reported, never the payload.
 */
trait LogsLearningEvents
{
    /**
     * @param  array<string, mixed>  $payload
     */
    protected function logLearningEvent(
        string $userId,
        string $type,
        ?string $challengeId = null,
        array $payload = [],
        ?string $correlationId = null,
        ?string $taskId = null
    ): void {
        try {
            app(LearningEventService::class)->record($userId, $type, $challengeId, $taskId, $payload, $correlationId);
        } catch (Throwable $e) {
            report($e);
        }
    }
}

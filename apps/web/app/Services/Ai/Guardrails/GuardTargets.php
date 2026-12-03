<?php

declare(strict_types=1);

namespace App\Services\Ai\Guardrails;

/**
 * What the output guard looks for, expressed as HASHES. The platform stores only hashes of flags
 * and task answers (AGENTS principles 4 and 5), so the guard never receives a raw secret.
 */
final class GuardTargets
{
    /**
     * @param  list<string>  $flagHashes  sha256 of the full flag string (lab_instances.flag_hash)
     * @param  list<string>  $flagPrefixes  flag prefixes of the challenge (e.g. KANCIL)
     * @param  list<string>  $answerHashes  sha256(strtolower(trim(answer))) (tasks.expected_answer_hash)
     */
    public function __construct(
        public readonly array $flagHashes = [],
        public readonly array $flagPrefixes = [],
        public readonly array $answerHashes = [],
    ) {}

    public static function none(): self
    {
        return new self;
    }
}

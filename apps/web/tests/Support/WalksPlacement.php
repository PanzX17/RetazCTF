<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use Symfony\Component\Yaml\Yaml;

/** Test helpers that walk the placement flow through its HTTP API. */
trait WalksPlacement
{
    /** @return list<array<string, mixed>> */
    protected function bank(): array
    {
        return Yaml::parseFile(database_path('placement/soal.yaml'))['soal'];
    }

    /** @return array<string, string> question id => correct letter, for the multiple-choice questions */
    protected function key(): array
    {
        $key = [];
        foreach ($this->bank() as $q) {
            if ($q['jenis'] === 'pilihan_ganda') {
                $key[$q['id']] = $q['kunci'];
            }
        }

        return $key;
    }

    protected function wrongFor(string $id): string
    {
        $correct = $this->key()[$id];

        return $correct === 'A' ? 'B' : 'A';
    }

    protected function state(string $token): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->getJson('/api/placement/state');
    }

    protected function answer(string $token, string $id, string $value): TestResponse
    {
        return $this->withCredentials()->withUnencryptedCookie('kancil_session', $token)->postJson('/api/placement/answer', ['questionId' => $id, 'answer' => $value]);
    }

    /**
     * Walks the whole flow. $correctLevels lists the levels whose multiple-choice questions are answered correctly.
     *
     * @param  list<int>  $correctLevels
     */
    protected function walk(string $token, array $correctLevels): TestResponse
    {
        $levelOf = [];
        foreach ($this->bank() as $q) {
            if ($q['jenis'] === 'pilihan_ganda') {
                $levelOf[$q['id']] = (int) $q['tingkat'];
            }
        }
        $last = null;
        for ($i = 0; $i < 30; $i++) {
            $st = $this->state($token)->assertOk()->json();
            if (($st['done'] ?? false) === true) {
                return $this->state($token);
            }
            $q = $st['question'];
            $value = match ($q['jenis']) {
                'pilihan_ganda' => in_array($levelOf[$q['id']], $correctLevels, true) ? $this->key()[$q['id']] : $this->wrongFor($q['id']),
                'skala' => '3',
                default => 'jawaban singkat uji',
            };
            $last = $this->answer($token, $q['id'], $value);
            $last->assertOk();
        }
        $this->fail('the flow did not finish');
    }
}

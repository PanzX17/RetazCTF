<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Turns the AI's answer for "three scenario drafts" into exactly three plain options, or nothing.
 * Anything the AI adds beyond the four fields (a recommendation, code, a flag) is dropped here, so the
 * recommendation can only come from the backend.
 */
final class ScenarioProposalParser
{
    public const DIFFICULTIES = ['mudah', 'sedang', 'sulit'];

    private const TITLE_MAX = 120;

    private const PATTERN_MAX = 400;

    private const CHAIN_MAX = 10;

    /** @return list<array{judul: string, pola: string, kesulitan: string, langkahRantai: int}>|null */
    public static function parse(string $raw): ?array
    {
        $json = trim($raw);
        if (preg_match('/```(?:json)?\s*([\s\S]*?)\s*```/', $json, $m) === 1) {
            $json = trim($m[1]);
        }

        $data = json_decode($json, true);
        $list = is_array($data) ? ($data['opsi'] ?? null) : null;
        if (! is_array($list) || ! array_is_list($list) || count($list) !== 3) {
            return null;
        }

        $out = [];
        foreach ($list as $item) {
            $option = is_array($item) ? self::option($item) : null;
            if ($option === null) {
                return null;
            }
            $out[] = $option;
        }

        return $out;
    }

    /** @return array{judul: string, pola: string, kesulitan: string, langkahRantai: int}|null */
    private static function option(array $item): ?array
    {
        $title = is_string($item['judul'] ?? null) ? trim($item['judul']) : '';
        $pattern = is_string($item['pola'] ?? null) ? trim($item['pola']) : '';
        $difficulty = is_string($item['kesulitan'] ?? null) ? strtolower(trim($item['kesulitan'])) : '';
        $steps = $item['langkahRantai'] ?? null;

        if ($title === '' || mb_strlen($title) > self::TITLE_MAX
            || $pattern === '' || mb_strlen($pattern) > self::PATTERN_MAX
            || ! in_array($difficulty, self::DIFFICULTIES, true)
            || ! is_int($steps) || $steps < 1 || $steps > self::CHAIN_MAX) {
            return null;
        }

        return ['judul' => $title, 'pola' => $pattern, 'kesulitan' => $difficulty, 'langkahRantai' => $steps];
    }
}

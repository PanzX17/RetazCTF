<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Whitelisted projection of a challenge descriptor for the public landing page.
 *
 * A descriptor carries reference solutions, flag settings and image digests. None of that may reach
 * a page served to a guest, so the landing receives only these display fields.
 */
final class PublicChallengeCard
{
    /** Levels that have a style in identitas-v2.css; anything else falls back to the first one. */
    private const LEVELS = ['pemula', 'dasar', 'menengah', 'mahir', 'ahli'];

    private const SUMMARY_LIMIT = 150;

    /** A teaser longer than this is dropped, not cut, so the dropdown falls back to category and level. */
    public const TEASER_LIMIT = 80;

    /**
     * @param  array<string, mixed>  $descriptor
     * @return array{id: string, judul: string, kategori: string, tingkat: string, tingkatSlug: string, ringkasan: string, navTeaser: string}|null
     */
    public static function fromDescriptor(array $descriptor): ?array
    {
        $id = $descriptor['id'] ?? null;
        $title = $descriptor['title'] ?? null;
        if (! is_string($id) || preg_match('/^[a-z0-9][a-z0-9-]{1,63}$/', $id) !== 1 || ! is_string($title) || trim($title) === '') {
            return null;
        }

        $level = is_string($descriptor['skillLevel'] ?? null) ? trim($descriptor['skillLevel']) : '';
        $slug = in_array(Str::lower($level), self::LEVELS, true) ? Str::lower($level) : self::LEVELS[0];

        return [
            'id' => $id,
            'judul' => trim($title),
            'kategori' => is_string($descriptor['owaspCategory'] ?? null) ? trim($descriptor['owaspCategory']) : '',
            'tingkat' => $level !== '' ? $level : ucfirst($slug),
            'tingkatSlug' => $slug,
            'ringkasan' => Str::limit(is_string($descriptor['summary'] ?? null) ? trim($descriptor['summary']) : '', self::SUMMARY_LIMIT),
            'navTeaser' => self::teaser($descriptor['navTeaser'] ?? null),
        ];
    }

    private static function teaser(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }
        $value = trim($value);

        return mb_strlen($value) <= self::TEASER_LIMIT ? $value : '';
    }

    /**
     * @param  list<array<string, mixed>>  $descriptors
     * @return list<array{id: string, judul: string, kategori: string, tingkat: string, tingkatSlug: string, ringkasan: string, navTeaser: string}>
     */
    public static function fromDescriptors(array $descriptors): array
    {
        $cards = [];
        foreach ($descriptors as $descriptor) {
            $card = self::fromDescriptor($descriptor);
            if ($card !== null) {
                $cards[] = $card;
            }
        }

        return $cards;
    }
}

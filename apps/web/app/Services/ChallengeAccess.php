<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who may see a challenge. Challenges without a lecturer are open to every signed-in user (their
 * status is checked where they are loaded). A class quiz is open only to students of its classes.
 */
class ChallengeAccess
{
    public function canOpen(?string $userId, string $challengeId): bool
    {
        $id = trim($challengeId);

        // Unknown ids pass here and get their normal 404 from the loader.
        if (DB::table('challenges')->where('id', $id)->value('lecturer_id') === null) {
            return true;
        }

        return $userId !== null && $this->visibleTo($userId)->where('challenges.id', $id)->exists();
    }

    /** Published challenges this user may see, for catalogue queries. */
    public function visibleTo(string $userId): Builder
    {
        return DB::table('challenges')
            ->where('challenges.status', 'published')
            ->where(function (Builder $q) use ($userId): void {
                $q->whereNull('challenges.lecturer_id')
                    ->orWhereExists(function (Builder $sub) use ($userId): void {
                        $this->assignedClasses($sub)
                            ->join('class_memberships', 'class_memberships.class_id', '=', 'classes.id')
                            ->where('class_memberships.role_in_class', 'mahasiswa')
                            ->where('class_memberships.user_id', $userId);
                    });
            });
    }

    /**
     * Challenges that belong in one class's reports: the shared ones, plus the class's own quizzes
     * that are published or already have a score from one of its students.
     *
     * @return list<string>
     */
    public function idsForClass(string $classId): array
    {
        return DB::table('challenges')
            ->whereNull('challenges.lecturer_id')
            ->orWhere(function (Builder $q) use ($classId): void {
                $q->whereExists(function (Builder $sub) use ($classId): void {
                    $this->assignedClasses($sub)->where('classes.id', $classId);
                })->where(function (Builder $used) use ($classId): void {
                    $used->where('challenges.status', 'published')
                        ->orWhereExists(function (Builder $sub) use ($classId): void {
                            $sub->from('user_scores')
                                ->join('class_memberships', 'class_memberships.user_id', '=', 'user_scores.user_id')
                                ->where('class_memberships.class_id', $classId)
                                ->whereColumn('user_scores.challenge_id', 'challenges.id');
                        });
                });
            })
            ->pluck('challenges.id')
            ->map(static fn ($id): string => (string) $id)
            ->all();
    }

    /** Classes the quiz is assigned to, counting only classes of the quiz's own lecturer. */
    private function assignedClasses(Builder $sub): Builder
    {
        return $sub->from('challenge_classes')
            ->join('classes', 'classes.id', '=', 'challenge_classes.class_id')
            ->whereColumn('challenge_classes.challenge_id', 'challenges.id')
            ->whereColumn('classes.lecturer_id', 'challenges.lecturer_id');
    }
}

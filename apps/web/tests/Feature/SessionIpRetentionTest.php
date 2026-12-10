<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\CreatesStudentSession;
use Tests\IsolatedTestCase;

/**
 * L3b: raw IP hashes in sessions live 14 days. Before a day's hashes are cleared, the number of
 * sessions and of different IPs for that user and day is written once to session_ip_daily, which
 * holds only counts and may be kept longer for class reports.
 */
class SessionIpRetentionTest extends IsolatedTestCase
{
    use CreatesStudentSession;

    private const NOW = '2026-12-20 12:00:00';

    /** @var array<string, mixed> */
    private array $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->s = $this->createStudentSession('ret');
        DB::table('sessions')->where('user_id', $this->s['userId'])->delete();
        $this->travelTo(now()->setTimeFromTimeString('12:00')->setDate(2026, 12, 20));
    }

    private function seedSession(string $createdAt, ?string $hash): string
    {
        $id = (string) Str::uuid();
        DB::table('sessions')->insert([
            'id' => $id, 'correlation_id' => (string) Str::uuid(), 'user_id' => $this->s['userId'],
            'token_hash' => hash('sha256', Str::random(32)), 'mfa_verified' => 0, 'ip_hash' => $hash,
            'expires_at' => '2027-01-01 00:00:00', 'created_at' => $createdAt,
        ]);

        return $id;
    }

    private function prune(): void
    {
        $this->assertSame(0, Artisan::call('kancil:prune-session-ips'));
    }

    private function hash(string $id): ?string
    {
        return DB::table('sessions')->where('id', $id)->value('ip_hash');
    }

    public function test_hashes_older_than_14_days_are_cleared_and_newer_ones_stay(): void
    {
        $old = $this->seedSession('2026-12-05 11:00:00', str_repeat('a', 64));
        $recent = $this->seedSession('2026-12-07 13:00:00', str_repeat('b', 64));

        $this->prune();

        $this->assertNull($this->hash($old));
        $this->assertSame(str_repeat('b', 64), $this->hash($recent));
    }

    public function test_the_daily_count_is_written_before_the_hashes_go(): void
    {
        $this->seedSession('2026-12-05 08:00:00', str_repeat('a', 64));
        $this->seedSession('2026-12-05 09:00:00', str_repeat('b', 64));
        $this->seedSession('2026-12-05 10:00:00', str_repeat('a', 64));

        $this->prune();

        $row = DB::table('session_ip_daily')->where('user_id', $this->s['userId'])->where('day', '2026-12-05')->first();
        $this->assertSame(3, (int) $row->sessions);
        $this->assertSame(2, (int) $row->distinct_ips);
    }

    public function test_a_day_split_by_the_cutoff_is_counted_whole_and_never_rewritten(): void
    {
        // The cutoff is 2026-12-06 12:00. The morning session is past it, the evening one is not yet.
        $morning = $this->seedSession('2026-12-06 08:00:00', str_repeat('a', 64));
        $evening = $this->seedSession('2026-12-06 20:00:00', str_repeat('b', 64));

        $this->prune();
        $this->assertNull($this->hash($morning));
        $this->assertSame(str_repeat('b', 64), $this->hash($evening));
        $first = DB::table('session_ip_daily')->where('day', '2026-12-06')->first();
        $this->assertSame(2, (int) $first->sessions);
        $this->assertSame(2, (int) $first->distinct_ips);

        $this->travelTo(now()->addDay());
        $this->prune();
        $this->assertNull($this->hash($evening));
        $again = DB::table('session_ip_daily')->where('day', '2026-12-06')->first();
        $this->assertSame(2, (int) $again->sessions);
        $this->assertSame(2, (int) $again->distinct_ips);
    }

    public function test_running_twice_changes_nothing(): void
    {
        $this->seedSession('2026-12-05 08:00:00', str_repeat('a', 64));
        $this->prune();
        $before = DB::table('session_ip_daily')->get()->all();

        $this->prune();

        $this->assertEquals($before, DB::table('session_ip_daily')->get()->all());
    }

    public function test_sessions_without_a_hash_count_as_sessions_but_not_as_ips(): void
    {
        $this->seedSession('2026-12-05 08:00:00', str_repeat('a', 64));
        $this->seedSession('2026-12-05 09:00:00', null);

        $this->prune();

        $row = DB::table('session_ip_daily')->where('day', '2026-12-05')->first();
        $this->assertSame(2, (int) $row->sessions);
        $this->assertSame(1, (int) $row->distinct_ips);
    }

    public function test_the_daily_table_holds_only_counts(): void
    {
        $this->assertSame(['user_id', 'day', 'sessions', 'distinct_ips'], Schema::getColumnListing('session_ip_daily'));
    }

    public function test_the_command_is_scheduled_daily(): void
    {
        $events = collect(app(Schedule::class)->events())->filter(
            static fn ($e): bool => str_contains((string) $e->command, 'kancil:prune-session-ips')
        );

        $this->assertCount(1, $events);
        $this->assertSame('0 0 * * *', $events->first()->expression);
    }
}

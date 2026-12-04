<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\AuthService;
use App\Services\ClassService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class LecturerSignInAndGradesTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Sandi-Uji-Panjang-1';

    private function account(string $role, string $name): User
    {
        $id = (string) Str::uuid();

        return User::forceCreate([
            'id' => $id,
            'correlation_id' => (string) Str::uuid(),
            'email' => Str::lower(Str::random(10)).'@kampus.ac.id',
            'email_verified_at' => now(),
            'password_hash' => password_hash(self::PASSWORD, PASSWORD_BCRYPT),
            'full_name' => $name,
            'role' => $role,
            'status' => 'active',
            'google_sub' => 'admin-pwd-'.$id,
            'tos_accepted_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function context(User $user): array
    {
        $res = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $token = $res->getCookie(AuthService::SESSION_COOKIE_NAME, false)->getValue();

        return ['token' => $token, 'ctx' => app(AuthService::class)->validateSessionToken($token)];
    }

    private function download(string $token, string $classId)
    {
        $this->flushSession();

        return $this->withCredentials()->withUnencryptedCookie(AuthService::SESSION_COOKIE_NAME, $token)
            ->get("/api/classes/{$classId}/export-grades");
    }

    public function test_the_lecturer_form_signs_in_with_email_and_password(): void
    {
        $this->get('/dosen/masuk')->assertOk()
            ->assertSee('action="/api/auth/login"', false)
            ->assertDontSee('dev-callback', false);

        $lecturer = $this->account('dosen', 'Dosen Pengampu');
        $this->postJson('/api/auth/login', ['email' => $lecturer->email, 'password' => self::PASSWORD])
            ->assertOk()->assertJson(['redirectTo' => '/dosen']);
        $this->postJson('/api/auth/login', ['email' => $lecturer->email, 'password' => 'salah-sama-sekali'])
            ->assertStatus(401);

        // A student signing in there keeps the student role and its home.
        $student = $this->account('mahasiswa', 'Mahasiswa Biasa');
        $this->postJson('/api/auth/login', ['email' => $student->email, 'password' => self::PASSWORD])
            ->assertOk()->assertJson(['redirectTo' => '/']);
    }

    public function test_only_the_owning_lecturer_downloads_the_grade_sheet(): void
    {
        $owner = $this->context($this->account('dosen', 'Dosen Pemilik'));
        $other = $this->context($this->account('dosen', 'Dosen Lain'));
        $class = app(ClassService::class)->createClassForLecturer($owner['ctx'], ['name' => 'Kelas Nilai', 'period' => 'Genap 2026/2027']);

        $student = $this->account('mahasiswa', '=HYPERLINK("http://contoh.invalid")');
        $assistant = $this->account('asisten', 'Asisten Kelas');
        foreach ([[$student, 'mahasiswa'], [$assistant, 'asisten']] as [$member, $roleInClass]) {
            DB::table('class_memberships')->insert([
                'id' => (string) Str::uuid(),
                'correlation_id' => (string) Str::uuid(),
                'class_id' => $class['id'],
                'user_id' => $member->id,
                'role_in_class' => $roleInClass,
            ]);
        }

        $res = $this->download($owner['token'], $class['id'])->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $lines = array_values(array_filter(explode("\n", ltrim($res->getContent(), "\u{FEFF}"))));
        $this->assertCount(2, $lines);
        $this->assertStringStartsWith('Nama,Email,', $lines[0]);
        $row = str_getcsv($lines[1], ',', '"', '');
        $this->assertSame('\'=HYPERLINK("http://contoh.invalid")', $row[0]);
        $this->assertSame($student->email, $row[1]);
        $this->assertSame('0', end($row));

        $this->assertDatabaseHas('learning_events', ['event_type' => 'nilai_diunduh', 'user_id' => $owner['ctx']['user']['id']]);

        foreach ([$other, $this->context($assistant), $this->context($student)] as $outsider) {
            $this->download($outsider['token'], $class['id'])->assertStatus(403)->assertDontSee($student->email);
        }
        $this->assertSame(1, DB::table('learning_events')->where('event_type', 'nilai_diunduh')->count());
    }
}

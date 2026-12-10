<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Tests\Support\SyncsBundledChallenges;
use Tests\IsolatedTestCase;

class DemoStudentSeederTest extends IsolatedTestCase
{
    use SyncsBundledChallenges;
    public function test_demo_seeder_creates_accessible_student_accounts_with_password(): void
    {
        $this->seed(DemoSeeder::class);

        // 1. Mahasiswa demo utama
        $demoStudent = DB::table('users')->where('email', 'mahasiswa.demo@kampus.ac.id')->first();
        $this->assertNotNull($demoStudent, 'Akun mahasiswa.demo@kampus.ac.id harus ada.');
        $this->assertSame('Mahasiswa Demo', $demoStudent->full_name);
        $this->assertSame('mahasiswa', $demoStudent->role);
        $this->assertSame('active', $demoStudent->status);
        $this->assertNotNull($demoStudent->password_hash, 'Password hash harus terisi.');
        $this->assertNotNull($demoStudent->email_verified_at, 'Email harus berstatus terverifikasi.');
        $this->assertNotNull($demoStudent->tos_accepted_at, 'Aturan main harus berstatus disetujui.');

        // Keanggotaan kelas
        $membership = DB::table('class_memberships')->where('user_id', $demoStudent->id)->first();
        $this->assertNotNull($membership, 'Mahasiswa demo harus terdaftar di kelas.');

        // 2. Login via password API
        $loginRes = $this->postJson('/api/auth/login', [
            'email' => 'mahasiswa.demo@kampus.ac.id',
            'password' => DemoSeeder::DEMO_STUDENT_PASSWORD,
        ]);

        $loginRes->assertStatus(200);
        $loginRes->assertJsonPath('ok', true);
        $loginRes->assertJsonPath('redirectTo', '/');
        $loginRes->assertCookie(AuthService::SESSION_COOKIE_NAME);

        // 3. Mahasiswa berprestasi (Ahmad Fauzi) juga bisa login dengan kata sandi demo
        $achieverLogin = $this->postJson('/api/auth/login', [
            'email' => 'ahmad.fauzi@mhs.kampus.ac.id',
            'password' => DemoSeeder::DEMO_STUDENT_PASSWORD,
        ]);

        $achieverLogin->assertStatus(200);
        $achieverLogin->assertJsonPath('ok', true);

        // 4. Mahasiswa ditangguhkan (Rizky) diarahkan ke halaman banding
        $suspendedLogin = $this->postJson('/api/auth/login', [
            'email' => 'rizky.kurniawan@mhs.kampus.ac.id',
            'password' => DemoSeeder::DEMO_STUDENT_PASSWORD,
        ]);

        $suspendedLogin->assertStatus(200);
        $suspendedLogin->assertJsonPath('ok', true);
        $suspendedLogin->assertJsonPath('redirectTo', '/banding');
    }

    public function test_database_seeder_sets_password_and_verified_email_on_student(): void
    {
        $this->seed(DatabaseSeeder::class);

        $student = DB::table('users')->where('email', 'nadia.pratama@mhs.kampus.ac.id')->first();
        $this->assertNotNull($student);
        $this->assertNotNull($student->password_hash);
        $this->assertNotNull($student->email_verified_at);

        $loginRes = $this->postJson('/api/auth/login', [
            'email' => 'nadia.pratama@mhs.kampus.ac.id',
            'password' => DatabaseSeeder::SEED_STUDENT_PASSWORD,
        ]);

        $loginRes->assertStatus(200);
        $loginRes->assertJsonPath('ok', true);
    }
}

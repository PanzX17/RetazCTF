import { execFileSync } from "node:child_process";
import path from "node:path";
import { testDatabaseName } from "./db";

/**
 * Creates a fresh student on every run (the specs record permanent per-user state) in the *_test database with an open session and exposes the raw
 * token as KANCIL_E2E_SESSION_TOKEN, so the modul-* and alur-lengkap specs run instead of skipping.
 * The three challenges the Jelaskan and Perbaiki specs need are marked finished for that student.
 * A token passed in from outside wins.
 */
export default function globalSetup(): void {
  if (process.env.KANCIL_E2E_SESSION_TOKEN) return;
  const code = `
$email = 'e2e.modul.' . bin2hex(random_bytes(4)) . '@mhs.kampus.ac.id';
$u = DB::table('users')->where('email', $email)->first();
$id = $u ? $u->id : (string) Illuminate\\Support\\Str::uuid();
if (! $u) {
  DB::table('users')->insert([
    'id' => $id, 'email' => $email, 'full_name' => 'Penguji E2E', 'role' => 'mahasiswa',
    'status' => 'active', 'skill_level' => 'Pemula', 'email_verified_at' => now(),
    'tos_accepted_at' => now(), 'research_consent' => 0,
    'research_pseudonym' => app(App\\Services\\CryptoService::class)->deriveResearchPseudonym($id),
    'correlation_id' => (string) Illuminate\\Support\\Str::uuid(),
  ]);
}
foreach (['02-pencarian-pantul-xss', '03-dokumen-idor', '04-masuk-tanpa-sandi-sqli'] as $cid) {
  if (! DB::table('user_scores')->where('user_id', $id)->where('challenge_id', $cid)->exists()) {
    DB::table('user_scores')->insert([
      'id' => (string) Illuminate\\Support\\Str::uuid(), 'user_id' => $id, 'challenge_id' => $cid,
      'base_points' => 100, 'final_score' => 100, 'solved_at' => now(),
      'correlation_id' => (string) Illuminate\\Support\\Str::uuid(),
    ]);
  }
}
$s = app(App\\Services\\AuthService::class)->createSession(['userId' => $id]);
echo 'E2E_TOKEN=' . ($s['rawToken'] ?? $s['token'] ?? '');
`;
  const out = execFileSync("/usr/bin/php8.4", ["artisan", "tinker", `--execute=${code}`], {
    cwd: path.resolve(__dirname, "../.."),
    env: { ...process.env, DB_DATABASE: testDatabaseName() },
    encoding: "utf8",
  });
  const match = /E2E_TOKEN=([A-Za-z0-9_-]+)/.exec(out);
  if (match) process.env.KANCIL_E2E_SESSION_TOKEN = match[1];
}

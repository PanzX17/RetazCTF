import { execFileSync } from "node:child_process";
import path from "node:path";

// E2E fixtures go through artisan, pinned to a database whose name ends in "_test".
// The legacy src/db helper reads DATABASE_URL (the dev database), so it must not be used here.
const WEB_ROOT = path.resolve(__dirname, "../..");

export function testDatabaseName(): string {
  const name = process.env.DB_DATABASE ?? "kancil_test";
  if (!name.endsWith("_test")) {
    throw new Error(
      `Refusing to run E2E fixtures against "${name}": the database name must end in _test.`,
    );
  }
  return name;
}

export function tinker(code: string): void {
  execFileSync("/usr/bin/php8.4", ["artisan", "tinker", `--execute=${code}`], {
    cwd: WEB_ROOT,
    env: { ...process.env, DB_DATABASE: testDatabaseName() },
    stdio: "pipe",
  });
}

export function clearRateLimits(): void {
  tinker("DB::table('rate_limits')->delete();");
}

export function markEmailVerified(email: string): void {
  tinker(
    `DB::table('users')->where('email', ${JSON.stringify(email)})->update(['email_verified_at' => now()]);`,
  );
}

/** Gives an existing user a known password and a verified address so the password form can be used. */
export function setLoginPassword(email: string, password: string): void {
  tinker(
    `DB::table('users')->where('email', ${JSON.stringify(email)})->update(['password_hash' => password_hash(${JSON.stringify(password)}, PASSWORD_DEFAULT), 'email_verified_at' => now()]);`,
  );
}

export function deleteClassesByPrefix(prefix: string): void {
  tinker(`DB::table('classes')->where('name', 'like', ${JSON.stringify(prefix + "%")})->delete();`);
}

export function suspendUserByEmail(email: string, reason: string): void {
  tinker(
    `DB::table('users')->where('email', ${JSON.stringify(email)})->update(['status' => 'suspended', 'suspension_reason' => ${JSON.stringify(reason)}, 'suspended_until' => now()->addMinutes(15)]);`,
  );
}

export function unsuspendUserByEmail(email: string): void {
  tinker(
    `DB::table('users')->where('email', ${JSON.stringify(email)})->update(['status' => 'active', 'suspension_reason' => null, 'suspended_until' => null]);`,
  );
}

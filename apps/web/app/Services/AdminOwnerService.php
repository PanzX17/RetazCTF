<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Moves admin ownership to another address. Server-side only (artisan).
 *
 * The old admin is demoted and loses every credential and session, so there is
 * never more than one admin. The new owner gets no TOTP secret here and must
 * enroll one with `admin:recover`.
 */
class AdminOwnerService
{
    public function __construct(
        private readonly CryptoService $crypto,
        private readonly AdminAuditService $audit,
    ) {}

    /**
     * @return array{new_user_id: string, demoted_emails: list<string>, created: bool}
     */
    public function transferTo(string $email): array
    {
        $email = strtolower(trim($email));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Alamat email tidak valid.');
        }

        $result = DB::transaction(function () use ($email): array {
            $demoted = [];
            $oldAdmins = DB::table('users')
                ->where('role', 'admin')
                ->where('email', '<>', $email)
                ->lockForUpdate()
                ->get(['id', 'email']);

            foreach ($oldAdmins as $old) {
                $demoted[] = (string) $old->email;
                $this->wipeCredentials((string) $old->id);
                DB::table('users')->where('id', $old->id)->update([
                    'role' => 'mahasiswa',
                    'mfa_enabled' => 0,
                    'mfa_secret_encrypted' => null,
                ]);
            }

            $existing = DB::table('users')->where('email', $email)->lockForUpdate()->first();
            $created = false;

            if ($existing === null) {
                $id = (string) Str::uuid();
                $now = now()->utc()->format('Y-m-d H:i:s.v');
                DB::table('users')->insert([
                    'id' => $id,
                    'correlation_id' => (string) Str::uuid(),
                    'email' => $email,
                    'email_verified_at' => $now,
                    'full_name' => explode('@', $email)[0],
                    'role' => 'admin',
                    'status' => 'active',
                    'skill_level' => 'Pemula',
                    'tos_accepted_at' => $now,
                    'research_pseudonym' => $this->crypto->deriveResearchPseudonym($id),
                    'mfa_enabled' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $created = true;
            } else {
                $id = (string) $existing->id;
                $this->wipeCredentials($id);
                DB::table('users')->where('id', $id)->update([
                    'role' => 'admin',
                    'status' => 'active',
                    'suspended_until' => null,
                    'suspension_reason' => null,
                    'mfa_enabled' => 0,
                    'mfa_secret_encrypted' => null,
                ]);
            }

            return ['new_user_id' => $id, 'demoted_emails' => $demoted, 'created' => $created];
        });

        $this->audit->record([
            'actor_id' => 'system',
            'actor_email' => 'artisan@server.local',
            'operational_mode' => 'harian',
            'action' => 'admin_owner_changed',
            'target_type' => 'user',
            'target_id' => $result['new_user_id'],
            'details' => [
                'new_owner_email' => $email,
                'demoted_emails' => $result['demoted_emails'],
                'created' => $result['created'],
            ],
        ]);

        return $result;
    }

    /**
     * Remove sessions, second TOTP devices and recovery codes of a user.
     */
    public function wipeCredentials(string $userId): void
    {
        DB::table('sessions')->where('user_id', $userId)->delete();

        foreach (['admin_totp_devices', 'admin_recovery_codes'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->where('user_id', $userId)->delete();
            }
        }
    }
}

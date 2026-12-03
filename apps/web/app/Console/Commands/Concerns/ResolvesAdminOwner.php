<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

use App\Services\AdminOwnerService;
use App\Support\AdminOwner;
use Illuminate\Support\Facades\DB;

trait ResolvesAdminOwner
{
    /**
     * @return array{id: string, email: string}|null
     */
    protected function resolveOwner(bool $createIfMissing = false): ?array
    {
        $email = AdminOwner::email();
        if ($email === null) {
            $this->error('ADMIN_OWNER_EMAIL belum diisi di .env.');

            return null;
        }

        $row = DB::table('users')->where('email', $email)->where('role', 'admin')->first();
        if ($row === null && $createIfMissing) {
            app(AdminOwnerService::class)->transferTo($email);
            $row = DB::table('users')->where('email', $email)->where('role', 'admin')->first();
        }

        if ($row === null) {
            $this->error('Akun admin untuk '.$email.' belum ada. Jalankan: php artisan admin:recover');

            return null;
        }

        return ['id' => (string) $row->id, 'email' => (string) $row->email];
    }

    /**
     * @param  list<string>  $codes
     */
    protected function printRecoveryCodes(array $codes): void
    {
        $this->newLine();
        $this->warn('Kode pemulihan sekali pakai. Simpan di tempat aman sekarang; tidak akan ditampilkan lagi.');
        foreach ($codes as $code) {
            $this->line('  '.$code);
        }
        $this->newLine();
    }
}

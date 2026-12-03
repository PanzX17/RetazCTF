<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ResolvesAdminOwner;
use App\Services\AdminMfaService;
use Illuminate\Console\Command;
use RuntimeException;

class AdminTotpAddCommand extends Command
{
    use ResolvesAdminOwner;

    protected $signature = 'admin:totp-add {label : Nama perangkat, mis. "ponsel cadangan"} {--replace : Ganti perangkat kedua yang ada}';

    protected $description = 'Daftarkan perangkat TOTP kedua untuk admin (hanya lewat server)';

    public function handle(AdminMfaService $mfa): int
    {
        $owner = $this->resolveOwner();
        if ($owner === null) {
            return self::FAILURE;
        }

        try {
            $result = $mfa->addDevice($owner['id'], (string) $this->argument('label'), (bool) $this->option('replace'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Perangkat TOTP kedua terdaftar.');
        $this->line('Rahasia TOTP : '.$result['secret']);
        $this->line('URI aplikasi : '.$result['uri']);
        $this->warn('Tambahkan ke aplikasi autentikator sekarang; rahasia ini tidak akan ditampilkan lagi.');

        return self::SUCCESS;
    }
}

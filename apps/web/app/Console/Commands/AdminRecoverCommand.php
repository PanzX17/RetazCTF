<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ResolvesAdminOwner;
use App\Services\AdminMfaService;
use Illuminate\Console\Command;

class AdminRecoverCommand extends Command
{
    use ResolvesAdminOwner;

    protected $signature = 'admin:recover {--force : Lewati konfirmasi}';

    protected $description = 'Pulihkan akses admin di server: TOTP baru, kode pemulihan baru, semua sesi dicabut';

    public function handle(AdminMfaService $mfa): int
    {
        $owner = $this->resolveOwner(createIfMissing: true);
        if ($owner === null) {
            return self::FAILURE;
        }

        if (! $this->option('force')) {
            $this->warn('Semua sesi, perangkat TOTP kedua, dan kode pemulihan lama untuk '.$owner['email'].' akan dihapus.');
            if (! $this->confirm('Lanjutkan?')) {
                $this->line('Dibatalkan.');

                return self::FAILURE;
            }
        }

        $result = $mfa->recover($owner['id']);

        $this->info('Akses admin dipulihkan untuk '.$owner['email'].'.');
        $this->newLine();
        $this->line('Rahasia TOTP : '.$result['secret']);
        $this->line('URI aplikasi : '.$result['uri']);
        $this->warn('Tambahkan ke aplikasi autentikator sekarang; rahasia ini tidak akan ditampilkan lagi.');
        $this->printRecoveryCodes($result['codes']);

        return self::SUCCESS;
    }
}

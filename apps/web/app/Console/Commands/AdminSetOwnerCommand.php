<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\AdminOwnerService;
use App\Support\AdminOwner;
use Illuminate\Console\Command;
use InvalidArgumentException;

class AdminSetOwnerCommand extends Command
{
    protected $signature = 'admin:set-owner {email : Alamat email pemilik baru} {--force : Lewati konfirmasi}';

    protected $description = 'Pindahkan kepemilikan admin ke alamat lain (mencabut semua sesi dan kredensial pemilik lama)';

    public function handle(AdminOwnerService $service): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        if (! $this->option('force')) {
            $this->warn('Pemilik admin lama akan diturunkan, semua sesi dan kode pemulihannya dihapus.');
            if (! $this->confirm("Jadikan {$email} sebagai satu-satunya admin?")) {
                $this->line('Dibatalkan.');

                return self::FAILURE;
            }
        }

        try {
            $result = $service->transferTo($email);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Kepemilikan dipindahkan ke '.$email.'.');
        foreach ($result['demoted_emails'] as $demoted) {
            $this->line('Diturunkan: '.$demoted);
        }

        if (! AdminOwner::isOwner($email)) {
            $this->warn("ADMIN_OWNER_EMAIL di .env belum bernilai {$email}. Ubah lalu jalankan: php artisan config:clear");
        }

        $this->line('Langkah berikutnya: php artisan admin:recover (membuat TOTP dan kode pemulihan baru).');

        return self::SUCCESS;
    }
}

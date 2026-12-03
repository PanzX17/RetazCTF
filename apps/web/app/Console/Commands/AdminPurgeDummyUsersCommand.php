<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\DummyUserService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AdminPurgeDummyUsersCommand extends Command
{
    /**
     * Nama dan tanda tangan perintah baris perintah.
     *
     * @var string
     */
    protected $signature = 'admin:purge-dummy {--force : Jalankan tanpa konfirmasi}';

    /**
     * Deskripsi perintah artisan.
     *
     * @var string
     */
    protected $description = 'Bersihkan akun dummy (alamat @example.test) beserta data terkaitnya; akun nyata tidak pernah disentuh';

    /**
     * Eksekusi perintah artisan.
     */
    public function handle(): int
    {
        $service = app(DummyUserService::class);
        $dummyUserIds = $service->dummyUserIds();

        $count = count($dummyUserIds);

        if ($count === 0) {
            $this->info('Basis data sudah bersih. Tidak ditemukan akun dummy.');

            return self::SUCCESS;
        }

        $this->warn("Ditemukan {$count} akun dummy untuk dibersihkan.");

        if (! $this->option('force') && ! $this->confirm('Apakah Anda yakin ingin menghapus seluruh akun dummy ini?')) {
            $this->info('Pembersihan dibatalkan.');

            return self::SUCCESS;
        }

        $service->purge($dummyUserIds);

        $remaining = DB::table('users')->count();
        $this->info("Berhasil membersihkan {$count} akun dummy. Total akun tersisa: {$remaining}.");

        return self::SUCCESS;
    }
}

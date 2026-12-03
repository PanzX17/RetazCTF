<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\ChallengeYamlSeeder;
use Illuminate\Console\Command;

class SeedYamlChallengesCommand extends Command
{
    protected $signature = 'kancil:seed-challenges {--dir= : Direktori berkas YAML tantangan}';

    protected $description = 'Memuat dan menyinkronkan berkas tantangan YAML ke database';

    public function handle(ChallengeYamlSeeder $seeder): int
    {
        $dir = $this->option('dir') ? (string) $this->option('dir') : null;
        $this->info('Memulai validasi dan seeding berkas tantangan YAML...');

        try {
            $count = $seeder->run($dir);
            $this->info("Berhasil memuat {$count} modul tantangan ke database.");

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Gagal memuat tantangan: '.$e->getMessage());

            return Command::FAILURE;
        }
    }
}

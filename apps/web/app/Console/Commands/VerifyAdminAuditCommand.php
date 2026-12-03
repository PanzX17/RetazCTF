<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\AdminAuditService;
use Illuminate\Console\Command;

class VerifyAdminAuditCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'audit:verify';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Verifikasi keutuhan rantai hash log audit administratif (tamper-evident audit chain)';

    public function handle(AdminAuditService $auditService): int
    {
        $this->info('Memulai verifikasi rantai hash tabel admin_audit...');

        $result = $auditService->verifyChain();

        if ($result['valid']) {
            $this->newLine();
            $this->components->info('STATUS: TERVERIFIKASI (TAMPER-FREE)');
            $this->table(
                ['Parameter', 'Nilai'],
                [
                    ['Total Entri Audit', (string) $result['total']],
                    ['Waktu Genesis', $result['genesis_time'] ?? '-'],
                    ['Hash Terakhir', $result['latest_hash'] ? substr($result['latest_hash'], 0, 16).'...' : '-'],
                    ['Integritas Rantai', '100% Utuh dan Sah'],
                ]
            );

            return Command::SUCCESS;
        }

        $this->newLine();
        $this->components->error('STATUS: MANIPULASI TERDETEKSI (TAMPER-DETECTED)');
        $this->table(
            ['Parameter', 'Nilai'],
            [
                ['Total Baris Diperiksa', (string) $result['total']],
                ['ID Baris Anomali', (string) $result['broken_id']],
                ['Kode Anomali', (string) $result['reason']],
                ['Keterangan', (string) $result['message']],
            ]
        );

        return Command::FAILURE;
    }
}

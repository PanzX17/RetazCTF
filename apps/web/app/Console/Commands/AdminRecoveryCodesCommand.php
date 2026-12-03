<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ResolvesAdminOwner;
use App\Services\AdminMfaService;
use Illuminate\Console\Command;

class AdminRecoveryCodesCommand extends Command
{
    use ResolvesAdminOwner;

    protected $signature = 'admin:recovery-codes';

    protected $description = 'Buat ulang 10 kode pemulihan sekali pakai untuk admin (kode lama tidak berlaku)';

    public function handle(AdminMfaService $mfa): int
    {
        $owner = $this->resolveOwner();
        if ($owner === null) {
            return self::FAILURE;
        }

        $this->printRecoveryCodes($mfa->regenerateRecoveryCodes($owner['id']));

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\IsolatedTestCase;

/**
 * T-04: backup/restore scripts read secrets from env only and fail closed.
 */
class BackupScriptsTest extends IsolatedTestCase
{
    private function scriptPath(string $name): string
    {
        return realpath(base_path('../../scripts')).'/'.$name;
    }

    /**
     * @param  array<string, string>  $env
     * @return array{int, string}
     */
    private function runScript(string $script, array $env, ?string $cwd = null): array
    {
        $proc = proc_open(
            ['bash', $this->scriptPath($script)],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $cwd ?? sys_get_temp_dir(),
            $env
        );
        $out = (string) stream_get_contents($pipes[1]).(string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($proc), $out];
    }

    public function test_backup_fails_when_encryption_key_is_missing(): void
    {
        [$code, $out] = $this->runScript('backup-db.sh', ['PATH' => '/usr/bin:/bin']);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('BACKUP_ENCRYPTION_KEY', $out);
    }

    public function test_restore_fails_when_encryption_key_is_missing(): void
    {
        [$code, $out] = $this->runScript('restore-db.sh', ['PATH' => '/usr/bin:/bin']);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('BACKUP_ENCRYPTION_KEY', $out);
    }

    public function test_backup_fails_and_leaves_no_file_when_mysqldump_fails(): void
    {
        $dir = sys_get_temp_dir().'/kancil-bk-'.bin2hex(random_bytes(4));
        mkdir($dir.'/bin', 0700, true);
        file_put_contents($dir.'/bin/mysqldump', "#!/bin/sh\necho 'mysqldump gagal' >&2\nexit 2\n");
        chmod($dir.'/bin/mysqldump', 0700);

        [$code, $out] = $this->runScript('backup-db.sh', [
            'PATH' => $dir.'/bin:/usr/bin:/bin',
            'BACKUP_ENCRYPTION_KEY' => 'kunci-uji-rahasia-12345',
            'BACKUP_DIR' => $dir.'/out',
            'DB_DATABASE' => 'kancil_test',
        ]);

        $files = is_dir($dir.'/out') ? array_diff(scandir($dir.'/out') ?: [], ['.', '..']) : [];
        array_map('unlink', glob($dir.'/bin/*') ?: []);

        $this->assertSame(1, $code, $out);
        $this->assertSame([], array_values($files), 'Tidak boleh ada berkas cadangan bila dump gagal.');
        $this->assertStringNotContainsString('kunci-uji-rahasia-12345', $out);
    }

    public function test_backup_success_path_encrypts_and_leaves_no_plain_dump(): void
    {
        $dir = sys_get_temp_dir().'/kancil-bk-ok-'.bin2hex(random_bytes(4));
        mkdir($dir.'/bin', 0700, true);
        file_put_contents($dir.'/bin/mysqldump', "#!/bin/sh\necho 'CREATE TABLE contoh (id int);'\n");
        chmod($dir.'/bin/mysqldump', 0700);
        $key = 'kunci-uji-rahasia-67890';

        [$code, $out] = $this->runScript('backup-db.sh', [
            'PATH' => $dir.'/bin:/usr/bin:/bin',
            'BACKUP_ENCRYPTION_KEY' => $key,
            'BACKUP_DIR' => $dir.'/out',
            'DB_DATABASE' => 'kancil_test',
        ]);

        $files = array_values(array_diff(scandir($dir.'/out') ?: [], ['.', '..']));
        $enc = array_values(array_filter($files, fn ($f) => str_ends_with($f, '.sql.enc')));
        $plain = array_values(array_filter($files, fn ($f) => str_ends_with($f, '.sql')));

        $this->assertSame(0, $code, $out);
        $this->assertCount(1, $enc);
        $this->assertSame([], $plain, 'Dump polos tidak boleh tertinggal.');
        $this->assertStringNotContainsString($key, $out);

        $decrypted = (string) shell_exec(
            'BK_KEY='.escapeshellarg($key).' openssl enc -d -aes-256-cbc -pbkdf2 -iter 100000 -pass env:BK_KEY -in '
            .escapeshellarg($dir.'/out/'.$enc[0]).' 2>/dev/null'
        );
        $this->assertStringContainsString('CREATE TABLE contoh', $decrypted);

        array_map('unlink', glob($dir.'/out/*') ?: []);
        array_map('unlink', glob($dir.'/bin/*') ?: []);
    }

    public function test_scripts_do_not_embed_secrets_or_pass_them_on_the_command_line(): void
    {
        foreach (['backup-db.sh', 'restore-db.sh'] as $name) {
            $src = (string) file_get_contents($this->scriptPath($name));
            $this->assertStringNotContainsString('kancil_backup_master_key', $src, $name);
            $this->assertStringNotContainsString('pass:"', $src, "{$name}: kunci enkripsi tidak boleh di argumen CLI");
            $this->assertDoesNotMatchRegularExpression('/-p\$\{?DB_PASS/', $src, "{$name}: sandi DB tidak boleh di argumen CLI");
            $this->assertStringContainsString('MYSQL_PWD', $src, $name);
            $this->assertMatchesRegularExpression('/-pass\s+env:/', $src, $name);
            $this->assertStringNotContainsString('apps/web/migrations', $src, "{$name}: tanpa fallback diam-diam");
        }
    }

    public function test_no_backup_file_is_tracked_by_git(): void
    {
        $root = realpath(base_path('../..'));
        $tracked = (string) shell_exec('git -C '.escapeshellarg((string) $root).' ls-files backups/');

        $this->assertSame('', trim($tracked));
    }
}

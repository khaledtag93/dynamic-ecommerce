<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class CreateDatabaseSnapshotCommand extends Command
{
    protected $signature = 'database:snapshot
                            {path : Destination SQL file path}
                            {--force : Overwrite an existing snapshot file}';

    protected $description = 'Create a production-safe MySQL snapshot using mysqldump before deployment migrations';

    public function handle(): int
    {
        $connection = DB::connection();
        $config = $connection->getConfig();

        if (($config['driver'] ?? null) !== 'mysql') {
            $this->error('Database snapshots currently support MySQL connections only.');

            return self::FAILURE;
        }

        $database = trim((string) ($config['database'] ?? ''));
        $username = (string) ($config['username'] ?? '');

        if ($database === '' || $username === '') {
            $this->error('Database name/username are missing from the active MySQL connection.');

            return self::FAILURE;
        }

        try {
            if ((string) $connection->selectOne('SELECT DATABASE() AS db')->db !== $database) {
                $this->error('Connected database does not match the configured snapshot target.');
                return self::FAILURE;
            }
        } catch (\Throwable) {
            $this->error('Unable to verify connected database identity.');
            return self::FAILURE;
        }

        $path = (string) $this->argument('path');

        if (! str_starts_with($path, DIRECTORY_SEPARATOR)) {
            $path = base_path($path);
        }

        $directory = dirname($path);
        File::ensureDirectoryExists($directory);

        if (is_link($path) || (file_exists($path) && ! is_file($path))) {
            $this->error('Snapshot target must be a regular file, not a symlink or directory.');
            return self::FAILURE;
        }
        if (File::exists($path) && ! $this->option('force')) {
            $this->error('Snapshot already exists: '.$path);
            return self::FAILURE;
        }

        $binary = trim((string) config('deploy.database_backup.binary', 'mysqldump'));

        if ($binary === '') {
            $this->error('mysqldump binary is not configured.');

            return self::FAILURE;
        }

        // Allocate in the destination directory for atomic same-filesystem publication.
        $temporary = tempnam($directory, '.flowra-snapshot-');
        if ($temporary === false || realpath(dirname($temporary)) !== realpath($directory)) {
            if (is_string($temporary)) @unlink($temporary);
            $this->error('Unable to allocate private snapshot in the destination directory.');
            return self::FAILURE;
        }
        if (! chmod($temporary, 0600)) {
            @unlink($temporary);
            $this->error('Unable to protect temporary snapshot.');
            return self::FAILURE;
        }

        $command = [
            $binary,
            '--single-transaction',
            '--quick',
            '--skip-lock-tables',
            '--no-tablespaces',
            '--default-character-set=utf8mb4',
            '--user='.$username,
            '--result-file='.$temporary,
        ];

        $socket = trim((string) ($config['unix_socket'] ?? ''));

        if ($socket !== '') {
            $command[] = '--socket='.$socket;
        } else {
            $command[] = '--host='.(string) ($config['host'] ?? '127.0.0.1');
            $command[] = '--port='.(string) ($config['port'] ?? '3306');
            $command[] = '--protocol=TCP';
        }

        $command[] = $database;

        $environment = [];

        if (($config['password'] ?? '') !== '') {
            // Keep the password out of the process command line.
            $environment['MYSQL_PWD'] = (string) $config['password'];
        }

        $process = new Process(
            $command,
            base_path(),
            $environment,
            null,
            max(30, (int) config('deploy.database_backup.timeout_seconds', 300))
        );

        try {
            $process->run();
            clearstatcache(true, $temporary);
            if (! $process->isSuccessful() || ! is_file($temporary) || filesize($temporary) <= 0
                || ! chmod($temporary, 0600)) {
                $this->error('Database snapshot failed or produced no usable private file.');
                return self::FAILURE;
            }
            $digest = hash_file('sha256', $temporary);
            if ($digest === false) {
                $this->error('Database snapshot digest could not be computed.');
                return self::FAILURE;
            }
            // Recheck symlinks and use atomic no-clobber publication unless force was explicit.
            if (is_link($path) || ($this->option('force') ? ! @rename($temporary, $path) : ! @link($temporary, $path))) {
                $this->error('Snapshot publication failed; previous snapshot was retained.');
                return self::FAILURE;
            }
        } catch (\Throwable) {
            $this->error('Database snapshot failed before publication.');
            return self::FAILURE;
        } finally {
            if (is_file($temporary)) @unlink($temporary);
        }

        $this->info('Database snapshot created successfully.');
        $this->line('Path: '.$path);
        $this->line('Size: '.number_format((int) File::size($path)).' bytes');
        $this->line('SHA-256: '.$digest);

        return self::SUCCESS;
    }
}

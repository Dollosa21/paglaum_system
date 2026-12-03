<?php

namespace App\Http\Controllers;

use Illuminate\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Throwable;

class DatabaseBackupController extends Controller
{
    private const BACKUP_PREFIX = "PAGLAUM_DATABASE_BACKUP_V1\n";

    public function export(Request $request)
    {
        abort_unless($request->user()?->role === 'administrator', 403);

        try {
            $path = $this->createEncryptedBackup();
        } catch (Throwable $exception) {
            Log::error('Database backup failed.', ['exception' => $exception]);
            return response()->json(['message' => 'The database backup could not be created. Check the server log for details.'], 500);
        }

        return Storage::disk('local')->download($path, basename($path), [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function restore(Request $request): JsonResponse
    {
        abort_unless($request->user()?->role === 'administrator', 403);
        $validated = $request->validate([
            'file' => 'required|file|max:102400',
            'confirm' => 'required|accepted',
        ]);
        $uploaded = $validated['file'];
        abort_unless(str_ends_with(strtolower($uploaded->getClientOriginalName()), '.enc'), 422, 'Select a valid encrypted Paglaum backup file.');

        try {
            $encrypted = file_get_contents($uploaded->getRealPath());
            if (! is_string($encrypted)) abort(422, 'The selected backup could not be read.');
            $contents = Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return response()->json(['message' => 'This backup is invalid or was encrypted with a different application key.'], 422);
        }

        if (! str_starts_with($contents, self::BACKUP_PREFIX)) {
            return response()->json(['message' => 'This file is not a valid Paglaum database backup.'], 422);
        }

        $sql = substr($contents, strlen(self::BACKUP_PREFIX));
        if (trim($sql) === '') return response()->json(['message' => 'The selected backup contains no database data.'], 422);

        try {
            $safetyBackup = $this->createEncryptedBackup();
            $disk = Storage::disk('local');
            $restorePath = 'backups/restore_' . bin2hex(random_bytes(8)) . '.sql';
            try {
                if (! $disk->put($restorePath, $sql)) throw new \RuntimeException('Unable to write the temporary restore file.');
                $absolutePath = $disk->path($restorePath);
                if (function_exists('chmod')) @chmod($absolutePath, 0600);
                $stream = fopen($absolutePath, 'rb');
                if ($stream === false) throw new \RuntimeException('Unable to open the temporary restore file.');
                try {
                    $process = new Process($this->mysqlCommand(), base_path(), $this->clientEnvironment(), null, 300);
                    $process->setInput($stream);
                    $process->mustRun();
                } finally {
                    fclose($stream);
                }
            } finally {
                $disk->delete($restorePath);
            }

            return response()->json([
                'message' => 'Database restore completed. Sign in again if the restored account data requires it.',
                'safety_backup' => basename($safetyBackup),
            ]);
        } catch (Throwable $exception) {
            Log::error('Database restore failed.', ['exception' => $exception]);
            return response()->json(['message' => 'The database restore failed. A pre-restore backup was retained when it could be created. Check the server log for details.'], 500);
        }
    }

    private function createEncryptedBackup(): string
    {
        $connection = $this->databaseConnection();
        $disk = Storage::disk('local');
        $disk->makeDirectory('backups');
        if (function_exists('chmod')) @chmod($disk->path('backups'), 0700);
        $database = preg_replace('/[^A-Za-z0-9_.-]+/', '_', (string) $connection['database']);
        $stamp = now()->format('Ymd_His') . '_' . bin2hex(random_bytes(3));
        $plainPath = 'backups/' . $database . '_' . $stamp . '.sql';
        $encryptedPath = $plainPath . '.enc';
        $absolutePath = $disk->path($plainPath);

        try {
            $process = new Process($this->dumpCommand($absolutePath), base_path(), $this->clientEnvironment(), null, 300);
            $process->mustRun();
            if (! is_file($absolutePath) || filesize($absolutePath) < 1) {
                throw new \RuntimeException('The database dump is empty.');
            }

            $dump = file_get_contents($absolutePath);
            if (! is_string($dump) || $dump === '') throw new \RuntimeException('Unable to read the database dump.');
            if (! $disk->put($encryptedPath, Crypt::encryptString(self::BACKUP_PREFIX . $dump))) {
                throw new \RuntimeException('Unable to save the encrypted database dump.');
            }
            if (function_exists('chmod')) @chmod($disk->path($encryptedPath), 0600);

            return $encryptedPath;
        } finally {
            $disk->delete($plainPath);
        }
    }

    private function databaseConnection(): array
    {
        $driver = config('database.default');
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            throw new \RuntimeException('Encrypted backups currently require a MySQL or MariaDB connection.');
        }
        return config('database.connections.' . $driver);
    }

    private function clientEnvironment(): array
    {
        $connection = $this->databaseConnection();
        return ['MYSQL_PWD' => (string) ($connection['password'] ?? '')];
    }

    private function dumpCommand(string $outputPath): array
    {
        $connection = $this->databaseConnection();
        return array_merge([
            $this->binary('mysqldump', 'DB_DUMP_BINARY'),
            '--host=' . $connection['host'],
            '--port=' . $connection['port'],
            '--user=' . $connection['username'],
            '--default-character-set=utf8mb4',
            '--single-transaction',
            '--quick',
            '--skip-lock-tables',
            '--routines',
            '--triggers',
            '--events',
            '--result-file=' . $outputPath,
        ], array_filter([! empty($connection['unix_socket']) ? '--socket=' . $connection['unix_socket'] : null]), [(string) $connection['database']]);
    }

    private function mysqlCommand(): array
    {
        $connection = $this->databaseConnection();
        return array_merge([
            $this->binary('mysql', 'DB_MYSQL_BINARY'),
            '--host=' . $connection['host'],
            '--port=' . $connection['port'],
            '--user=' . $connection['username'],
            '--default-character-set=utf8mb4',
        ], array_filter([! empty($connection['unix_socket']) ? '--socket=' . $connection['unix_socket'] : null]), [(string) $connection['database']]);
    }

    private function binary(string $name, string $environmentKey): string
    {
        $configured = env($environmentKey);
        if (is_string($configured) && $configured !== '') return $configured;

        $xamppPath = 'C:\\xampp\\mysql\\bin\\' . $name . '.exe';
        return PHP_OS_FAMILY === 'Windows' && is_file($xamppPath) ? $xamppPath : $name;
    }
}

<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use PharData;
use RuntimeException;

/**
 * Sauvegardes de production (lot D) : SQLite (instantané existant) ou PostgreSQL (pg_dump), fichiers privés et publics,
 * manifeste SHA-256, puis archive chiffrée par clé publique. Le serveur ne peut pas relire ce qu'il a chiffré.
 */
final class DatabaseBackups
{
    public const EXTENSION = '.tar.uskbk';

    private const FILES = ['private', 'public'];

    public function __construct(private SqliteBackups $sqlite) {}

    /** @return array{directory: string, engine: string, tables: int, files: int} sauvegarde en clair, à sceller ensuite */
    public function create(string $root): array
    {
        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') {
            $result = $this->sqlite->create($root);

            return ['directory' => $result['directory'], 'engine' => 'sqlite', 'tables' => $result['tables'], 'files' => $result['files']];
        }
        if ($driver !== 'pgsql') {
            throw new RuntimeException("Moteur {$driver} non pris en charge par usk:backup.");
        }

        return $this->postgres($root);
    }

    /** Chiffre la sauvegarde, écrit l'empreinte du fichier chiffré et efface la copie en clair. */
    public function seal(string $directory, string $publicKey): string
    {
        $tar = $directory.'.tar';
        $target = $directory.self::EXTENSION;
        try {
            (new PharData($tar))->buildFromDirectory($directory);
            BackupVault::encrypt($tar, $target, $publicKey);
            File::put($target.'.sha256', hash_file('sha256', $target).'  '.basename($target)."\n");
        } catch (\Throwable $exception) {
            File::delete([$target, $target.'.sha256']);
            throw $exception;
        } finally {
            File::delete($tar);
            File::deleteDirectory($directory);
        }

        return $target;
    }

    /**
     * Déchiffre une sauvegarde dans un dossier neuf et contrôle son manifeste (machine isolée, clé secrète hors ligne).
     *
     * @return array{directory: string, engine: string, files: int}
     */
    public function open(string $file, string $target, string $secretKey): array
    {
        if (file_exists($target)) {
            throw new RuntimeException('La destination existe déjà. Choisissez un emplacement neuf : aucune donnée n’est jamais remplacée.');
        }
        $sidecar = $file.'.sha256';
        if (is_file($sidecar) && ! hash_equals(strtok((string) file_get_contents($sidecar), ' '), hash_file('sha256', $file))) {
            throw new RuntimeException('Sauvegarde altérée : son empreinte ne correspond plus au fichier .sha256.');
        }
        $tar = sys_get_temp_dir().DIRECTORY_SEPARATOR.'usk-open-'.bin2hex(random_bytes(6)).'.tar';
        try {
            BackupVault::decrypt($file, $tar, $secretKey);
            File::makeDirectory($target, 0700, true);
            (new PharData($tar))->extractTo($target);
        } finally {
            File::delete($tar);
        }
        $manifest = json_decode((string) @file_get_contents($target.'/manifest.json'), true);
        if (! is_array($manifest) || ! is_array($manifest['sha256'] ?? null)) {
            throw new RuntimeException('Sauvegarde incomplète : manifest.json absent ou illisible.');
        }
        foreach ($manifest['sha256'] as $name => $hash) {
            if (str_contains($name, '..') || ! is_file($target.'/'.$name) || ! hash_equals($hash, hash_file('sha256', $target.'/'.$name))) {
                throw new RuntimeException('Sauvegarde altérée : '.$name);
            }
        }

        return ['directory' => $target, 'engine' => $manifest['engine'] ?? 'sqlite', 'files' => count($manifest['sha256']) - 1];
    }

    /** Lit la table des matières d'un dump PostgreSQL : prouve qu'il est exploitable par pg_restore. */
    public function inspectDump(string $dump): int
    {
        $list = Process::timeout(600)->run([config('backup.pg_restore'), '--list', $dump]);
        if (! $list->successful()) {
            throw new RuntimeException('pg_restore ne sait pas lire le dump : '.trim($list->errorOutput()));
        }

        return substr_count($list->output(), 'TABLE DATA');
    }

    /** @return array{directory: string, engine: string, tables: int, files: int} */
    private function postgres(string $root): array
    {
        $db = config('database.connections.'.config('database.default'));
        $directory = rtrim($root, '/\\').DIRECTORY_SEPARATOR.'usk-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(3));
        File::makeDirectory($directory, 0700, true);
        try {
            $dump = $directory.'/database.pgdump';
            // Le mot de passe passe par l'environnement du processus, jamais par la ligne de commande (visible dans ps).
            $result = Process::timeout(3600)->env(array_filter([
                'PGPASSWORD' => (string) ($db['password'] ?? ''),
                'PGSSLMODE' => $db['sslmode'] ?? null,
            ], fn ($value) => $value !== null && $value !== ''))->run([
                config('backup.pg_dump'), '--format=custom', '--no-owner', '--no-privileges', '--file='.$dump,
                '--host='.($db['host'] ?? '127.0.0.1'), '--port='.($db['port'] ?? 5432), '--username='.($db['username'] ?? ''), (string) ($db['database'] ?? ''),
            ]);
            if (! $result->successful() || ! is_file($dump) || filesize($dump) === 0) {
                throw new RuntimeException('pg_dump a échoué : '.trim($result->errorOutput()));
            }
            $tables = $this->inspectDump($dump);
            $hashes = ['database.pgdump' => hash_file('sha256', $dump)];
            foreach (self::FILES as $disk) {
                $source = storage_path('app/'.$disk);
                if (is_dir($source)) {
                    foreach (File::allFiles($source) as $file) {
                        $relative = 'files/'.$disk.'/'.str_replace('\\', '/', $file->getRelativePathname());
                        File::ensureDirectoryExists(dirname($directory.'/'.$relative), 0700);
                        File::copy($file->getPathname(), $directory.'/'.$relative);
                        $hashes[$relative] = hash_file('sha256', $directory.'/'.$relative);
                    }
                }
            }
            File::put($directory.'/manifest.json', json_encode(['created_at' => now()->toIso8601String(), 'engine' => 'pgsql', 'table_data' => $tables, 'sha256' => $hashes],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        } catch (\Throwable $exception) {
            File::deleteDirectory($directory);
            throw $exception;
        }

        return ['directory' => $directory, 'engine' => 'pgsql', 'tables' => $tables, 'files' => count($hashes) - 1];
    }
}

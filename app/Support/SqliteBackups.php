<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use RuntimeException;

/** Sauvegarde cohérente à chaud d'une base SQLite et de ses fichiers, et restauration vers un emplacement neuf. */
final class SqliteBackups
{
    private const FILES = ['private', 'public'];

    /** @return array{directory: string, tables: int, rows: int, files: int} */
    public function create(string $root): array
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Cette commande concerne SQLite. Utilisez l’outil de sauvegarde de votre moteur de base de données.');
        }
        $directory = rtrim($root, '/\\').DIRECTORY_SEPARATOR.'usk-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(3));
        File::makeDirectory($directory, 0700, true);
        try {
            $database = $directory.DIRECTORY_SEPARATOR.'database.sqlite';
            // VACUUM INTO lit un instantané cohérent, journal WAL compris, sans interrompre l'application.
            $connection->getPdo()->prepare('VACUUM INTO ?')->execute([$database]);
            $tables = $this->inspect($database);
            $hashes = ['database.sqlite' => hash_file('sha256', $database)];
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
            File::put($directory.'/manifest.json', json_encode(['created_at' => now()->toIso8601String(), 'tables' => $tables, 'sha256' => $hashes],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        } catch (\Throwable $exception) {
            File::deleteDirectory($directory);
            throw $exception;
        }

        return ['directory' => $directory, 'tables' => count($tables), 'rows' => array_sum($tables), 'files' => count($hashes) - 1];
    }

    /** @return array{database: string, files: string, tables: int, rows: int} */
    public function restore(string $backup, string $target): array
    {
        $manifest = is_file($backup.'/manifest.json') ? json_decode(File::get($backup.'/manifest.json'), true) : null;
        if (! is_array($manifest) || ! isset($manifest['sha256']['database.sqlite'], $manifest['tables'])) {
            throw new RuntimeException('Sauvegarde incomplète : manifest.json absent ou illisible.');
        }
        if (file_exists($target)) {
            throw new RuntimeException('La destination existe déjà. Choisissez un emplacement neuf : aucune donnée n’est jamais remplacée.');
        }
        foreach ($manifest['sha256'] as $file => $hash) {
            if (str_contains($file, '..') || ! is_file($backup.'/'.$file) || ! hash_equals($hash, hash_file('sha256', $backup.'/'.$file))) {
                throw new RuntimeException('Sauvegarde altérée : '.$file);
            }
        }
        File::makeDirectory($target, 0700, true);
        foreach (array_keys($manifest['sha256']) as $file) {
            File::ensureDirectoryExists(dirname($target.'/'.$file), 0700);
            File::copy($backup.'/'.$file, $target.'/'.$file);
        }
        $tables = $this->inspect($target.'/database.sqlite');
        if ($tables != $manifest['tables']) {
            throw new RuntimeException('Le contenu restauré ne correspond pas au manifeste.');
        }

        return ['database' => $target.DIRECTORY_SEPARATOR.'database.sqlite', 'files' => $target.DIRECTORY_SEPARATOR.'files',
            'tables' => count($tables), 'rows' => array_sum($tables)];
    }

    /** @return array<string, int> */
    private function inspect(string $file): array
    {
        $pdo = new PDO('sqlite:'.$file, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        if ($pdo->query('PRAGMA integrity_check')->fetchColumn() !== 'ok' || $pdo->query('PRAGMA foreign_key_check')->fetch()) {
            throw new RuntimeException('Contrôle d’intégrité refusé.');
        }
        $tables = [];
        foreach ($pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) as $name) {
            $tables[$name] = (int) $pdo->query('SELECT COUNT(*) FROM "'.str_replace('"', '""', $name).'"')->fetchColumn();
        }

        return $tables;
    }
}

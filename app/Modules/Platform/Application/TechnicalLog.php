<?php

namespace App\Modules\Platform\Application;

use Illuminate\Support\Str;

/** Dernières entrées du journal technique, les plus récentes d'abord (lecture de la fin du fichier seulement). */
final class TechnicalLog
{
    public const LEVELS = ['error', 'warning', 'info'];

    /** @return list<array{at: string, level: string, message: string}> */
    public function latest(string $level = 'all', int $limit = 60): array
    {
        $file = storage_path('logs/laravel.log');
        if (! is_file($file)) {
            return [];
        }
        $handle = fopen($file, 'rb');
        $size = filesize($file);
        fseek($handle, max(0, $size - 400_000));
        $chunk = stream_get_contents($handle);
        fclose($handle);
        preg_match_all('/^\[(\d{4}-\d\d-\d\d[ T]\d\d:\d\d:\d\d)[^\]]*\] \w+\.(\w+): (.*)$/m', $chunk, $matches, PREG_SET_ORDER);
        $map = ['emergency' => 'error', 'alert' => 'error', 'critical' => 'error', 'error' => 'error', 'warning' => 'warning', 'notice' => 'info', 'info' => 'info', 'debug' => 'info'];

        return collect($matches)->reverse()->map(fn ($m) => ['at' => $m[1], 'level' => $map[strtolower($m[2])] ?? 'info', 'message' => Str::limit(trim($m[3]), 400)])
            ->when($level !== 'all', fn ($rows) => $rows->where('level', $level))->take($limit)->values()->all();
    }
}

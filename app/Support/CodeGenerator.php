<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Builds a short, stable code from a name, so users never have to invent one (« Licence en Droit » → « LD »). */
final class CodeGenerator
{
    private const SMALL_WORDS = ['de', 'du', 'des', 'la', 'le', 'les', 'en', 'et', 'l', 'd', 'a', 'au', 'aux', 'pour', 'sur'];

    public static function from(?string $name, string $table, int $max = 60, string $column = 'code'): string
    {
        $words = array_values(array_filter(preg_split('/[^A-Za-z0-9]+/', Str::ascii((string) $name)) ?: [],
            fn (string $word) => $word !== '' && ! in_array(strtolower($word), self::SMALL_WORDS, true)));
        $base = count($words) > 1
            ? implode('', array_map(fn (string $word) => ctype_digit($word) ? $word : $word[0], $words))
            : substr($words[0] ?? 'X', 0, 4);

        return self::unique(substr(strtoupper($base), 0, max(2, $max - 3)) ?: 'X', $table, $max, $column);
    }

    /** The given code, or the same with -2, -3… when it is already taken. */
    public static function unique(string $base, string $table, int $max = 60, string $column = 'code'): string
    {
        $base = substr(preg_replace('/[^A-Z0-9_.-]+/', '-', strtoupper(Str::ascii($base))), 0, $max);
        $code = $base;
        for ($suffix = 2; DB::table($table)->where($column, $code)->exists(); $suffix++) {
            $code = substr($base, 0, $max - strlen((string) $suffix) - 1).'-'.$suffix;
        }

        return $code;
    }
}

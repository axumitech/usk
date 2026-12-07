<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modules que le super administrateur peut mettre en pause pendant une réparation.
 * Une pause ferme les pages du module à tous les comptes sauf au super administrateur ; aucune donnée n'est touchée.
 */
final class PlatformModules
{
    /** clé => [nom, description, préfixes d'URL sous app/dashboard/] */
    public const MODULES = [
        'admissions' => ['Admissions', 'Candidatures, campagnes et examen des dossiers.', ['enrollments', 'admin/enrollments']],
        'finance' => ['Frais et paiements', 'Barèmes, versements, justificatifs et confirmations.', ['admin/finance', 'student/fees', 'student/transactions', 'student/payments']],
        'teaching' => ['Cours et horaires', 'Cours de l’année, horaires, présences et supports.', ['admin/schedule', 'admin/teaching', 'admin/course-catalog', 'teacher', 'student/courses', 'student/schedule', 'student/materials']],
        'results' => ['Évaluations et résultats', 'Évaluations, notes, jurys, publication et recours.', ['admin/assessments', 'admin/academic-results', 'admin/progression', 'student/results', 'student/evaluations']],
        'documents' => ['Documents et cartes', 'Attestations, relevés et cartes étudiantes.', ['admin/official-documents', 'admin/card-requests', 'student/documents']],
        'communication' => ['Annonces et actualités', 'Actualités du site et annonces aux étudiants.', ['admin/posts', 'student/announcements']],
    ];

    /** @return array<string, array{reason: string, paused_by: ?int, updated_at: string}> */
    public static function paused(): array
    {
        return Cache::remember('platform_module_pauses', 30, function () {
            if (! Schema::hasTable('platform_module_pauses')) {
                return [];
            }

            return DB::table('platform_module_pauses')->get()->keyBy('module')
                ->map(fn ($row) => ['reason' => $row->reason, 'paused_by' => $row->paused_by, 'updated_at' => (string) $row->updated_at])->all();
        });
    }

    public static function forPath(string $path): ?string
    {
        $path = trim($path, '/');
        if (! str_starts_with($path, 'app/dashboard/')) {
            return null;
        }
        $rest = substr($path, strlen('app/dashboard/'));
        foreach (self::MODULES as $key => [, , $prefixes]) {
            foreach ($prefixes as $prefix) {
                if ($rest === $prefix || str_starts_with($rest, $prefix.'/')) {
                    return $key;
                }
            }
        }

        return null;
    }

    public static function forget(): void
    {
        Cache::forget('platform_module_pauses');
    }
}

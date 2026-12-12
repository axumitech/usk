<?php

namespace App\Modules\Platform\Application;

use App\Models\AcademicStructure\University;
use Illuminate\Database\Eloquent\Builder;

/**
 * Seul point d'accès à « l'établissement servi par cette installation ».
 * En V1, une seule université est active (`context_key = 'current'`). Le jour où plusieurs établissements arrivent,
 * seule cette classe change (résolution par sous-domaine, par exemple) : le reste du code ne lit jamais `context_key`.
 * Un test d'architecture (InstitutionContextArchitectureTest) interdit toute autre lecture de cette colonne dans `app/`.
 */
final class InstitutionContext
{
    private const CURRENT = 'current';

    /** @return Builder<University> requête limitée à l'établissement courant, à compléter (lock, with, value...). */
    public static function query(): Builder
    {
        return self::constrain(University::query());
    }

    /**
     * Restreint une requête sur `universities` à l'établissement courant, par exemple dans un `whereHas('university', ...)`.
     *
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public static function constrain(Builder $query): Builder
    {
        return $query->where('context_key', self::CURRENT);
    }

    /** Nouvel établissement courant, non enregistré (première configuration de l'installation). */
    public static function newInstitution(): University
    {
        return new University(['context_key' => self::CURRENT]);
    }
}

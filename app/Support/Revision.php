<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Détecte qu'un contenu a été modifié par une autre personne entre l'ouverture et l'enregistrement du formulaire. */
final class Revision
{
    public static function of(?Model $model, array $except = []): string
    {
        $values = $model ? array_diff_key($model->getAttributes(), array_flip(['updated_at', ...$except])) : [];
        ksort($values);

        return hash('sha256', serialize(array_map(fn ($value) => $value === null ? null : (string) $value, $values)));
    }

    public static function check(?string $expected, ?Model $model, array $except = []): void
    {
        if ($expected !== null && ! hash_equals(self::of($model, $except), $expected)) {
            throw ValidationException::withMessages(['revision' => 'Ce contenu a été modifié par une autre personne depuis son ouverture. Rechargez la page avant d’enregistrer.']);
        }
    }
}

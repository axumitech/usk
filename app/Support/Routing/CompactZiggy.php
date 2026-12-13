<?php

namespace App\Support\Routing;

use Tighten\Ziggy\Ziggy;

/**
 * Les contraintes globales (Route::pattern) sont copiées par Laravel sur chaque route :
 * sans ce tri, chaque entrée Ziggy transportait les ~45 motifs et la liste dépassait 600 Ko.
 * On ne garde que les contraintes des paramètres présents dans l'URI de la route.
 */
final class CompactZiggy
{
    /** @return array<string, mixed> */
    public static function toArray(?Ziggy $ziggy = null): array
    {
        $data = ($ziggy ?? new Ziggy)->toArray();

        foreach ($data['routes'] as $name => $route) {
            if (empty($route['wheres'])) {
                continue;
            }
            $wheres = array_intersect_key($route['wheres'], array_flip($route['parameters'] ?? []));
            if ($wheres === []) {
                unset($data['routes'][$name]['wheres']);
            } else {
                $data['routes'][$name]['wheres'] = $wheres;
            }
        }

        return $data;
    }

    public static function toJson(?Ziggy $ziggy = null): string
    {
        return json_encode(self::toArray($ziggy), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}

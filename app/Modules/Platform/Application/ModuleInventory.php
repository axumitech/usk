<?php

namespace App\Modules\Platform\Application;

use Illuminate\Routing\Router;

/**
 * Ce que chaque module sert réellement : pages et actions (routes), tâches planifiées et notifications.
 * Sert à l'aperçu d'impact de la console et au test de couverture du catalogue.
 */
final class ModuleInventory
{
    public function __construct(private readonly Router $router) {}

    /**
     * Routes de l'application, une ligne par URL réelle : une route à sections (« student/{section?} »)
     * est dépliée en une ligne par valeur permise, puisque chaque section peut relever d'un module différent.
     *
     * @return list<array{method: string, uri: string, module: string, declared: string}>
     */
    public function routes(): array
    {
        $rows = [];
        foreach ($this->router->getRoutes()->getRoutes() as $route) {
            $method = implode('|', array_diff($route->methods(), ['HEAD']));
            foreach ($this->concreteUris($route->uri(), $route->wheres) as $uri) {
                [$module, $declared] = ModuleCatalog::match($uri);
                $rows[] = ['method' => $method, 'uri' => $uri, 'module' => $module, 'declared' => $declared];
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, string>  $wheres
     * @return list<string>
     */
    private function concreteUris(string $uri, array $wheres): array
    {
        if (! preg_match('#^([^{]*)\{(\w+)(\??)\}#', $uri, $match)) {
            return [$uri];
        }
        [, $static, $parameter, $optional] = $match;
        $pattern = $wheres[$parameter] ?? null;
        if ($pattern === null || ! preg_match('/^[a-z-]+(\|[a-z-]+)*$/', $pattern)) {
            return [$uri];
        }
        $rest = substr($uri, strlen($match[0]));
        $uris = array_map(fn ($value) => $static.$value.$rest, explode('|', $pattern));
        if ($optional === '?') {
            $uris[] = rtrim($static, '/').$rest;
        }

        return $uris;
    }

    /** @return array<string, array{routes: int, pages: int, actions: int, sample: list<string>, tasks: list<string>, notifications: list<string>, dependents: list<string>}> */
    public function impact(): array
    {
        $routes = collect($this->routes())->groupBy('module');

        return collect(ModuleCatalog::MODULES)->map(function (array $module, string $key) use ($routes) {
            $mine = $routes->get($key, collect());
            $pages = $mine->filter(fn ($row) => str_contains($row['method'], 'GET'));

            return [
                'routes' => $mine->count(), 'pages' => $pages->count(), 'actions' => $mine->count() - $pages->count(),
                'sample' => $pages->pluck('uri')->map(fn ($uri) => '/'.$uri)->unique()->sort()->take(8)->values()->all(),
                'tasks' => $module['tasks'], 'notifications' => array_map(fn ($class) => class_basename($class), $module['notifications']),
                'dependents' => ModuleCatalog::dependents($key),
            ];
        })->all();
    }
}

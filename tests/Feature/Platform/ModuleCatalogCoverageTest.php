<?php

namespace Tests\Feature\Platform;

use App\Modules\Platform\Application\ModuleCatalog;
use App\Modules\Platform\Application\ModuleInventory;
use App\Modules\Platform\Application\ModuleSchedule;
use Illuminate\Console\Scheduling\Schedule;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** PR 2a : toute route, tâche planifiée, notification et entrée de menu appartient à exactement un module du catalogue. */
final class ModuleCatalogCoverageTest extends TestCase
{
    /** @return list<array{method: string, uri: string, module: string, declared: string}> */
    private function routes(): array
    {
        return app(ModuleInventory::class)->routes();
    }

    public function test_every_application_route_belongs_to_a_declared_module(): void
    {
        $orphans = array_filter($this->routes(), fn ($row) => str_starts_with($row['uri'], 'app/') && $row['declared'] === '*');
        $this->assertSame([], array_values(array_map(fn ($row) => $row['method'].' '.$row['uri'], $orphans)), 'Routes de l’application sans module.');

        $dashboard = array_filter($this->routes(), fn ($row) => str_starts_with($row['uri'], 'app/dashboard/'));
        $this->assertGreaterThan(350, count($dashboard));
        foreach ($dashboard as $row) {
            $this->assertNotSame('=app/dashboard', $row['declared'], $row['uri'].' n’est rattachée qu’à l’accueil du tableau de bord.');
        }
    }

    public function test_every_declared_path_serves_at_least_one_real_route(): void
    {
        $used = array_unique(array_column($this->routes(), 'declared'));
        foreach (ModuleCatalog::MODULES as $key => $module) {
            foreach ($module['paths'] as $path) {
                $this->assertContains($path, $used, "Le chemin « {$path} » du module {$key} ne correspond à aucune route.");
            }
        }
    }

    public function test_each_path_is_declared_once_and_dependencies_are_sound(): void
    {
        $paths = array_merge(...array_map(fn ($module) => $module['paths'], array_values(ModuleCatalog::MODULES)));
        $this->assertSame(array_unique($paths), $paths, 'Un chemin est déclaré dans deux modules.');
        $this->assertCount(13, ModuleCatalog::MODULES);
        $this->assertCount(5, array_filter(ModuleCatalog::MODULES, fn ($module) => $module['essential']));

        foreach (ModuleCatalog::MODULES as $key => $module) {
            foreach ($module['depends'] as $dependency) {
                $this->assertTrue(ModuleCatalog::exists($dependency), "{$key} dépend d’un module inconnu : {$dependency}.");
                $this->assertFalse(ModuleCatalog::isEssential($dependency), "{$key} n’a pas à déclarer un socle, toujours ouvert.");
            }
            $this->assertNotContains($key, ModuleCatalog::dependents($key), "Dépendance circulaire autour de {$key}.");
            if ($module['essential']) {
                $this->assertSame([], $module['depends'], "Le socle {$key} ne peut dépendre d’un module fermable.");
            }
        }
    }

    public function test_every_scheduled_task_belongs_to_exactly_one_module(): void
    {
        $declared = array_merge(...array_map(fn ($module) => $module['tasks'], array_values(ModuleCatalog::MODULES)));
        $this->assertSame(array_unique($declared), $declared, 'Une tâche est déclarée dans deux modules.');

        $scheduled = [];
        foreach (app(Schedule::class)->events() as $event) {
            $name = ModuleSchedule::taskName($event);
            $scheduled[] = $name;
            $this->assertNotNull(ModuleCatalog::forTask($name), "La tâche planifiée « {$name} » n’appartient à aucun module.");
        }
        foreach ($declared as $task) {
            $this->assertContains($task, $scheduled, "La tâche « {$task} » déclarée au catalogue n’est pas planifiée.");
        }
    }

    public function test_every_notification_belongs_to_exactly_one_module(): void
    {
        $declared = array_merge(...array_map(fn ($module) => $module['notifications'], array_values(ModuleCatalog::MODULES)));
        $this->assertSame(array_unique($declared), $declared, 'Une notification est déclarée dans deux modules.');
        $existing = array_map(fn ($file) => 'App\\Notifications\\'.$file->getBasename('.php'), iterator_to_array(Finder::create()->files()->in(app_path('Notifications'))->name('*.php'), false));
        sort($existing);
        $sorted = $declared;
        sort($sorted);
        $this->assertSame($existing, $sorted, 'Chaque classe de app/Notifications doit appartenir à un module, et à un seul.');
    }

    public function test_every_menu_entry_opens_a_page_of_a_declared_module(): void
    {
        $menus = [];
        $admin = (string) file_get_contents(resource_path('js/components/layouts/Dashboard/adminNavigation.ts'));
        preg_match_all("/(?:destination|institutionWide)\('([^'?]+)/", $admin, $matches);
        $this->assertGreaterThan(20, count($matches[1]));
        foreach ($matches[1] as $path) {
            $menus[] = 'app/dashboard/admin/'.$path;
        }
        $student = (string) file_get_contents(resource_path('js/components/student/navigation.ts'));
        preg_match_all("/section: '([a-z-]+)'/", $student, $matches);
        $this->assertGreaterThan(15, count($matches[1]));
        foreach ($matches[1] as $section) {
            $menus[] = 'app/dashboard/student/'.$section;
        }
        foreach (['teaching/TeacherShell.tsx', 'platform/platformNavigation.ts', 'layouts/Dashboard/Sidebar.tsx'] as $file) {
            preg_match_all("#['\"`]/(app/dashboard[a-z/-]*)#", (string) file_get_contents(resource_path('js/components/'.$file)), $matches);
            array_push($menus, ...$matches[1]);
        }

        foreach (array_unique($menus) as $menu) {
            [$module, $declared] = ModuleCatalog::match(rtrim($menu, '/'));
            $this->assertNotSame('*', $declared, "L’entrée de menu {$menu} n’appartient à aucun module.");
            $this->assertTrue(ModuleCatalog::exists($module));
        }
    }

    public function test_known_urls_land_in_the_expected_module(): void
    {
        $expected = [
            'app/dashboard/admin/finance/tariffs' => 'finance', 'app/dashboard/student/fees' => 'finance',
            'app/dashboard/admin/student-academic/payments' => 'finance', 'app/dashboard/admin/student-academic/42' => 'enrollments',
            'app/dashboard/teacher/assessments' => 'results', 'app/dashboard/teacher/resources/3' => 'resources',
            'app/dashboard/teacher' => 'teaching', 'app/dashboard/student' => 'identity', 'app/dashboard/student/card' => 'documents',
            'app/dashboard/admin/card-issuance' => 'documents', 'app/dashboard/platform/modules' => 'platform',
            'app/login' => 'identity', 'about' => 'site', 'app/dashboard/admin/finance?year=2#reports' => 'finance', 'http://usk.test/app/dashboard/teacher/assessments' => 'results', 'api/site' => 'site', 'app/dashboard/delegation' => 'communication',
        ];
        foreach ($expected as $path => $module) {
            $this->assertSame($module, ModuleCatalog::forPath(str_starts_with($path, 'http') ? $path : '/'.$path), $path);
        }
    }
}

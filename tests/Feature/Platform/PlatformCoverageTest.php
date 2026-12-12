<?php

namespace Tests\Feature\Platform;

use App\Http\Middleware\RequireRecentTwoFactor;
use App\Http\Middleware\RequireTwoFactorEnrollment;
use App\Http\Middleware\RestrictPlatformWorkspace;
use App\Modules\Identity\Application\Services\SecurityMonitor;
use App\Modules\Platform\Application\FeatureManager;
use App\Modules\Platform\Application\PlatformActivity;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Garde-fous de la console : chaque nouvelle route ou action doit être couverte par les protections existantes. */
final class PlatformCoverageTest extends TestCase
{
    /** @return list<RoutingRoute> */
    private function platformRoutes(): array
    {
        return array_values(array_filter(Route::getRoutes()->getRoutes(), fn (RoutingRoute $route) => Str::startsWith((string) $route->getName(), 'dashboard.platform.')));
    }

    public function test_every_platform_write_requires_a_recent_second_factor(): void
    {
        // Seule la cloche échappe au code récent : marquer une notification comme lue ne change aucun réglage.
        $stepUp = [...config('security.mfa.step_up_routes'), 'dashboard.platform.notifications.open', 'dashboard.platform.notifications.read-all'];
        $writes = array_filter($this->platformRoutes(), fn (RoutingRoute $route) => array_diff($route->methods(), ['GET', 'HEAD']) !== []);
        $this->assertNotEmpty($writes);
        foreach ($writes as $route) {
            $this->assertContains($route->getName(), $stepUp, $route->getName().' modifie l’état sans code récent.');
        }
    }

    public function test_every_immediate_alert_has_a_readable_title(): void
    {
        foreach (SecurityMonitor::ALERT_ACTIONS as $action) {
            $this->assertArrayHasKey($action, SecurityMonitor::ALERT_LABELS, $action.' : alerte sans libellé lisible.');
        }
    }

    public function test_every_dashboard_route_keeps_the_workspace_and_second_factor_guards(): void
    {
        $guards = [RestrictPlatformWorkspace::class, RequireTwoFactorEnrollment::class, RequireRecentTwoFactor::class];
        $dashboard = array_filter(Route::getRoutes()->getRoutes(), fn (RoutingRoute $route) => Str::startsWith($route->uri(), 'app/dashboard'));
        $this->assertNotEmpty($dashboard);
        foreach ($dashboard as $route) {
            $middleware = $route->gatherMiddleware();
            foreach ($guards as $guard) {
                $this->assertContains($guard, $middleware, $route->getName().' échappe à '.class_basename($guard).'.');
            }
        }
    }

    public function test_every_platform_route_is_reserved_to_super_admin(): void
    {
        $this->assertCount(33, $this->platformRoutes());
        foreach ($this->platformRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            $this->assertContains('role:super-admin', $middleware, $route->getName());
            $this->assertContains('can:view platform', $middleware, $route->getName());
            $this->assertContains('auth', $middleware, $route->getName());
        }
    }

    public function test_every_platform_action_reaches_the_security_alerts_or_digest(): void
    {
        $watched = [...SecurityMonitor::ALERT_ACTIONS, ...SecurityMonitor::DIGEST_ACTIONS];
        foreach (PlatformActivity::PLATFORM_ACTIONS as $action) {
            $this->assertContains($action, $watched, $action.' n’est signalé ni en alerte ni dans le rapport.');
        }
        $source = implode("\n", array_map(fn ($file) => $file->getContents(), iterator_to_array(Finder::create()->files()->in(app_path('Modules/Platform'))->name('*.php'))));
        preg_match_all("/Audit::record\([^,]+,\s*(?:\\\$pause \? )?'([a-z_]+)'(?: : '([a-z_]+)')?/", $source, $matches);
        $recorded = array_filter([...$matches[1], ...$matches[2], ...array_values(FeatureManager::AUDIT_ACTIONS)]);
        $this->assertNotEmpty($recorded);
        foreach ($recorded as $action) {
            $this->assertContains($action, PlatformActivity::PLATFORM_ACTIONS, $action.' doit être listé dans PlatformActivity::PLATFORM_ACTIONS.');
        }
    }

    public function test_only_institution_context_reads_the_context_key(): void
    {
        $allowed = [app_path('Modules/Platform/Application/InstitutionContext.php'), app_path('Models/AcademicStructure/University.php')];
        $offenders = [];
        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            if (! in_array($file->getRealPath(), array_map('realpath', $allowed), true) && str_contains($file->getContents(), 'context_key')) {
                $offenders[] = $file->getRelativePathname();
            }
        }
        $this->assertSame([], $offenders, 'Passez par InstitutionContext pour lire l’établissement courant.');
    }
}

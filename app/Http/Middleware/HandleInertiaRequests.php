<?php

namespace App\Http\Middleware;

use App\Modules\Platform\Application\Branding\BrandingService;
use App\Modules\Platform\Application\FeatureManager;
use App\Modules\Platform\Application\PlatformNotices;
use App\Modules\Platform\Application\Support\SupportAccessBanner;
use App\Modules\Site\Application\UseCases\GetSiteInfo;
use App\Modules\Student\Application\Services\StudentNotifications;
use App\Modules\Teaching\Application\Services\LearningAccess;
use App\Notifications\AcademicScheduleNotice;
use App\Notifications\StaffActionNotice;
use App\Support\AccountIdentity;
use App\Support\DocumentUploadLimit;
use App\Support\Push\WhasendPush;
use App\Support\Routing\CompactZiggy;
use App\Support\Workspaces;
use Closure;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    public function __construct(
        private GetSiteInfo $getSiteInfo
    ) {}

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function handle(Request $request, Closure $next)
    {
        if (! $request->is('app/*')) {
            return parent::handle($request, $next);
        }

        $historyEncryption = config('inertia.history.encrypt');
        config(['inertia.history.encrypt' => true]);

        try {
            return parent::handle($request, $next);
        } finally {
            config(['inertia.history.encrypt' => $historyEncryption]);
        }
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');
        $teacher = fn () => $request->user()?->hasRole('professor')
            ? once(fn () => app(LearningAccess::class)->teacher($request->user()))
            : null;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'flash' => fn () => ['success' => $request->session()->get('success')],
            ...($request->is('app/dashboard', 'app/dashboard/*') ? ['uploadLimits' => fn () => DocumentUploadLimit::forForms()] : []),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            // Évalué au rendu, après RestrictPlatformWorkspace : pendant un accès d'assistance, les menus d'administration suivent la lecture seule.
            'auth' => fn () => [
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'first_name' => $request->user()->first_name,
                    'last_name' => $request->user()->last_name,
                    'post_name' => $request->user()->post_name,
                    'email' => $request->user()->email,
                    'roles' => $request->user()->getRoleNames(),
                    'administration' => $request->user()->hasRole('admin'),
                    'delegatedAreas' => $request->user()->delegatedAreas(),
                    'permissions' => $request->user()->getAllPermissions()->pluck('name'),
                    'identity' => AccountIdentity::for($request->user()),
                    'hasAcademicFacultyScope' => $request->user()->hasRole('admin') && $request->user()->academicFaculties()->exists(),
                ] : null,
            ],
            // Clé publique VAPID (non secrète) : présente seulement si le push Whasend est configuré.
            'push' => fn () => $request->user() && ($key = app(WhasendPush::class)->publicKey()) ? ['public_key' => $key] : null,
            // Modules désactivés depuis la console plateforme : leurs menus disparaissent.
            'moduleAccess' => fn () => $request->user() && $request->is('app/dashboard', 'app/dashboard/*') ? app(FeatureManager::class)->frontend() : null,
            'workspaces' => fn () => $request->user() && $request->is('app/dashboard', 'app/dashboard/*') ? Workspaces::for($request->user()) : [],
            'site' => $this->getSiteInfo->execute(),
            // Identité de l'établissement (nom, devise, logo, coordonnées) : remplace l'ancienne constante `usk` du front.
            'branding' => fn () => app(BrandingService::class)->identity(),
            // Accès d'assistance (PR 11) : bandeau du super administrateur pendant l'accès, et de l'université tant qu'il dure.
            'supportAccess' => fn () => $request->user() && $request->is('app/dashboard', 'app/dashboard/*') ? SupportAccessBanner::for($request->user()) : null,
            'studentPortalActive' => fn () => $request->user()?->hasRole('student') && $request->user()->studentProfile()->exists(),
            'teachingProfileActive' => fn () => $teacher() !== null,
            'teachingIdentity' => function () use ($request, $teacher) {
                $profile = $request->is('app/dashboard/teacher', 'app/dashboard/teacher/*') ? $teacher() : null;
                if (! $profile) {
                    return null;
                }

                return ['name' => $profile->full_name, 'photo_url' => $profile->portraitUrl()];
            },
            // Seul le rendu serveur (SSR) des pages publiques lit cette liste : côté navigateur, `route()` utilise
            // celle de la directive @routes. L'envoyer à chaque visite alourdissait chaque changement de page.
            ...(! $request->inertia() && ! $request->is('app/*') ? ['ziggy' => fn (): array => [
                ...CompactZiggy::toArray(),
                'location' => $request->url(),
            ]] : []),
            'adminNotifications' => function () use ($request) {
                if (! $request->user()?->hasRole('admin')
                    || ! $request->user()->canAny(StudentNotifications::STAFF_PERMISSIONS)) {
                    return null;
                }
                $query = app(StudentNotifications::class)->forAdmissionsStaff($request->user());

                return [
                    'unread_count' => (clone $query)->whereNull('read_at')->count(),
                    'items' => $query->orderByRaw('read_at IS NOT NULL')->latest()->limit(15)->get()->map(fn ($notice) => [
                        'id' => $notice->id, 'reference' => $notice->data['reference'], 'student_name' => $notice->data['student_name'] ?? null,
                        'filename' => $notice->data['filename'] ?? '', 'version' => $notice->data['version'] ?? null,
                        'kind' => match ($notice->type) {
                            AcademicScheduleNotice::class => 'schedule', StaffActionNotice::class => 'staff', default => 'document',
                        }, 'title' => $notice->data['title'] ?? null, 'comment' => $notice->data['comment'] ?? null, 'status' => $notice->data['status'] ?? null,
                        'created_at' => $notice->created_at->toISOString(), 'read_at' => $notice->read_at?->toISOString(),
                        'open_url' => route('dashboard.admin.notifications.open', $notice->id),
                    ]),
                ];
            },
            // Cloche de la console plateforme (alertes, incidents, décisions d'accès d'assistance).
            'platformNotifications' => fn () => $request->user()?->hasRole('super-admin') && $request->is('app/dashboard/platform', 'app/dashboard/platform/*')
                ? app(PlatformNotices::class)->summary($request->user())
                : null,
            // Pastille de l'icône de l'app installée (API Badging).
            'notificationBadge' => fn () => $request->user() && $request->is('app/*') ? app(StudentNotifications::class)->badgeCount($request->user()) : null,
            'studentNotifications' => function () use ($request) {
                $user = $request->user();

                return $user && ! $user->hasRole('super-admin') && ! $request->is('app/dashboard/teacher', 'app/dashboard/teacher/*')
                    ? app(StudentNotifications::class)->summary($user)
                    : null;
            },
            'teacherNotifications' => function () use ($request) {
                $user = $request->user();

                return $request->is('app/dashboard/teacher', 'app/dashboard/teacher/*') && $user?->hasRole('professor')
                    ? app(StudentNotifications::class)->summary($user, teacherOnly: true)
                    : null;
            },
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}

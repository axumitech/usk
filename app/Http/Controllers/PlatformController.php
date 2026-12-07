<?php

namespace App\Http\Controllers;

use App\Models\AcademicStructure\University;
use App\Models\Student\AcademicAudit;
use App\Models\User;
use App\Support\PlatformModules;
use App\Modules\AcademicStructure\Application\Services\StructureService;
use App\Modules\Student\Application\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Spatie\Permission\PermissionRegistrar;

final class PlatformController
{
    private const PLATFORM_ACTIONS = ['academic_structure_university_saved', 'institutional_admin_granted', 'institutional_admin_revoked', 'platform_permission_cache_refreshed', 'platform_module_paused', 'platform_module_resumed'];

    public function index(Request $request)
    {
        $level = in_array($request->query('level'), ['error', 'warning', 'info'], true) ? $request->query('level') : 'all';
        $paused = PlatformModules::paused();
        $names = User::whereIn('id', collect($paused)->pluck('paused_by')->filter())->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return Inertia::render('dashboard/platform/Index', [
            'institution' => University::where('context_key', 'current')->first(['code', 'name', 'acronym', 'revision']),
            'health' => $this->health(),
            'modules' => collect(PlatformModules::MODULES)->map(fn ($module, $key) => [
                'key' => $key, 'name' => $module[0], 'description' => $module[1],
                'paused' => isset($paused[$key]), 'reason' => $paused[$key]['reason'] ?? null, 'since' => $paused[$key]['updated_at'] ?? null,
                'by' => isset($paused[$key]['paused_by']) ? $names->get($paused[$key]['paused_by'])?->full_name : null,
            ])->values(),
            'logs' => $this->logs($level),
            'logLevel' => $level,
            'activity' => AcademicAudit::with('actor:id,first_name,last_name')->latest('id')->limit(40)->get(['id', 'actor_id', 'action', 'reason', 'entity_type', 'created_at'])
                ->map(fn ($row) => [
                    'id' => $row->id, 'action' => $row->action, 'actor' => $row->actor?->full_name ?? 'Système',
                    'reason' => $row->reason ? \Illuminate\Support\Str::limit($row->reason, 140) : null, 'at' => $row->created_at?->toIso8601String(),
                    'platform' => in_array($row->action, self::PLATFORM_ACTIONS, true),
                ]),
        ]);
    }

    /** État technique en un coup d'œil. */
    private function health(): array
    {
        $log = storage_path('logs/laravel.log');
        $database = rescue(fn () => DB::select('select 1') ? 'Disponible' : 'Indisponible', 'Indisponible', false);

        return [
            ['label' => 'Base de données', 'value' => $database, 'tone' => $database === 'Disponible' ? 'success' : 'danger'],
            ['label' => 'Environnement', 'value' => app()->environment().(config('app.debug') ? ' · mode débogage' : ''), 'tone' => config('app.debug') && app()->isProduction() ? 'danger' : 'neutral'],
            ['label' => 'Tâches en attente', 'value' => (string) rescue(fn () => DB::table('jobs')->count(), 0, false), 'tone' => 'neutral'],
            ['label' => 'Tâches en échec', 'value' => (string) ($failed = rescue(fn () => DB::table('failed_jobs')->count(), 0, false)), 'tone' => $failed ? 'warning' : 'success'],
            ['label' => 'Envoi des e-mails', 'value' => (string) config('mail.default'), 'tone' => 'neutral'],
            ['label' => 'File de traitement', 'value' => (string) config('queue.default'), 'tone' => 'neutral'],
            ['label' => 'Journal', 'value' => is_file($log) ? number_format(filesize($log) / 1048576, 1, ',', ' ').' Mo' : 'Vide', 'tone' => 'neutral'],
            ['label' => 'Versions', 'value' => 'Laravel '.app()->version().' · PHP '.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION, 'tone' => 'neutral'],
        ];
    }

    /** Dernières entrées du journal technique, les plus récentes d'abord (lecture de la fin du fichier seulement). */
    private function logs(string $level): array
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

        return collect($matches)->reverse()->map(fn ($m) => ['at' => $m[1], 'level' => $map[strtolower($m[2])] ?? 'info', 'message' => \Illuminate\Support\Str::limit(trim($m[3]), 400)])
            ->when($level !== 'all', fn ($rows) => $rows->where('level', $level))->take(60)->values()->all();
    }

    public function module(Request $request, string $module)
    {
        abort_unless(isset(PlatformModules::MODULES[$module]), 404);
        $data = $request->validate(['operation' => ['required', Rule::in(['pause', 'resume'])], 'reason' => 'required|string|min:8|max:500']);
        $pause = $data['operation'] === 'pause';
        if ($pause) {
            DB::table('platform_module_pauses')->updateOrInsert(['module' => $module], ['reason' => $data['reason'], 'paused_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        } else {
            DB::table('platform_module_pauses')->where('module', $module)->delete();
        }
        PlatformModules::forget();
        Audit::record($request->user()->id, $pause ? 'platform_module_paused' : 'platform_module_resumed', $request->user(), $data['reason'], ['module' => $module]);
        $name = PlatformModules::MODULES[$module][0];

        return back(303)->with('success', $pause ? "« {$name} » est en pause : les autres comptes voient un message de maintenance." : "« {$name} » est de nouveau ouvert.");
    }

    public function institution(Request $request, StructureService $service)
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:60'], 'name' => 'required|string|max:255',
            'acronym' => 'nullable|string|max:60', 'revision' => 'required|integer|min:0',
            'reason' => 'required|string|min:8|max:500',
        ]);
        $service->save('university', $data, $request->user());

        return back(303)->with('success', 'Identité institutionnelle enregistrée.');
    }

    public function delegate(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email|max:255', 'operation' => ['required', Rule::in(['grant', 'revoke'])],
            'reason' => 'required|string|min:8|max:500', 'current_password' => 'required|current_password:web',
        ]);
        DB::transaction(function () use ($data, $request) {
            // Serialize the last-administrator check across concurrent delegations.
            $admin = \Spatie\Permission\Models\Role::where(['name' => 'admin', 'guard_name' => 'web'])->lockForUpdate()->firstOrFail();
            $target = User::whereKey(User::findByEmail($data['email'])?->id)->lockForUpdate()->first();
            if (! $target || ! $target->hasVerifiedEmail() || $target->is($request->user())
                || $target->academicFaculties()->exists() || $target->getRoleNames()->diff(['user', 'admin'])->isNotEmpty()
                || $target->studentProfile()->exists() || $target->enrollments()->exists()) {
                throw ValidationException::withMessages(['email' => 'Un compte administratif dédié et vérifié est requis.']);
            }
            $grant = $data['operation'] === 'grant';
            if ($target->hasRole($admin) === $grant) {
                return;
            }
            if (! $grant && User::administrators()->role($admin)->whereDoesntHave('academicFaculties')->count() <= 1) {
                throw ValidationException::withMessages(['operation' => 'Conservez au moins un administrateur institutionnel.']);
            }
            if ($grant) {
                $target->assignRole($admin);
            } else {
                $target->removeRole($admin);
            }
            Audit::record($request->user()->id, $grant ? 'institutional_admin_granted' : 'institutional_admin_revoked', $target, $data['reason']);
        });

        return back(303)->with('success', 'Délégation institutionnelle enregistrée.');
    }

    public function refresh(Request $request, PermissionRegistrar $registrar)
    {
        $data = $request->validate(['reason' => 'required|string|min:8|max:500']);
        $registrar->forgetCachedPermissions();
        Audit::record($request->user()->id, 'platform_permission_cache_refreshed', $request->user(), $data['reason']);

        return back(303)->with('success', 'Cache des permissions actualisé.');
    }
}

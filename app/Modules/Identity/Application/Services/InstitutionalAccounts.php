<?php

namespace App\Modules\Identity\Application\Services;

use App\Models\AcademicStructure\AcademicPromotion;
use App\Models\User;
use App\Modules\Documents\Application\DocumentAccess;
use App\Modules\Progression\Application\AcademicLifecycle;
use App\Modules\Results\Application\ResultsAccess;
use App\Modules\Student\Application\Services\Audit;
use App\Notifications\StaffInvitation;
use App\Support\UniversityRoles;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Administration des comptes institutionnels. Les rôles étudiant, enseignant et administrateur institutionnel gardent
 * leur propre circuit (inscription, fiche enseignant, plateforme) et ne s'attribuent pas ici.
 */
final class InstitutionalAccounts
{
    public const ROLES = [
        'rector' => ['label' => 'Recteur', 'scope' => null],
        'academic-secretary' => ['label' => 'Secrétaire académique', 'scope' => null],
        'dean' => ['label' => 'Doyen', 'scope' => 'faculties'],
        'vice-dean' => ['label' => 'Vice-doyen', 'scope' => 'faculties'],
        'registrar' => ['label' => 'Appariteur', 'scope' => 'faculties'],
        'admissions-officer' => ['label' => 'Chargé des admissions', 'scope' => 'faculties'],
        'finance-officer' => ['label' => 'Agent financier', 'scope' => 'faculties'],
        'department-head' => ['label' => 'Chef de département', 'scope' => 'departments'],
        'promotion-representative' => ['label' => 'Représentant de promotion', 'scope' => 'promotions'],
    ];

    /**
     * Fonctions mises de côté pour l’instant : plus proposées à l’attribution ni dans les listes,
     * mais conservées par les comptes qui les ont déjà (rien n’est retiré à leur insu).
     */
    public const PAUSED = ['department-head'];

    /** Habilitations individuelles, jamais accordées globalement par un rôle. */
    public const PERMISSIONS = [
        ResultsAccess::MANAGE => 'Préparer les jurys et les règlements',
        ResultsAccess::PUBLISH => 'Approuver les règlements et publier les résultats',
        AcademicLifecycle::MANAGE => 'Instruire les progressions',
        AcademicLifecycle::APPROVE => 'Décider des progressions',
        AcademicLifecycle::GRADUATE => 'Approuver la diplomation',
        DocumentAccess::DIPLOMA => 'Approuver les diplômes',
        DocumentAccess::MANAGE => 'Instruire les documents officiels',
        DocumentAccess::APPROVE => 'Approuver les documents officiels',
        DocumentAccess::ISSUE => 'Délivrer les documents officiels',
    ];

    private const OTHER_CIRCUITS = ['user', 'candidate', 'student', 'professor', 'admin', 'super-admin'];

    public function create(User $actor, array $data): User
    {
        try {
            return DB::transaction(function () use ($actor, $data) {
                $this->lock();
                if (User::findByEmail($data['email'])) {
                    throw ValidationException::withMessages(['email' => 'Un compte existe déjà avec cette adresse. Ouvrez-le pour lui attribuer une fonction.']);
                }
                $user = User::create([
                    'last_name' => $data['last_name'], 'first_name' => $data['first_name'], 'post_name' => $data['post_name'] ?? null,
                    'email' => $data['email'], 'password' => Str::random(40),
                ]);
                $this->applyScope($user, $data);
                Audit::record($actor->id, 'institutional_account_created', $user, $data['reason'], ['after' => $this->snapshot($user)]);
                DB::afterCommit(fn () => $this->invite($user));

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Un compte existe déjà avec cette adresse. Ouvrez-le pour lui attribuer une fonction.']);
        }
    }

    public function identity(User $target, User $actor, array $data): void
    {
        DB::transaction(function () use ($target, $actor, $data) {
            $this->lock();
            $user = $this->editable($target, $actor);
            $before = $user->only(['last_name', 'first_name', 'post_name', 'email']);
            if ($user->studentProfile()->exists() || $user->enrollments()->exists()) {
                throw ValidationException::withMessages(['email' => 'L’identité d’un étudiant ou d’un candidat se corrige depuis son dossier.']);
            }
            $email = User::normalizeEmail($data['email']);
            if (User::whereRaw('lower(email) = ?', [$email])->whereKeyNot($user->id)->exists()) {
                throw ValidationException::withMessages(['email' => 'Cette adresse appartient déjà à un autre compte.']);
            }
            $user->fill(['last_name' => $data['last_name'], 'first_name' => $data['first_name'], 'post_name' => $data['post_name'] ?? null, 'email' => $email]);
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
                DB::afterCommit(fn () => $this->invite($user));
            }
            $user->save();
            if ($user->wasChanged('email')) {
                app(RevokeCredentials::class)->execute($user);
            }
            Audit::record($actor->id, 'institutional_account_identity', $user, $data['reason'],
                ['before' => $before, 'after' => $user->only(['last_name', 'first_name', 'post_name', 'email'])]);
        });
    }

    public function access(User $target, User $actor, array $data): void
    {
        DB::transaction(function () use ($target, $actor, $data) {
            $this->lock();
            $user = $this->editable($target, $actor);
            $before = $this->snapshot($user);
            $this->applyScope($user, $data);
            $after = $this->snapshot($user->refresh());
            $this->keepAnAdministrator();
            if ($before !== $after) {
                Audit::record($actor->id, 'institutional_account_access', $user, $data['reason'], compact('before', 'after'));
            }
        });
    }

    public function activation(User $target, User $actor, bool $active, string $reason): void
    {
        DB::transaction(function () use ($target, $actor, $active, $reason) {
            $this->lock();
            $user = $this->editable($target, $actor);
            if (($user->deactivated_at === null) === $active) {
                return;
            }
            $user->forceFill(['deactivated_at' => $active ? null : now()])->save();
            $this->keepAnAdministrator();
            if (! $active) {
                app(RevokeCredentials::class)->execute($user);
            }
            Audit::record($actor->id, $active ? 'institutional_account_activated' : 'institutional_account_deactivated', $user, $reason);
        });
    }

    public function invite(User $user): string
    {
        $token = Password::createToken($user);
        try {
            $user->notify(new StaffInvitation($token));
        } catch (\Throwable $exception) {
            // Le compte reste créé : l'invitation peut être renvoyée depuis sa fiche.
            report($exception);
        }

        return url(route('password.reset', ['token' => $token, 'email' => $user->email], false));
    }

    public function snapshot(User $user): array
    {
        $ids = fn (string $table, string $column) => DB::table($table)->where('user_id', $user->id)->orderBy($column)->pluck($column)->map(fn ($id) => (int) $id)->all();

        return [
            'roles' => $user->roles()->orderBy('name')->pluck('name')->all(),
            'permissions' => $user->permissions()->orderBy('name')->pluck('name')->all(),
            'faculties' => $ids('academic_staff_faculties', 'faculty_id'),
            'departments' => $ids('department_staff', 'department_id'),
            'promotions' => $ids('promotion_representatives', 'academic_promotion_id'),
        ];
    }

    private function applyScope(User $user, array $data): void
    {
        $roles = array_values(array_unique($data['roles'] ?? []));
        $scopes = array_map(fn ($key) => array_values(array_unique(array_map('intval', $data[$key] ?? []))),
            array_combine(['faculties', 'departments', 'promotions'], ['faculties', 'departments', 'promotions']));
        $current = $user->roles()->pluck('name');
        $student = $current->contains('student');
        $staffRoles = array_diff($roles, ['promotion-representative']);

        if ($staffRoles !== [] && ($student || $user->studentProfile()->exists())) {
            throw ValidationException::withMessages(['roles' => 'Une fonction administrative exige un compte distinct du compte étudiant.']);
        }
        if (in_array('rector', $roles, true) && $scopes['faculties'] !== []) {
            throw ValidationException::withMessages(['faculties' => 'Le rectorat couvre toute l’université : retirez les facultés.']);
        }
        foreach ($roles as $role) {
            $scope = self::ROLES[$role]['scope'];
            if ($scope !== null && $scopes[$scope] === []) {
                throw ValidationException::withMessages([$scope => 'La fonction « '.self::ROLES[$role]['label'].' » exige au moins un rattachement.']);
            }
        }
        if ($scopes['departments'] !== [] && ! in_array('department-head', $roles, true)) {
            throw ValidationException::withMessages(['departments' => 'Le rattachement à un département est réservé au chef de département.']);
        }
        if ($scopes['promotions'] !== []) {
            $this->checkRepresentative($user, $roles, $student, $scopes['promotions']);
        }
        $facultyRoles = array_intersect($roles, [...UniversityRoles::FACULTY_STAFF, 'academic-secretary']);
        if ($scopes['faculties'] !== [] && $facultyRoles === [] && ! $current->contains('admin')) {
            throw ValidationException::withMessages(['faculties' => 'Attribuez une fonction facultaire avant de rattacher une faculté.']);
        }
        $permissions = array_values(array_unique($data['permissions'] ?? []));
        if ($permissions !== [] && $facultyRoles === [] && ! $current->contains('admin')) {
            throw ValidationException::withMessages(['permissions' => 'Une habilitation exige une fonction administrative.']);
        }

        $kept = $current->intersect(self::OTHER_CIRCUITS);
        if ($kept->isEmpty()) {
            $kept = collect(['user']);
        }
        $user->syncRoles($kept->merge($roles)->unique()->map(fn ($name) => Role::findOrCreate($name, 'web'))->all());
        // Les habilitations hors de cette liste, accordées historiquement, sont conservées.
        $other = $user->permissions()->pluck('name')->diff(array_keys(self::PERMISSIONS));
        $user->syncPermissions($other->merge($permissions)->map(fn ($name) => Permission::findOrCreate($name, 'web'))->all());
        $user->academicFaculties()->sync($scopes['faculties']);
        foreach (['department_staff' => ['department_id', 'departments'], 'promotion_representatives' => ['academic_promotion_id', 'promotions']] as $table => [$column, $key]) {
            DB::table($table)->where('user_id', $user->id)->whereNotIn($column, $scopes[$key])->delete();
            foreach ($scopes[$key] as $id) {
                DB::table($table)->insertOrIgnore(['user_id' => $user->id, $column => $id]);
            }
        }
        $user->unsetRelation('roles')->unsetRelation('permissions');
    }

    private function checkRepresentative(User $user, array $roles, bool $student, array $promotions): void
    {
        if (! in_array('promotion-representative', $roles, true)) {
            throw ValidationException::withMessages(['promotions' => 'Le rattachement à une promotion est réservé à son représentant.']);
        }
        $confirmed = $student ? AcademicPromotion::whereIn('id', $promotions)->where('is_active', true)
            ->whereHas('academicYear', fn ($year) => $year->where('status', 'open'))
            ->whereIn('id', DB::table('academic_enrollments')->whereIn('student_profile_id', $user->studentProfile()->select('id'))
                ->where('enrollment_status', 'confirmed')->select('academic_promotion_id'))->count() : 0;
        if ($confirmed !== count($promotions)) {
            throw ValidationException::withMessages(['promotions' => 'Le représentant doit être un étudiant confirmé dans cette promotion ouverte.']);
        }
    }

    private function editable(User $target, User $actor): User
    {
        $user = User::lockForUpdate()->findOrFail($target->id);
        if ($user->is($actor)) {
            throw ValidationException::withMessages(['account' => 'Vous ne pouvez pas modifier vos propres droits. Sollicitez un autre administrateur.']);
        }
        abort_if($user->roles()->where('name', 'super-admin')->exists(), 403);

        return $user;
    }

    private function lock(): void
    {
        // Sérialise les contrôles de dernier administrateur entre opérations simultanées.
        Role::where(['name' => 'admin', 'guard_name' => 'web'])->lockForUpdate()->first();
    }

    private function keepAnAdministrator(): void
    {
        if (! User::administrators()->role('admin')->whereDoesntHave('academicFaculties')->exists()) {
            throw ValidationException::withMessages(['account' => 'Conservez au moins un administrateur institutionnel actif, sans rattachement facultaire.']);
        }
    }
}

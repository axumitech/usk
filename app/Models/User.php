<?php

namespace App\Models;

use App\Models\Student\StudentProfile;
use App\Modules\Blog\Infrastructure\Persistence\Eloquent\Models\PostModel;
use App\Modules\Identity\Domain\Nationality;
use App\Support\UniversityRoles;
use Illuminate\Auth\MustVerifyEmail; // le trait ajoute hasVerifiedEmail(), markEmailAsVerified()...
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmailContract
{
    use HasRoles, \Illuminate\Database\Eloquent\Factories\HasFactory, MustVerifyEmail, Notifiable {
        hasRole as private hasAssignedRole;
        hasPermissionTo as private hasAssignedPermission;
        getAllPermissions as private allAssignedPermissions;
    }

    public const DEACTIVATED = 'Ce compte est désactivé. Adressez-vous à l’administration de l’université.';

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new \App\Notifications\QueuedVerifyEmail);
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new \App\Notifications\QueuedResetPassword($token));
    }

    /** Accès d'assistance approuvé (PR 11) : lecture de l'administration, pour la requête en cours seulement, jamais en base. */
    private bool $supportReading = false;

    /** Réservé à RestrictPlatformWorkspace, après vérification d'un accès approuvé et d'une requête en lecture. */
    public function enterSupportReading(): void
    {
        $this->supportReading = true;
    }

    public function leaveSupportReading(): void
    {
        $this->supportReading = false;
    }

    public function isSupportReading(): bool
    {
        return $this->supportReading;
    }

    public function hasRole($roles, ?string $guard = null): bool
    {
        if ($this->supportReading && in_array('admin', is_string($roles) ? explode('|', $roles) : (is_array($roles) ? $roles : []), true)) {
            return true;
        }
        // Existing assignments remain available for audit. A mixed platform account operates only as platform staff.
        $this->loadMissing('roles');
        if ($this->roles->count() > 1 && $this->hasAssignedRole('super-admin', $guard)) {
            $platform = clone $this;
            $platform->setRelation('roles', $this->roles->where('name', 'super-admin')->values());

            return $platform->hasAssignedRole($roles, $guard);
        }
        if ($roles !== 'admin') {
            return $this->hasAssignedRole($roles, $guard);
        }

        return $this->hasAssignedRole('admin', $guard) || $this->hasAssignedRole('academic-secretary', $guard)
            || ($this->hasAssignedRole(UniversityRoles::FACULTY_STAFF, $guard)
                && $this->academicFaculties()->exists());
    }

    public function hasPermissionTo($permission, $guardName = null): bool
    {
        if ($this->supportReading && in_array($this->filterPermission($permission, $guardName)->name, UniversityRoles::GRANTS['admin'], true)) {
            return true;
        }
        if ($this->hasAssignedRole('super-admin') && ! in_array($this->filterPermission($permission, $guardName)->name, UniversityRoles::GRANTS['super-admin'], true)) {
            return false;
        }

        return $this->hasAssignedPermission($permission, $guardName);
    }

    public function getAllPermissions(): Collection
    {
        $permissions = $this->allAssignedPermissions();
        if ($this->hasAssignedRole('super-admin')) {
            $permissions = $permissions->whereIn('name', UniversityRoles::GRANTS['super-admin'])->values();
            if ($this->supportReading) {
                $permissions = $permissions->merge(Permission::query()->whereIn('name', UniversityRoles::GRANTS['admin'])->get())->unique('name')->values();
            }
        }

        return $permissions;
    }

    public function scopeAdministrators(Builder $query): Builder
    {
        $guard = $this->getDefaultGuardName();

        return $query->whereNull('users.deactivated_at')
            ->whereDoesntHave('roles', fn ($roles) => $roles->where('guard_name', $guard)->where('name', 'super-admin'))
            ->where(fn ($actors) => $actors->whereHas('roles', fn ($roles) => $roles->where('guard_name', $guard)->whereIn('name', ['admin', 'academic-secretary']))
                ->orWhere(fn ($facultyStaff) => $facultyStaff->whereHas('academicFaculties')
                    ->whereHas('roles', fn ($roles) => $roles->where('guard_name', $guard)->whereIn('name', UniversityRoles::FACULTY_STAFF))));
    }

    public function delegatedAreas(): ?array
    {
        if ($this->supportReading) {
            return null;
        }
        $names = $this->getRoleNames();
        if ($names->contains('admin')) {
            return null;
        }

        return $names->flatMap(fn ($name) => UniversityRoles::ADMIN_AREAS[$name] ?? [])->unique()->values()->all();
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'last_name',
        'first_name',
        'post_name',
        'gender',
        'nationality_code',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_last_step',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
        ];
    }

    /** Une adresse ne désigne qu'un compte, quelle que soit la casse saisie. */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => self::normalizeEmail($value));
    }

    public static function normalizeEmail(?string $email): ?string
    {
        return $email === null ? null : mb_strtolower(trim($email));
    }

    public static function findByEmail(string $email): ?self
    {
        return self::where('email', $email)->first() ?? self::where('email', self::normalizeEmail($email))->first();
    }

    public function updateLoginInfo($request)
    {
        $this->update([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);
    }

    public function academicFaculties()
    {
        return $this->belongsToMany(Faculty::class, 'academic_staff_faculties', 'user_id', 'faculty_id');
    }

    public function studentProfile()
    {
        return $this->hasOne(StudentProfile::class);
    }

    public function feeCategoryFromNationality(): ?string
    {
        return Nationality::feeCategory($this->nationality_code);
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class, 'student_id');
    }

    public function posts()
    {
        return $this->hasMany(PostModel::class, 'author_id');
    }

    public function getFullNameAttribute()
    {
        return $this->first_name.' '.$this->last_name;
    }
}

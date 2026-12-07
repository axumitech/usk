<?php

namespace App\Modules\Identity\Infrastructure\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AcademicStructure\AcademicDepartment;
use App\Models\AcademicStructure\AcademicPromotion;
use App\Models\Faculty;
use App\Models\Student\AcademicAudit;
use App\Models\User;
use App\Modules\Identity\Application\Services\InstitutionalAccounts;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

final class InstitutionalAccountController extends Controller
{
    private const ROLE_LABELS = ['admin' => 'Administrateur institutionnel', 'professor' => 'Enseignant', 'student' => 'Étudiant',
        'user' => 'Compte ouvert', 'candidate' => 'Candidat', 'super-admin' => 'Plateforme'];

    public function __construct(private readonly InstitutionalAccounts $accounts) {}

    public function index(Request $request)
    {
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'role' => ['nullable', Rule::in([...array_keys(InstitutionalAccounts::ROLES), 'admin', 'professor', 'student', 'staff', 'all'])],
            'state' => 'nullable|in:active,inactive', 'account' => 'nullable|integer|min:1']);
        $role = $filters['role'] ?? 'staff';
        $labels = array_map(fn ($item) => $item['label'], InstitutionalAccounts::ROLES) + self::ROLE_LABELS;
        $query = User::with('roles:id,name', 'academicFaculties:id,name')->whereDoesntHave('roles', fn ($roles) => $roles->where('name', 'super-admin'))
            ->when($role === 'staff', fn ($query) => $query->whereHas('roles', fn ($roles) => $roles->whereIn('name', [...array_keys(InstitutionalAccounts::ROLES), 'admin'])))
            ->when(! in_array($role, ['staff', 'all'], true), fn ($query) => $query->whereHas('roles', fn ($roles) => $roles->where('name', $role)))
            ->when(($filters['state'] ?? null) === 'active', fn ($query) => $query->whereNull('deactivated_at'))
            ->when(($filters['state'] ?? null) === 'inactive', fn ($query) => $query->whereNotNull('deactivated_at'))
            ->when($filters['q'] ?? null, function ($query, $search) {
                foreach (array_filter(explode(' ', $search)) as $word) {
                    $query->where(fn ($match) => $match->where('first_name', 'like', "%{$word}%")->orWhere('last_name', 'like', "%{$word}%")
                        ->orWhere('post_name', 'like', "%{$word}%")->orWhere('email', 'like', "%{$word}%"));
                }
            });
        $present = fn (User $user) => [
            'id' => $user->id, 'name' => $user->full_name, 'email' => $user->email, 'verified' => $user->hasVerifiedEmail(),
            'active' => $user->deactivated_at === null, 'last_login_at' => $user->last_login_at,
            'roles' => $user->roles->pluck('name')->map(fn ($name) => $labels[$name] ?? $name)->values(),
            'faculties' => $user->academicFaculties->pluck('name')->values(),
        ];
        $selected = null;
        if (isset($filters['account'])) {
            $user = User::with('roles', 'academicFaculties')->whereDoesntHave('roles', fn ($roles) => $roles->where('name', 'super-admin'))->findOrFail($filters['account']);
            $selected = $present($user) + [
                'last_name' => $user->last_name, 'first_name' => $user->first_name, 'post_name' => $user->post_name,
                'is_self' => $user->is($request->user()), 'is_admin' => $user->roles->contains('name', 'admin'), 'is_student' => $user->roles->contains('name', 'student'),
                'identity_editable' => ! $user->studentProfile()->exists() && ! $user->enrollments()->exists(),
                'access' => $this->accounts->snapshot($user),
                'promotions' => $this->promotions($user),
                'history' => AcademicAudit::where('entity_type', 'users')->where('entity_id', $user->id)
                    ->where(fn ($query) => $query->where('action', 'like', 'institutional_%'))->latest('id')->limit(20)->get(['id', 'actor_id', 'action', 'reason', 'created_at'])
                    ->map(fn ($audit) => $audit->only(['id', 'action', 'reason', 'created_at']) + ['actor' => User::find($audit->actor_id)?->full_name]),
            ];
        }

        return Inertia::render('dashboard/accounts/Index', [
            'filters' => ['q' => $filters['q'] ?? '', 'role' => $role, 'state' => $filters['state'] ?? ''],
            'accounts' => $query->orderBy('last_name')->orderBy('first_name')->orderBy('id')->paginate(20)->withQueryString()->through($present),
            'selected' => $selected,
            'roles' => collect(InstitutionalAccounts::ROLES)->map(fn ($role, $key) => ['key' => $key] + $role + ['paused' => in_array($key, InstitutionalAccounts::PAUSED, true)])->values(),
            'permissions' => collect(InstitutionalAccounts::PERMISSIONS)->map(fn ($label, $key) => compact('key', 'label'))->values(),
            'faculties' => Faculty::orderBy('name')->get(['id', 'name']),
            'departments' => AcademicDepartment::with('faculty:id,name')->orderBy('name')->get(['id', 'name', 'faculty_id'])
                ->map(fn ($department) => ['id' => $department->id, 'name' => $department->name.' · '.$department->faculty?->name]),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->identityRules() + $this->accessRules());
        $user = $this->accounts->create($request->user(), $data);

        return to_route('dashboard.admin.accounts.index', ['account' => $user->id], 303)->with('success', 'Compte créé. Une invitation est envoyée à '.$user->email.'.');
    }

    public function identity(Request $request, User $account)
    {
        $this->accounts->identity($account, $request->user(), $request->validate($this->identityRules()));

        return $this->back($account, 'Identité enregistrée.');
    }

    public function access(Request $request, User $account)
    {
        $this->accounts->access($account, $request->user(), $request->validate($this->accessRules()));

        return $this->back($account, 'Fonctions et rattachements enregistrés.');
    }

    public function activation(Request $request, User $account)
    {
        $data = $request->validate(['active' => 'required|boolean', 'reason' => $this->reason()]);
        $this->accounts->activation($account, $request->user(), (bool) $data['active'], $data['reason']);

        return $this->back($account, $data['active'] ? 'Compte réactivé.' : 'Compte désactivé : ses sessions sont fermées.');
    }

    public function invitation(Request $request, User $account)
    {
        abort_if($account->hasRole('super-admin') || $account->deactivated_at !== null || $account->hasVerifiedEmail(), 422, 'Ce compte n’attend pas d’activation.');
        $this->accounts->invite($account);

        return $this->back($account, 'Invitation renvoyée.');
    }

    private function back(User $account, string $message)
    {
        return to_route('dashboard.admin.accounts.index', ['account' => $account->id], 303)->with('success', $message);
    }

    /** Promotions ouvertes où l'étudiant est confirmé. */
    private function promotions(User $user): array
    {
        return AcademicPromotion::with('academicYear:id,title')->where('is_active', true)->whereHas('academicYear', fn ($year) => $year->where('status', 'open'))
            ->whereIn('id', \App\Models\Student\AcademicEnrollment::where('enrollment_status', 'confirmed')
                ->whereHas('profile', fn ($profile) => $profile->where('user_id', $user->id))->select('academic_promotion_id'))
            ->get()->map(fn ($promotion) => ['id' => $promotion->id, 'name' => $promotion->name.' · '.$promotion->academicYear->title])->all();
    }

    private function identityRules(): array
    {
        return ['last_name' => 'required|string|max:100', 'first_name' => 'required|string|max:100', 'post_name' => 'nullable|string|max:100',
            'email' => 'required|email|max:255', 'reason' => $this->reason()];
    }

    private function accessRules(): array
    {
        return [
            'roles' => 'present|array', 'roles.*' => ['string', 'distinct', Rule::in(array_keys(InstitutionalAccounts::ROLES))],
            'permissions' => 'sometimes|array', 'permissions.*' => ['string', 'distinct', Rule::in(array_keys(InstitutionalAccounts::PERMISSIONS))],
            'faculties' => 'sometimes|array', 'faculties.*' => 'integer|distinct|exists:faculties,id',
            'departments' => 'sometimes|array', 'departments.*' => 'integer|distinct|exists:academic_departments,id',
            'promotions' => 'sometimes|array', 'promotions.*' => 'integer|distinct|exists:academic_promotions,id',
            'reason' => $this->reason(),
        ];
    }

    private function reason(): string
    {
        return 'required|string|min:8|max:500';
    }
}

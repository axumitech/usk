<?php

namespace App\Modules\Platform\Infrastructure\Http\Controllers;

use App\Models\User;
use App\Modules\Student\Application\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

/** Désignation et retrait de l'administrateur institutionnel de l'université. */
final class PlatformAdministratorController
{
    public function index()
    {
        return Inertia::render('dashboard/platform/Administrators');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email|max:255', 'operation' => ['required', Rule::in(['grant', 'revoke'])],
            'reason' => 'required|string|min:8|max:500', 'current_password' => 'required|current_password:web',
        ]);
        DB::transaction(function () use ($data, $request) {
            // Serialize the last-administrator check across concurrent delegations.
            $admin = Role::where(['name' => 'admin', 'guard_name' => 'web'])->lockForUpdate()->firstOrFail();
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
}

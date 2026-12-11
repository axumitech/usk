<?php

namespace App\Modules\Student\Infrastructure\Http\Controllers;

use App\Models\Student\StudentProfile;
use App\Modules\Student\Application\Services\AcademicAccessService;
use App\Modules\Student\Application\Services\Audit;
use App\Modules\Student\Application\Services\StudentPeers;
use App\Modules\Student\Application\Services\StudentPortalContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

final class StudentPeersController
{
    public function __construct(
        private StudentPortalController $portal,
        private StudentPortalContext $context,
        private AcademicAccessService $access,
        private StudentPeers $peers,
    ) {}

    public function colleagues(Request $request): Response
    {
        $currentYear = $this->context->currentYearId();
        $entry = $this->portal->context($request, $currentYear);
        $unavailable = $this->peers->unavailable($entry);

        return Inertia::render('dashboard/student/Colleagues', [
            'studentChrome' => fn () => $this->context->forEnrollment($entry, $this->access->permissions($entry), $currentYear),
            'academic_id' => $entry->id,
            'class_label' => $this->peers->classLabel($entry),
            'unavailable' => $unavailable,
            'colleagues' => fn () => $unavailable ? [] : $this->peers->colleagues($entry),
            'my_shared_count' => count(StudentPeers::sharedFields($entry->getRelationValue('profile'))),
        ]);
    }

    public function colleaguePhoto(Request $request, string $key): FileResponse
    {
        $entry = $this->portal->context($request);
        abort_if($this->peers->unavailable($entry) !== null, 404);
        $peer = $this->peers->findColleague($entry, $key);
        $photo = $peer ? $this->peers->colleaguePhoto($peer) : null;
        abort_unless($photo && Storage::disk($photo[0])->exists($photo[1]), 404);

        return $this->image($photo[0], $photo[1]);
    }

    public function teachers(Request $request): Response
    {
        $currentYear = $this->context->currentYearId();
        $entry = $this->portal->context($request, $currentYear);
        $unavailable = $this->peers->unavailable($entry);
        $permissions = $this->access->permissions($entry);
        if (! $unavailable && ! $permissions['courses_view']['allowed']) {
            $unavailable = $permissions['courses_view']['reason'] ?? 'L’accès à vos cours est actuellement indisponible.';
        }

        return Inertia::render('dashboard/student/Teachers', [
            'studentChrome' => fn () => $this->context->forEnrollment($entry, $permissions, $currentYear),
            'academic_id' => $entry->id,
            'class_label' => $this->peers->classLabel($entry),
            'unavailable' => $unavailable,
            'teachers' => fn () => $unavailable ? [] : $this->peers->teachers($entry),
        ]);
    }

    public function teacherPhoto(Request $request, string $key): FileResponse
    {
        $entry = $this->portal->context($request);
        abort_if($this->peers->unavailable($entry) !== null, 404);
        $professor = $this->peers->findTeacher($entry, $key);
        $disk = $professor?->portraitDisk();
        abort_unless($disk && Storage::disk($disk)->exists($professor->photo), 404);

        return $this->image($disk, $professor->photo);
    }

    public function updateSharing(Request $request): RedirectResponse
    {
        $entry = $this->portal->context($request);
        $data = $request->validate([
            'fields' => ['present', 'array'],
            'fields.*' => ['string', 'distinct', Rule::in(array_keys(StudentPeers::SHAREABLE))],
        ]);
        DB::transaction(function () use ($request, $entry, $data) {
            $profile = StudentProfile::query()->lockForUpdate()->findOrFail($entry->student_profile_id);
            $before = StudentPeers::sharedFields($profile);
            $profile->shared_fields = array_values(array_intersect(array_keys(StudentPeers::SHAREABLE), $data['fields']));
            $profile->save();
            Audit::record($request->user()->id, 'student_sharing_updated', $profile, 'Préférences de partage avec les collègues.', [
                'before' => $before, 'after' => $profile->shared_fields,
            ]);
        });

        return back(303)->with('success', 'Vos préférences de partage ont été enregistrées.');
    }

    private function image(string $disk, string $path): FileResponse
    {
        $mime = Storage::disk($disk)->mimeType($path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return Storage::disk($disk)->response($path, null, [
            'Content-Type' => $mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

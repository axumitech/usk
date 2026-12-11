<?php

namespace App\Modules\Student\Application\Services;

use App\Models\Classes;
use App\Models\Enrollment;
use App\Models\Professor;
use App\Models\Student\AcademicEnrollment;
use App\Models\Student\AcademicOffering;
use App\Models\Student\StudentProfile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Annuaire de classe de l'espace étudiant : collègues de la même promotion et enseignants des cours suivis.
 * Tout le filtrage de la vie privée se fait ici : un champ non partagé ne quitte jamais le serveur.
 */
final class StudentPeers
{
    /** Champs qu'un étudiant peut choisir de partager ; le nom et le prénom le sont toujours. */
    public const SHAREABLE = [
        'photo' => 'Photo de profil',
        'email' => 'Adresse email',
        'phone' => 'Téléphone',
        'birthday' => 'Anniversaire (jour et mois)',
        'birth_place' => 'Lieu de naissance',
        'province' => 'Province d’origine',
        'residence_commune' => 'Commune de résidence',
        'home_address' => 'Adresse du domicile',
        'diploma_school' => 'École secondaire d’origine',
    ];

    private const ROLES = ['lead' => 'Titulaire', 'primary_assistant' => 'Assistant', 'assistant' => 'Assistant', 'instructor' => 'Intervenant'];

    public function __construct(private AcademicAccessService $access, private StudentPortalContext $context) {}

    /** @return list<string> */
    public static function sharedFields(StudentProfile $profile): array
    {
        $chosen = is_array($profile->shared_fields) ? $profile->shared_fields : [];

        return array_values(array_intersect(array_keys(self::SHAREABLE), $chosen));
    }

    /** Raison de la fermeture de l'annuaire pour cette inscription, ou null s'il est accessible. */
    public function unavailable(AcademicEnrollment $entry): ?string
    {
        if ($entry->academic_year_id !== $this->context->currentYearId()) {
            return 'Vos collègues et vos professeurs sont présentés pour votre inscription de l’année académique en cours.';
        }
        if (! self::active($entry)) {
            return 'Cette liste s’ouvre lorsque votre inscription de l’année est confirmée.';
        }

        return null;
    }

    public function classLabel(AcademicEnrollment $entry): string
    {
        $group = self::relation($entry, 'group');
        $promotion = self::relation($entry, 'promotion') ?? $group?->promotion;

        // Le nom de promotion porte déjà le niveau et le programme.
        if ($promotion !== null && $promotion->name) {
            return $promotion->name;
        }

        return implode(' · ', array_filter([self::relation($entry, 'level')->title, self::relation($entry, 'department')?->name]));
    }

    /** Inscriptions actives de la même année, du même niveau et de la même promotion (ou du même département). */
    public function classmates(AcademicEnrollment $entry): Builder
    {
        $promotionId = $entry->academic_promotion_id ?? self::relation($entry, 'group')?->academic_promotion_id;
        $departmentId = $entry->getAttribute('academic_department_id');

        return AcademicEnrollment::query()
            ->where('academic_year_id', $entry->academic_year_id)
            ->where('level_id', $entry->level_id)
            ->where('student_profile_id', '!=', $entry->student_profile_id)
            ->where('enrollment_status', 'confirmed')
            ->whereIn('student_profile_id', StudentProfile::query()->where('student_status', 'active')->select('id'))
            ->whereIn('application_id', Enrollment::query()->where('status', 'validated')->select('id'))
            ->when($promotionId,
                fn ($q) => $q->where(fn ($same) => $same->where('academic_promotion_id', $promotionId)
                    ->orWhere(fn ($legacy) => $legacy->whereNull('academic_promotion_id')
                        ->whereIn('class_id', Classes::query()->where('academic_promotion_id', $promotionId)->select('id')))),
                fn ($q) => $departmentId
                    ? $q->where('academic_department_id', $departmentId)
                    : $q->whereNull('academic_department_id'));
    }

    /** @return list<array<string, mixed>> */
    public function colleagues(AcademicEnrollment $entry): array
    {
        $label = $this->classLabel($entry);
        $peers = $this->loadClassmates($entry);
        usort($peers, fn ($a, $b) => strcmp(self::sortName(self::relation(self::relation($a, 'profile'), 'user')), self::sortName(self::relation(self::relation($b, 'profile'), 'user'))));

        return array_map(fn ($peer) => $this->presentColleague($entry, $peer, $label), $peers);
    }

    public function findColleague(AcademicEnrollment $entry, string $key): ?AcademicEnrollment
    {
        foreach ($this->loadClassmates($entry) as $peer) {
            if (hash_equals($this->key('colleague', $entry, $peer->id), $key)) {
                return $peer;
            }
        }

        return null;
    }

    /** Fichier de la photo partagée : [disque, chemin, type MIME] ou null. */
    public function colleaguePhoto(AcademicEnrollment $peer): ?array
    {
        $profile = self::relation($peer, 'profile');
        if (! in_array('photo', self::sharedFields($profile), true)) {
            return null;
        }
        if ($profile->photo_path) {
            return ['local', $profile->photo_path, $profile->photo_mime];
        }
        $document = self::relation($peer, 'application')?->getRelationValue('documents')?->first();

        return $document ? [$document->disk, $document->path, $document->mime] : null;
    }

    /** @return list<AcademicEnrollment> */
    private function loadClassmates(AcademicEnrollment $entry): array
    {
        $peers = [];
        foreach ($this->classmates($entry)->with(['profile.user', 'application.documents' => fn ($q) => $this->applicationPhotos($q)])->get() as $peer) {
            if ($peer instanceof AcademicEnrollment) {
                $peers[] = $peer;
            }
        }

        return $peers;
    }

    private function presentColleague(AcademicEnrollment $entry, AcademicEnrollment $peer, string $label): array
    {
        $profile = self::relation($peer, 'profile');
        $user = self::relation($profile, 'user');
        $details = $profile->personal_details ?? [];
        $key = $this->key('colleague', $entry, $peer->id);
        $photo = $this->colleaguePhoto($peer);
        $values = [
            'email' => fn () => $user->email,
            'phone' => fn () => $details['phone'] ?? null,
            'birthday' => fn () => $this->birthday($details['birth_date'] ?? null),
            'birth_place' => fn () => $details['birth_place'] ?? null,
            'province' => fn () => ($details['province'] ?? null) === 'other' ? ($details['other_province'] ?? null) : ($details['province'] ?? null),
            'residence_commune' => fn () => $details['residence_commune'] ?? null,
            'home_address' => fn () => $details['home_address'] ?? null,
            'diploma_school' => fn () => $details['diploma_school'] ?? null,
        ];
        $shared = [];
        foreach (self::sharedFields($profile) as $field) {
            $value = isset($values[$field]) ? $values[$field]() : null;
            if (is_string($value) && trim($value) !== '') {
                $shared[] = ['field' => $field, 'label' => self::SHAREABLE[$field], 'value' => trim($value)];
            }
        }

        return [
            'key' => $key,
            'first_name' => $user->first_name,
            'post_name' => $user->post_name,
            'last_name' => $user->last_name,
            'class' => $label,
            'photo_url' => $photo ? route('dashboard.student.colleagues.photo', [
                'key' => $key, 'academic' => $entry->id, 'v' => substr(sha1($photo[1]), 0, 12),
            ], false) : null,
            'details' => $shared,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function teachers(AcademicEnrollment $entry): array
    {
        $members = [];
        foreach ($this->teachingOfferings($entry) as $offering) {
            $title = $this->access->reference($entry, self::relation($offering, 'course'), self::relation($offering, 'curriculumItem'))['title'];
            $course = ['title' => $title, 'url' => '/app/dashboard/student/courses/'.$offering->course_id.'?academic='.$entry->id];
            foreach ($this->team($offering) as [$professor, $role]) {
                $members[$professor->id] ??= ['professor' => $professor, 'courses' => []];
                $members[$professor->id]['courses'][$title.'|'.$role] = $course + ['role' => $role];
            }
        }
        usort($members, fn ($a, $b) => strcmp(self::sortName($a['professor']), self::sortName($b['professor'])));

        return array_map(function (array $member) use ($entry) {
            $professor = $member['professor'];
            $key = $this->key('teacher', $entry, $professor->id);
            $courses = array_values($member['courses']);
            usort($courses, fn ($a, $b) => strcmp($a['title'], $b['title']));
            $faculties = array_values(array_unique(self::relation($professor, 'faculties')->pluck('name')->all()));
            sort($faculties);

            return [
                'key' => $key,
                'first_name' => $professor->first_name,
                'last_name' => $professor->last_name,
                'photo_url' => $professor->portraitDisk() ? route('dashboard.student.teachers.photo', [
                    'key' => $key, 'academic' => $entry->id, 'v' => substr(sha1((string) $professor->photo), 0, 12),
                ], false) : null,
                'speciality' => $professor->speciality,
                'biography' => $professor->biography,
                'faculties' => $faculties,
                'courses' => $courses,
            ];
        }, $members);
    }

    public function findTeacher(AcademicEnrollment $entry, string $key): ?Professor
    {
        foreach ($this->teachingOfferings($entry) as $offering) {
            foreach ($this->team($offering) as [$professor]) {
                if (hash_equals($this->key('teacher', $entry, $professor->id), $key)) {
                    return $professor;
                }
            }
        }

        return null;
    }

    /** @return list<AcademicOffering> */
    private function teachingOfferings(AcademicEnrollment $entry): array
    {
        if (! $this->access->decision($entry, 'courses_view')['allowed']) {
            return [];
        }
        $offerings = [];
        $query = $this->access->offerings($entry)
            ->with(['course', 'curriculumItem.unit.items', 'professor.faculties', 'assistant.faculties',
                'assignments' => fn ($q) => $q->whereNull('ends_at')->with('professor.faculties')])
            ->orderBy('id');
        foreach ($query->get() as $offering) {
            if ($offering instanceof AcademicOffering) {
                $offerings[] = $offering;
            }
        }

        return $offerings;
    }

    /** @return list<array{0: Professor, 1: string}> */
    private function team(AcademicOffering $offering): array
    {
        $candidates = [[self::relation($offering, 'professor'), 'lead'], [self::relation($offering, 'assistant'), 'primary_assistant']];
        foreach (self::relation($offering, 'assignments') as $assignment) {
            $candidates[] = [self::relation($assignment, 'professor'), $assignment->role];
        }
        $team = [];
        foreach ($candidates as [$professor, $role]) {
            if ($professor instanceof Professor && $professor->is_active && ! isset($team[$professor->id])) {
                $team[$professor->id] = [$professor, self::ROLES[$role] ?? 'Enseignant'];
            }
        }

        return array_values($team);
    }

    /** Identifiant opaque, propre à l'inscription qui consulte : aucun identifiant technique n'est exposé. */
    private function key(string $kind, AcademicEnrollment $viewer, int $id): string
    {
        return substr(hash_hmac('sha256', $kind.':'.$viewer->id.':'.$id, (string) config('app.key')), 0, 24);
    }

    private function applicationPhotos($query)
    {
        return $query->where('key', 'like', '%photo%')->where('review_status', 'accepted')
            ->whereIn('mime', ['image/jpeg', 'image/png', 'image/webp']);
    }

    private function birthday(mixed $date): ?string
    {
        if (! is_string($date) || $date === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($date)->locale('fr')->translatedFormat('j F');
        } catch (\Throwable) {
            return null;
        }
    }

    private static function active(AcademicEnrollment $entry): bool
    {
        return $entry->enrollment_status === 'confirmed'
            && self::relation($entry, 'profile')->student_status === 'active'
            && self::relation($entry, 'application')?->status?->value === 'validated';
    }

    private static function sortName(mixed $person): string
    {
        return mb_strtolower($person->last_name.' '.$person->first_name);
    }

    /** Relation chargée à la demande ; les modèles historiques ne déclarent pas leurs relations. */
    private static function relation(Model $model, string $name): mixed
    {
        return $model->getRelationValue($name);
    }
}

<?php

namespace Database\Seeders\FinalQa;

use App\Models\Student\AcademicAttendance;
use App\Models\Student\AcademicEnrollment;
use App\Models\Student\AcademicOfficialResult;
use App\Models\Student\AcademicProgression;
use App\Models\User;
use App\Modules\Documents\Application\DocumentPdf;
use App\Modules\Enrollment\Application\UseCases\RejectEnrollmentUseCase;
use App\Modules\Enrollment\Application\UseCases\ReviewEnrollment;
use App\Modules\Student\Application\Services\AcademicEnrollmentService;
use App\Modules\Student\Application\Services\AcademicProgressionService;
use App\Modules\Student\Application\Services\Audit;
use App\Modules\Student\Application\Services\FeeTariffService;
use App\Modules\Student\Application\Services\StudentFinanceService;
use App\Modules\Student\Application\Services\StudentPaymentProofs;
use Database\Seeders\RecetteV2\HistoricalAcademicFixtures;
use Database\Seeders\RecetteV2\StudentFinanceFixtures;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class UniversityPopulation
{
    public function __construct(private StudentFinanceFixtures $finance, private HistoricalAcademicFixtures $history) {}

    /**
     * Past-year cohort of each program. A row: [past level, jury decision, payment this year, department index, Droit address].
     * Departments exist only from the choice level (L3, Master): earlier rows have none.
     */
    private const LICENCE = [
        ['L1', 'pass_demo', 'full', null, 'etudiant.paye'],
        ['L1', 'pass_demo', 'partial', null, 'etudiant.partiel'],
        ['L1', 'repeat_demo', 'full', null, 'etudiant.echec'],
        ['L1', 'resit_demo', null, null, 'etudiant.rattrapage'],
        ['L2', 'pass_demo', 'full', 0, 'etudiant.l3'],
        ['L2', 'pass_demo', 'proof', 1, 'etudiant.justificatif'],
        ['L2', 'pass_demo', 'rejected', 0, 'etudiant.rejete'],
        ['L2', 'repeat_demo', 'debt', null, 'etudiant.dette'],
        ['L3', 'pass_demo', 'full', 0, 'etudiant.reussi'],
        ['L3', 'pass_demo', 'partial', 1, 'etudiant.master'],
        ['L3', 'repeat_demo', 'full', 1, 'etudiant.redouble'],
    ];

    private const MASTER = [
        ['M1', 'pass_demo', 'full', 1, 'etudiant.m2'],
        ['M1', 'pass_demo', 'partial', 0, 'etudiant.m2b'],
    ];

    /** @return list<array{0:string,1:string,2:?string,3:?int,4:string}> */
    private function cohort(array $catalog, string $key): array
    {
        $rows = isset($catalog['levels'][$key]['M1']) ? self::MASTER : self::LICENCE;
        foreach ($rows as $index => $row) {
            if ($catalog['faculty_codes'][$key] !== 'dr') {
                $rows[$index][4] = sprintf('etudiant.%s.%02d', $key, $index + 1);
            }
        }

        return $rows;
    }

    public function historical(array $catalog, User $admin, UniversityAccounts $accounts, ?array $positions = null): array
    {
        $students = [];
        $index = 0;
        foreach (array_keys($catalog['programs']) as $key) {
            $cashier = $this->staff($catalog, $key, 'finance-officer');
            foreach ($this->cohort($catalog, $key) as $position => [$level, , , $department, $local]) {
                if ($positions !== null && ! in_array($position, $positions, true)) {
                    continue;
                }
                $student = $accounts->student($local, $index++);
                $departmentId = $department === null ? null : $catalog['department_options'][$key][$department]->id;
                $entry = $this->finance->admit($student, $admin, $catalog, 'past', $key, $level, $departmentId);
                $this->finance->pay($entry, $cashier, $admin, '100.00', $this->finance->firstObligation($entry), 'past-'.$local);
                $this->finance->register($entry->refresh(), $admin, $catalog, 'past', $key, $level);
                $students[$key][$level][$local] = $entry;
            }
            fwrite(STDERR, "Admissions historiques préparées pour $key.".PHP_EOL);
        }

        return $students;
    }

    private function staff(array $catalog, string $key, string $role): User
    {
        return User::where('email', $role.'.'.$catalog['faculty_codes'][$key].'@usk.test')->sole();
    }

    public function results(array $catalog, array $students, User $admin, array $witnessDecisions = []): void
    {
        foreach ($students as $key => $byLevel) {
            $teacher = User::findOrFail($catalog['professors'][$key]->user_id);
            $publisher = $this->staff($catalog, $key, 'dean');
            foreach ($byLevel as $level => $entries) {
                $decisions = $scores = $sources = [];
                $planned = array_column($this->cohort($catalog, $key), 1, 4);
                foreach (array_keys($entries) as $local) {
                    $decisions[$local] = $witnessDecisions[$local] ?? $planned[$local];
                    $scores[$local] = match ($decisions[$local]) {
                        'repeat_demo' => ['6.00', '8.00'], 'resit_demo' => ['11.00', '8.00'], default => ['16.00', '14.00'],
                    };
                }
                foreach ($catalog['offerings']['past'][$key][$level] as $index => $offer) {
                    $resources = $this->history->work($offer, $teacher, $admin, $entries, $index, $scores);
                    foreach ($resources as $resource) {
                        $sources[$offer->curriculum_item_id][$resource->assessment()->sole()->id] = 5000;
                    }
                    $session = $offer->sessions()->sole();
                    Carbon::withTestNow($session->ends_at->copy()->addHour(), function () use ($session, $offer, $entries, $teacher, $admin) {
                        foreach (array_values($entries) as $position => $entry) {
                            $registration = $offer->registrations()->where('academic_enrollment_id', $entry->id)->sole();
                            $record = AcademicAttendance::create(['academic_session_id' => $session->id, 'academic_enrollment_id' => $entry->id,
                                'academic_course_registration_id' => $registration->id, 'status' => $position % 5 === 0 ? 'absent' : 'present',
                                'recorded_by' => $teacher->id]);
                            Audit::record($teacher->id, 'attendance_status_changed', $record, UniversityCatalog::REASON, ['to' => $record->status]);
                            if ($position === 0) {
                                app(UniversityRecords::class)->justify($record, $entry->profile->user, $admin);
                            }
                        }
                        $session->update(['attendance_closed_at' => now(), 'attendance_revision' => 1]);
                        Audit::record($teacher->id, 'attendance_recorded', $session, UniversityCatalog::REASON, ['count' => count($entries)]);
                    });
                }
                app(UniversityRecords::class)->practice($catalog['offerings']['past'][$key][$level][0], $teacher, $entries);
                Carbon::withTestNow('2026-06-20 10:00:00 Africa/Kinshasa',
                    fn () => $this->history->deliberation($admin, $publisher, $catalog, $key, $sources, $level, $decisions, true));
                if (count($entries) >= 3) {
                    Carbon::withTestNow('2026-06-22 10:00:00 Africa/Kinshasa',
                        fn () => app(UniversityRecords::class)->appeal(array_values($entries)[2], $admin, $publisher));
                }
                if ($key === 'drl' && $level === 'L1') {
                    $convoked = AcademicOfficialResult::published()->whereIn('academic_enrollment_id', collect($entries)->pluck('id'))
                        ->where('decision', 'resit_demo')->pluck('academic_enrollment_id')->all();
                    app(UniversityRecords::class)->resit($catalog['offerings']['past'][$key][$level][1], $teacher, $admin, $entries, $convoked);
                }
                Carbon::withTestNow('2026-09-20 10:00:00 Africa/Kinshasa', function () use ($entries, $admin) {
                    foreach ($entries as $entry) {
                        $entry->refresh();
                        app(AcademicEnrollmentService::class)->transition($entry, $admin, [
                            'expected_status' => 'confirmed', 'expected_context' => AcademicEnrollmentService::contextToken($entry),
                            'enrollment_status' => 'completed', 'operation_key' => (string) Str::uuid(), 'reason' => UniversityCatalog::REASON,
                        ]);
                    }
                });
            }
            fwrite(STDERR, "Jurys et présences historiques préparés pour $key.".PHP_EOL);
        }
    }

    public function renew(array $catalog, array $students, User $admin, UniversityAccounts $accounts): void
    {
        $service = app(AcademicProgressionService::class);
        $this->candidates($catalog, $admin, $accounts);
        $newcomers = ['drl' => ['etudiant.nouveau', 'Solange', 'Mabiala'], 'spl' => ['nouveau.spl', 'Prisca', 'Tshilumba']];
        foreach ($students as $key => $byLevel) {
            $levels = array_keys($catalog['levels'][$key]);
            $cashier = $this->staff($catalog, $key, 'finance-officer');
            if (isset($newcomers[$key])) {
                [$local, $name, $surname] = $newcomers[$key];
                $new = $this->finance->admit($accounts->create($local, $name, $surname, 'user', 'female'), $admin, $catalog, 'current', $key, $levels[0]);
                $this->finance->pay($new, $cashier, $admin, '30.00', $this->finance->firstObligation($new), 'admission-'.$key);
                $this->finance->register($new->refresh(), $admin, $catalog, 'current', $key, $levels[0]);
            }
            $plan = [];
            foreach ($this->cohort($catalog, $key) as [, , $payment, $department, $local]) {
                $plan[$local] = [$payment, $department];
            }
            foreach ($byLevel as $sourceLevel => $entries) {
                $position = array_search($sourceLevel, $levels, true);
                foreach ($entries as $local => $entry) {
                    [$payment, $department] = $plan[$local];
                    $result = AcademicOfficialResult::published()->where('academic_enrollment_id', $entry->id)->sole();
                    // Passing the last Licence year leads to the first Master year: a separate program of the same faculty.
                    [$targetKey, $targetLevel] = match ($result->decision) {
                        'repeat_demo' => [$key, $sourceLevel],
                        'pass_demo' => isset($levels[$position + 1]) ? [$key, $levels[$position + 1]] : [$this->master($catalog, $key), 'M1'],
                        default => [null, null],
                    };
                    if ($targetKey === null) {
                        continue;
                    }
                    $service->decide($entry->refresh(), $admin, ['level_id' => $catalog['levels'][$targetKey][$targetLevel]->id,
                        'academic_year_id' => $catalog['current_year']->id, 'academic_official_result_id' => $result->id,
                        'target_curriculum_version_id' => $catalog['versions']['current'][$targetKey]->id, 'reason' => UniversityCatalog::REASON]);
                    $decision = AcademicProgression::where('source_enrollment_id', $entry->id)->sole();
                    $target = $service->start($decision, $entry->profile);
                    app(FeeTariffService::class)->applyToEnrollment($target, $admin->id);
                    $departmentId = $department === null ? null : $catalog['department_options'][$targetKey][$department]->id;
                    $this->finance->assignGroup($target, $admin, $catalog, 'current', $targetKey, $targetLevel, $departmentId);
                    $this->payment($target->refresh(), $payment, $cashier, $admin, $entry->profile->user);
                    if ($target->refresh()->enrollment_status === 'confirmed') {
                        $this->finance->register($target, $admin, $catalog, 'current', $targetKey, $targetLevel);
                    }
                    if ($local === array_key_first($entries) && $sourceLevel === $levels[0] && $targetLevel !== $sourceLevel) {
                        $entry->profile->user->assignRole('promotion-representative');
                        DB::table('promotion_representatives')->insert([
                            'user_id' => $entry->profile->user_id,
                            'academic_promotion_id' => $catalog['promotions']['current'][$targetKey][$targetLevel]->id,
                        ]);
                    }
                }
            }
            app(UniversityRecords::class)->currentExam($catalog['offerings']['current'][$key][$levels[0]][1],
                User::findOrFail($catalog['professors'][$key]->user_id));
            fwrite(STDERR, "Réinscriptions préparées pour $key.".PHP_EOL);
        }
    }

    /** The Master program that follows a Licence in the same faculty. */
    private function master(array $catalog, string $key): string
    {
        foreach (array_keys($catalog['programs']) as $other) {
            if ($other !== $key && isset($catalog['levels'][$other]['M1']) && $catalog['faculty_codes'][$other] === $catalog['faculty_codes'][$key]) {
                return $other;
            }
        }
        throw new \LogicException('Aucun master ne suit la licence '.$key.'.');
    }

    /** full: everything paid; partial: 45 %; proof / rejected: 30 % plus a bank slip sent by the student; debt: nothing paid. */
    private function payment(AcademicEnrollment $target, ?string $scenario, User $cashier, User $admin, User $student): void
    {
        $amount = ['full' => '100.00', 'partial' => '45.00', 'proof' => '30.00', 'rejected' => '30.00'][$scenario] ?? null;
        if ($amount !== null) {
            $this->finance->pay($target, $cashier, $admin, $amount, $this->finance->firstObligation($target), 'current-'.$target->id);
        }
        if ($scenario === 'partial') {
            $finance = app(StudentFinanceService::class);
            $payment = $finance->record($target, $cashier, ['kind' => 'unallocated', 'method' => 'bank_transfer', 'amount' => '12.00',
                'reference' => 'RAW-ERR-'.$target->id, 'note' => 'Saisie en double, annulée par la caisse.']);
            $finance->transition($payment, $admin, 'cancelled', UniversityCatalog::REASON);
        }
        if (in_array($scenario, ['proof', 'rejected'], true)) {
            $ref = 'RAW-'.str_pad((string) (40210 + $target->id), 8, '0', STR_PAD_LEFT);
            $pdf = app(DocumentPdf::class)->render('<h1>Bordereau de versement Rawbank</h1><p>Référence '.$ref.' — frais académiques.</p>');
            $proof = app(StudentPaymentProofs::class)->submit($target->refresh(), $student, ['amount' => '20.00', 'kind' => 'tuition',
                'method' => 'bank_transfer', 'reference' => $ref], UploadedFile::fake()->createWithContent('bordereau-rawbank.pdf', $pdf));
            if ($scenario === 'rejected') {
                app(StudentPaymentProofs::class)->review($proof, $cashier, 'reject',
                    'Référence introuvable sur le relevé de la banque. Renvoyez un bordereau lisible.');
            }
        }
    }

    /** Applicants of the current campaign: one waiting, one admitted (fees not yet paid), one refused. */
    private function candidates(array $catalog, User $admin, UniversityAccounts $accounts): void
    {
        foreach ([['candidat.attente', 'Mireille', 'Nkulu', 'drl'], ['candidat.admis', 'Daniel', 'Kitoko', 'drl'],
            ['candidat.refuse', 'Yvette', 'Mwamba', 'drl'], ['candidat.spl', 'Benjamin', 'Lunda', 'spl']] as [$local, $name, $surname, $key]) {
            if (! isset($catalog['programs'][$key])) {
                continue;
            }
            $candidate = $accounts->create($local, $name, $surname, 'user', in_array($name, ['Mireille', 'Yvette'], true) ? 'female' : 'male');
            $candidate->assignRole('candidate');
            if ($local === 'candidat.admis') {
                $this->finance->admit($candidate, $admin, $catalog, 'current', $key, 'L1');

                continue;
            }
            $application = $this->finance->submit($candidate, $catalog, 'current', $key, 'L1');
            if ($local === 'candidat.refuse') {
                app(ReviewEnrollment::class)->start($application->id, $admin->id);
                app(RejectEnrollmentUseCase::class)->execute($application->id, $admin->id,
                    'Diplôme d’État non conforme : la section suivie ne donne pas accès à cette filière.');
            }
        }
    }
}

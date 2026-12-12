<?php

use App\Models\Enrollment;
use App\Models\Student\AcademicEnrollment;
use App\Modules\Platform\Application\ModuleSchedule;
use App\Modules\Student\Application\Services\FeeTariffService;
use App\Modules\Student\Application\Services\StudentAdmissionService;
use App\Modules\Student\Application\Services\StudentFinanceService;
use App\Modules\Student\Application\Services\StudentMatriculeMigration;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('student:activate-validated {--dry-run : Afficher uniquement les dossiers à traiter} {--notify : Notifier les nouveaux accès}', function () {
    $entries = Enrollment::where('status', 'validated')->whereDoesntHave('academicEnrollment')->get();
    $failures = 0;
    foreach ($entries as $application) {
        if ($this->option('dry-run')) {
            $this->line($application->reference);

            continue;
        }
        try {
            app(StudentAdmissionService::class)->activate($application, null, (bool) $this->option('notify'));
            $this->info('Activé : '.$application->reference);
        } catch (Throwable $e) {
            $failures++;
            $this->error($application->reference.' : '.$e->getMessage());
        }
    }

    return $failures ? 1 : 0;
})->purpose('Activer les espaces des dossiers déjà validés, sans recréer de compte ou de matricule.');

Artisan::command('student:migrate-matricules {--dry-run : Prévisualiser sans modifier les données}', function () {
    try {
        $changes = app(StudentMatriculeMigration::class)->run((bool) $this->option('dry-run'));
        foreach ($changes as $change) {
            $this->line($change['reference'].' : '.$change['previous'].' → '.$change['matricule']);
        }
        $this->info(count($changes).' dossier(s) '.($this->option('dry-run') ? 'à synchroniser (simulation sans écriture).' : 'synchronisé(s).'));

        return 0;
    } catch (Throwable $exception) {
        $this->error('Aucune modification conservée : '.$exception->getMessage());

        return 1;
    }
})->purpose('Convertir et synchroniser les anciens matricules sans modifier les comptes ni les décisions.');

Artisan::command('student:confirm-covered-enrollments', function () {
    $finance = app(StudentFinanceService::class);
    AcademicEnrollment::where('enrollment_status', 'pending_confirmation')
        ->whereHas('obligations', fn ($query) => $query->where('kind', 'tuition')->where('installment', 1))
        ->select('id')->eachById(function (AcademicEnrollment $candidate) use ($finance) {
            DB::transaction(function () use ($candidate, $finance) {
                $entry = AcademicEnrollment::lockForUpdate()->find($candidate->id);
                if ($entry) {
                    $finance->confirmPendingEnrollment($entry);
                }
            });
        });
})->purpose('Confirmer les inscriptions en attente au seuil financier configuré, y compris lors de la prise d’effet d’une aide.');

Schedule::command('student:confirm-covered-enrollments')->daily()->timezone('Africa/Kinshasa');

Artisan::command('student:apply-effective-tuition-tariffs', function () {
    app(FeeTariffService::class)->applyEffectiveTuition();
})->purpose('Appliquer les barèmes en vigueur aux inscriptions validées qui attendent leurs échéances.');

Schedule::command('student:apply-effective-tuition-tariffs')->hourly()->withoutOverlapping();

Artisan::command('student:apply-effective-fee-tariffs', function () {
    app(FeeTariffService::class)->applyEffectiveAncillaryFees();
})->purpose('Appliquer les barèmes de frais complémentaires en vigueur aux inscriptions éligibles.');

Schedule::command('student:apply-effective-fee-tariffs')->hourly()->withoutOverlapping();

// Journal d'audit scellé (lot B) : vérification et ancre envoyée hors du serveur chaque jour.
Schedule::command('usk:audit-anchor')->dailyAt('06:00')->timezone('Africa/Kinshasa')->withoutOverlapping();

// Sauvegardes (lot D) : chiffrées chaque nuit, fraîcheur et empreinte contrôlées le matin (alerte sinon).
Schedule::command('usk:backup --trigger=schedule')->dailyAt('02:00')->timezone('Africa/Kinshasa')->withoutOverlapping(120);
Schedule::command('usk:backup-check --trigger=schedule')->dailyAt('08:00')->timezone('Africa/Kinshasa');

// Détection d'intrusion (lot C) : rapport quotidien des événements de sécurité.
Schedule::command('usk:security-digest')->dailyAt('07:00')->timezone('Africa/Kinshasa')->withoutOverlapping();

// Conservation des événements de sécurité (12 mois par défaut) ; le journal d'audit scellé n'est jamais purgé.
Schedule::command('usk:security-prune')->dailyAt('03:30')->timezone('Africa/Kinshasa')->withoutOverlapping();

// Témoin relu par « app:preflight --runtime ».
// Monitoring maison (PR 6) : collecte et alertes chaque minute, agrégation horaire et purge.
Schedule::command('usk:metrics-collect')->everyMinute()->withoutOverlapping(5);
Schedule::command('usk:metrics-aggregate')->hourlyAt(5)->withoutOverlapping(30);
// Opérations (PR 7) : sauvegardes et vérifications demandées depuis la console, en arrière-plan.
Schedule::command('usk:backup-requests')->everyMinute()->runInBackground()->withoutOverlapping(240);

Schedule::call(fn () => Cache::put('usk:scheduler-heartbeat', now()->toIso8601String(), 600))->name('usk-scheduler-heartbeat')->everyMinute();

Schedule::command('assessment:publish-scheduled')->everyMinute()->withoutOverlapping(10);

// Doit rester en dernier : suspend les tâches d'un module en maintenance ou désactivé depuis la console plateforme.
ModuleSchedule::guard(app(Illuminate\Console\Scheduling\Schedule::class));

<?php

namespace App\Modules\Platform\Application;

use App\Notifications\AcademicAssessmentNotice;
use App\Notifications\AcademicEnrollmentChanged;
use App\Notifications\AcademicScheduleNotice;
use App\Notifications\AdmissionStatusNotice;
use App\Notifications\EnrollmentDocumentReplacement;
use App\Notifications\EnrollmentDocumentReviewed;
use App\Notifications\FinancialOperationNotice;
use App\Notifications\LearningContentNotice;
use App\Notifications\OfficialDocumentNotice;
use App\Notifications\OfficialResultNotice;
use App\Notifications\ProfessorInvitationNotice;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use App\Notifications\PromotionMessage;
use App\Notifications\StaffActionNotice;
use App\Notifications\StaffInvitation;
use App\Notifications\StudentAdmissionActivated;
use App\Notifications\StudentAppointmentNotice;
use App\Notifications\StudentRequestAnswered;
use App\Notifications\TeacherAnnouncementNotice;

/**
 * Catalogue des modules de l'application, tenu dans le code (arbitrage 8 validé).
 * Leur état (ouvert, maintenance…) vit en base : voir FeatureManager.
 *
 * Chaque route, tâche planifiée, notification et entrée de menu appartient à exactement un module
 * (ModuleCatalogCoverageTest). Les socles ne peuvent jamais être fermés.
 *
 * Chemins : préfixe d'URL sans « / » initial. « =chemin » ne vaut que pour ce chemin exact ;
 * « * » reprend tout ce qui n'est pas sous app/ (site public, API). Le préfixe le plus long l'emporte.
 */
final class ModuleCatalog
{
    private const D = 'app/dashboard/';

    private const A = self::D.'admin/';

    private const S = self::D.'student/';

    private const T = self::D.'teacher/';

    /**
     * @var array<string, array{name: string, description: string, essential: bool, depends: list<string>, paths: list<string>, tasks: list<string>, notifications: list<class-string>}>
     */
    public const MODULES = [
        'identity' => [
            'name' => 'Connexion et comptes',
            'description' => 'Connexion, double authentification, comptes du personnel, profils et espace de chaque utilisateur.',
            'essential' => true, 'depends' => [],
            'paths' => [
                '=app', 'app/login', 'app/logout', 'app/register', 'app/auth', 'app/forgot-password', 'app/reset-password',
                'app/two-factor-challenge', 'app/email', 'app/invitation-enseignant', 'app/demo', '=app/dashboard',
                self::D.'account', self::D.'guide', self::A.'accounts', self::A.'support-access', '='.self::D.'student', self::S.'overview', self::S.'profile', self::S.'welcome',
            ],
            'tasks' => [],
            'notifications' => [StaffInvitation::class, ProfessorInvitationNotice::class, QueuedVerifyEmail::class, QueuedResetPassword::class],
        ],
        'structure' => [
            'name' => 'Structure académique et années',
            'description' => 'Établissement, facultés, départements, programmes, niveaux, années et calendrier académiques.',
            'essential' => true, 'depends' => [],
            'paths' => [self::A.'academic-structure', self::A.'academic-years', self::A.'faculties', self::A.'levels', self::S.'department'],
            'tasks' => [],
            'notifications' => [],
        ],
        'platform' => [
            'name' => 'Console plateforme',
            'description' => 'Console du super administrateur, journal d’audit scellé, sauvegardes et surveillance de sécurité.',
            'essential' => true, 'depends' => [],
            'paths' => [self::D.'platform'],
            'tasks' => ['usk:audit-anchor', 'usk:backup', 'usk:backup-check', 'usk:security-digest', 'usk:security-prune', 'usk:metrics-collect', 'usk:metrics-aggregate', 'usk:backup-requests', 'usk-scheduler-heartbeat'],
            'notifications' => [],
        ],
        'notifications' => [
            'name' => 'Notifications',
            'description' => 'Centre de notifications, notifications push et actions attendues du personnel.',
            'essential' => true, 'depends' => [],
            'paths' => ['app/push', 'app/sw.js', self::D.'notifications', self::A.'notifications', self::S.'notifications'],
            'tasks' => [],
            'notifications' => [StaffActionNotice::class],
        ],
        'site' => [
            'name' => 'Site public, SEO et pages légales',
            'description' => 'Pages publiques, référencement, informations légales et contenu du site vitrine.',
            'essential' => true, 'depends' => [],
            'paths' => ['*', self::A.'seo', self::A.'site'],
            'tasks' => [],
            'notifications' => [],
        ],
        'admissions' => [
            'name' => 'Admissions',
            'description' => 'Candidatures, campagnes, pièces du dossier et examen des demandes d’admission.',
            'essential' => false, 'depends' => [],
            'paths' => [self::D.'enrollments', self::D.'enrollment', self::A.'enrollments'],
            'tasks' => [],
            'notifications' => [
                AdmissionStatusNotice::class, EnrollmentDocumentReplacement::class,
                EnrollmentDocumentReviewed::class, StudentAdmissionActivated::class,
            ],
        ],
        'enrollments' => [
            'name' => 'Inscriptions et parcours',
            'description' => 'Dossier académique des étudiants, réinscriptions, parcours, demandes et rendez-vous.',
            'essential' => false, 'depends' => ['admissions'],
            'paths' => [
                self::A.'student-academic', self::S.'enrollments', self::S.'renewals', self::S.'pathway', self::S.'requests', self::S.'services',
            ],
            'tasks' => ['student:confirm-covered-enrollments'],
            'notifications' => [
                AcademicEnrollmentChanged::class, StudentRequestAnswered::class,
                StudentAppointmentNotice::class,
            ],
        ],
        'finance' => [
            'name' => 'Frais et paiements',
            'description' => 'Barèmes, versements, justificatifs, reçus et confirmations financières.',
            'essential' => false, 'depends' => ['enrollments'],
            'paths' => [
                self::A.'finance', self::A.'student-academic/payments', self::S.'fees', self::S.'annual-fees', self::S.'transactions', self::S.'payments',
            ],
            'tasks' => ['student:apply-effective-tuition-tariffs', 'student:apply-effective-fee-tariffs'],
            'notifications' => [FinancialOperationNotice::class],
        ],
        'teaching' => [
            'name' => 'Cours, horaires et présences',
            'description' => 'Catalogue des cours, enseignants, horaires, séances, présences et absences.',
            'essential' => false, 'depends' => ['enrollments'],
            'paths' => [
                self::A.'course-catalog', self::A.'schedule', self::A.'teaching', self::A.'professors', self::A.'student-academic/offerings',
                self::A.'student-academic/sessions', self::D.'teacher', self::D.'professor-photo', self::S.'courses', self::S.'schedule',
                self::S.'academics', self::S.'program', self::S.'attendance', self::S.'absences', self::S.'colleagues', self::S.'teachers',
            ],
            'tasks' => [],
            'notifications' => [AcademicScheduleNotice::class],
        ],
        'resources' => [
            'name' => 'Ressources et travaux',
            'description' => 'Supports de cours, fichiers partagés, devoirs et remises des étudiants.',
            'essential' => false, 'depends' => ['teaching'],
            'paths' => [
                self::T.'resources', self::T.'files', self::A.'student-academic/resources', self::A.'student-academic/submissions',
                self::S.'resources', self::S.'materials', self::S.'assignments', self::S.'submissions', self::S.'sharing',
            ],
            'tasks' => [],
            'notifications' => [LearningContentNotice::class],
        ],
        'results' => [
            'name' => 'Évaluations et résultats',
            'description' => 'Évaluations, notes, jurys, délibérations, publication des résultats et recours.',
            'essential' => false, 'depends' => ['teaching'],
            'paths' => [
                self::A.'assessments', self::A.'academic-results', self::A.'progression', self::T.'assessments',
                self::S.'results', self::S.'evaluations', self::S.'assessments',
            ],
            'tasks' => ['assessment:publish-scheduled'],
            'notifications' => [AcademicAssessmentNotice::class, OfficialResultNotice::class],
        ],
        'documents' => [
            'name' => 'Documents officiels et cartes',
            'description' => 'Attestations, relevés, demandes et émission des cartes étudiantes.',
            'essential' => false, 'depends' => ['enrollments'],
            'paths' => [
                self::A.'official-documents', self::A.'card-requests', self::A.'card-issuance', self::A.'card-templates',
                self::S.'documents', self::S.'official-documents', self::S.'card',
            ],
            'tasks' => [],
            'notifications' => [OfficialDocumentNotice::class],
        ],
        'communication' => [
            'name' => 'Annonces et actualités',
            'description' => 'Actualités du site, annonces aux étudiants, annonces des enseignants et messages des chefs de promotion.',
            'essential' => false, 'depends' => [],
            'paths' => [self::A.'posts', self::A.'dashboard/blog', self::S.'announcements', self::T.'announcements', self::D.'delegation'],
            'tasks' => [],
            'notifications' => [TeacherAnnouncementNotice::class, PromotionMessage::class],
        ],
    ];

    /** @return array{name: string, description: string, essential: bool, depends: list<string>, paths: list<string>, tasks: list<string>, notifications: list<class-string>}|null */
    public static function get(string $key): ?array
    {
        return self::MODULES[$key] ?? null;
    }

    public static function exists(string $key): bool
    {
        return isset(self::MODULES[$key]);
    }

    public static function isEssential(string $key): bool
    {
        return self::MODULES[$key]['essential'] ?? false;
    }

    /** Module auquel appartient une URL (avec ou sans « / » initial, requête et ancre ignorées) : le chemin déclaré le plus long l'emporte. */
    public static function forPath(string $path): string
    {
        return self::match(trim((string) parse_url($path, PHP_URL_PATH), '/'))[0];
    }

    /**
     * @return array{0: string, 1: string} module et chemin déclaré qui a gagné
     */
    public static function match(string $path): array
    {
        $best = ['site', '*'];
        $length = -1;
        foreach (self::MODULES as $key => $module) {
            foreach ($module['paths'] as $declared) {
                $exact = str_starts_with($declared, '=');
                $prefix = $exact ? substr($declared, 1) : $declared;
                $hit = $declared === '*'
                    ? ! ($path === 'app' || str_starts_with($path, 'app/'))
                    : ($path === $prefix || (! $exact && str_starts_with($path, $prefix.'/')));
                $size = $declared === '*' ? 0 : strlen($prefix);
                if ($hit && $size > $length) {
                    [$best, $length] = [[$key, $declared], $size];
                }
            }
        }

        return $best;
    }

    /** Modules qui dépendent de celui-ci, directement ou non. @return list<string> */
    public static function dependents(string $key): array
    {
        $found = [];
        $queue = [$key];
        while ($queue !== []) {
            $current = array_shift($queue);
            foreach (self::MODULES as $candidate => $module) {
                if (in_array($current, $module['depends'], true) && ! in_array($candidate, $found, true)) {
                    $found[] = $candidate;
                    $queue[] = $candidate;
                }
            }
        }

        return $found;
    }

    public static function forTask(string $task): ?string
    {
        foreach (self::MODULES as $key => $module) {
            if (in_array($task, $module['tasks'], true)) {
                return $key;
            }
        }

        return null;
    }

    public static function forNotification(string $class): ?string
    {
        foreach (self::MODULES as $key => $module) {
            if (in_array($class, $module['notifications'], true)) {
                return $key;
            }
        }

        return null;
    }
}

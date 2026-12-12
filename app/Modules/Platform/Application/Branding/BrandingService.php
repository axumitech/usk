<?php

namespace App\Modules\Platform\Application\Branding;

use App\Models\Platform\InstitutionBranding;
use App\Models\User;
use App\Modules\Seo\Application\SeoRepository;
use App\Modules\Student\Application\Services\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Identité visuelle : six couleurs principales et la devise (arbitrage 7), en brouillon, aperçu, publication et retour
 * arrière. Sans version publiée, ou si la version publiée vaut l'identité par défaut, aucune feuille n'est injectée :
 * le rendu reste exactement celui d'origine.
 */
final class BrandingService
{
    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const ARCHIVED = 'archived';

    public const LOGO = '/assets/usk/logo.png';

    public const DEFAULT_MOTTO = 'Science · Conscience · Vérité';

    /** Couleur => [libellé, usage, valeur par défaut]. */
    public const COLORS = [
        'primary' => ['Couleur principale', 'Boutons, en-têtes, barre du navigateur', '#073e32'],
        'primary_hover' => ['Principale au survol et liens', 'Survol des boutons, liens du tableau de bord', '#155b43'],
        'primary_dark' => ['Principale foncée', 'Pied de page et bandeaux du site public', '#062c25'],
        'accent' => ['Accent', 'Repères et focus du tableau de bord', '#b59444'],
        'highlight' => ['Accent clair', 'Mots mis en valeur sur fond vert (site public)', '#e6c470'],
        'ink' => ['Texte', 'Texte courant du site et du tableau de bord', '#16352c'],
    ];

    /** Contrôles de contraste : [couleur, fond (clé ou hexadécimal), ratio minimal, raison]. */
    public const CONTRAST_RULES = [
        ['primary', '#ffffff', 4.5, 'texte blanc sur les boutons'],
        ['primary_hover', '#ffffff', 4.5, 'liens sur fond blanc'],
        ['primary_dark', '#ffffff', 4.5, 'texte blanc sur le pied de page'],
        ['highlight', 'primary_dark', 4.5, 'accent clair sur fond vert foncé'],
        ['highlight', 'primary', 4.5, 'accent clair sur fond vert'],
        ['ink', '#f7f5ef', 4.5, 'texte courant sur le fond de page'],
        ['accent', 'ink', 3.0, 'repère d’accent à côté du texte'],
    ];

    private const CACHE = 'platform.branding.published';

    public function __construct(private readonly SeoRepository $seo) {}

    /** @return array<string, string> */
    public static function defaults(): array
    {
        return array_map(fn (array $color) => $color[2], self::COLORS);
    }

    /** Version publiée (ou identité par défaut), mise en cache jusqu'à la prochaine publication. @return array{version: ?int, motto: string, colors: array<string, string>} */
    public function published(): array
    {
        try {
            return Cache::rememberForever(self::CACHE, function () {
                $row = Schema::hasTable('institution_brandings')
                    ? DB::table('institution_brandings')->where('status', self::PUBLISHED)->orderByDesc('version')->first()
                    : null;

                return $row
                    ? ['version' => (int) $row->version, 'motto' => (string) $row->motto, 'colors' => $this->normalize((array) json_decode((string) $row->colors, true))]
                    : ['version' => null, 'motto' => self::DEFAULT_MOTTO, 'colors' => self::defaults()];
            });
        } catch (Throwable $exception) {
            report($exception);

            return ['version' => null, 'motto' => self::DEFAULT_MOTTO, 'colors' => self::defaults()];
        }
    }

    /** Identité partagée avec toutes les pages (remplace l'ancienne constante `usk` du front). @return array<string, string> */
    public function identity(): array
    {
        $seo = $this->seo->identity();

        return [
            'name' => (string) $seo['name'], 'motto' => $this->published()['motto'], 'logo' => self::LOGO,
            'phone' => (string) $seo['phone'], 'email' => (string) $seo['email'], 'address' => (string) $seo['address'],
        ];
    }

    /** Couleur principale publiée, pour la barre du navigateur. */
    public function themeColor(): string
    {
        return $this->published()['colors']['primary'];
    }

    /** Feuille injectée dans <head> : null tant que l'identité publiée vaut celle d'origine. */
    public function stylesheet(): ?string
    {
        $colors = $this->published()['colors'];

        return $colors === self::defaults() ? null : self::css($colors);
    }

    /**
     * Variables CSS pour un jeu de couleurs. La spécificité dépasse celle des feuilles de base (le thème sombre du
     * tableau de bord, plus spécifique encore, garde sa palette de nuit).
     *
     * @param  array<string, string>  $colors
     */
    public static function css(array $colors): string
    {
        $c = $colors;
        $site = "--green:{$c['primary']};--deep:{$c['primary_dark']};--gold:{$c['highlight']};--ink:{$c['ink']};";
        $dashboard = "--ds-brand:{$c['primary']};--ds-brand-hover:{$c['primary_hover']};--ds-link:{$c['primary_hover']};--ds-accent:{$c['accent']};--ds-text:{$c['ink']};"
            // Palette Tailwind remappée par usk-theme.css (barre latérale, boutons et bandeaux des écrans d'origine).
            ."--color-emerald-600:{$c['primary']};--color-slate-800:{$c['primary']};--color-emerald-700:{$c['primary_dark']};--color-slate-900:{$c['primary_dark']};"
            ."--color-teal-500:{$c['accent']};--color-teal-400:{$c['highlight']};";

        return "html .usk-site{{$site}}html .usk-dashboard,html body:has(#app .usk-dashboard){{$dashboard}}";
    }

    /** Variables à poser en ligne sur le bloc d'aperçu. @param array<string, string> $colors @return array<string, string> */
    public static function previewVariables(array $colors): array
    {
        return [
            '--green' => $colors['primary'], '--deep' => $colors['primary_dark'], '--gold' => $colors['highlight'], '--ink' => $colors['ink'],
            '--ds-brand' => $colors['primary'], '--ds-brand-hover' => $colors['primary_hover'], '--ds-link' => $colors['primary_hover'],
            '--ds-accent' => $colors['accent'], '--ds-text' => $colors['ink'],
        ];
    }

    /** Écarts de contraste d'un jeu de couleurs ; vide si tout passe. @param array<string, string> $colors @return list<array{color: string, against: string, ratio: float, minimum: float, reason: string}> */
    public static function contrast(array $colors): array
    {
        $issues = [];
        foreach (self::CONTRAST_RULES as [$key, $against, $minimum, $reason]) {
            $background = str_starts_with($against, '#') ? $against : $colors[$against];
            $ratio = Contrast::ratio($colors[$key], $background);
            if ($ratio < $minimum) {
                $issues[] = ['color' => $key, 'against' => $against, 'ratio' => round($ratio, 2), 'minimum' => $minimum, 'reason' => $reason];
            }
        }

        return $issues;
    }

    /** @return array<string, mixed>|null */
    public function draft(): ?array
    {
        $row = DB::table('institution_brandings')->where('status', self::DRAFT)->first();

        return $row ? $this->present($row) : null;
    }

    /** @return list<array<string, mixed>> */
    public function history(int $limit = 10): array
    {
        $rows = DB::table('institution_brandings')->whereIn('status', [self::PUBLISHED, self::ARCHIVED])->orderByDesc('version')->limit($limit)->get();
        $names = User::whereIn('id', $rows->pluck('published_by')->filter())->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return $rows->map(fn ($row) => $this->present($row) + ['by' => $row->published_by ? ($names->get($row->published_by)?->full_name) : null])->values()->all();
    }

    /**
     * Enregistre le brouillon (un seul à la fois). `$revision` : version du brouillon lu, ou null s'il n'y en avait pas.
     *
     * @param  array<string, string>  $colors
     */
    public function saveDraft(array $colors, string $motto, string $reason, User $actor, ?int $revision): int
    {
        $colors = $this->normalize($colors, strict: true);
        if ($issues = self::contrast($colors)) {
            throw ValidationException::withMessages(['colors' => $this->describe($issues)]);
        }

        return DB::transaction(function () use ($colors, $motto, $reason, $actor, $revision) {
            $draft = DB::table('institution_brandings')->where('status', self::DRAFT)->lockForUpdate()->first();
            if (($draft ? (int) $draft->version : null) !== $revision) {
                throw ValidationException::withMessages(['revision' => 'Le brouillon a été modifié entre-temps. Rechargez la page avant de recommencer.']);
            }
            $values = ['motto' => $motto, 'colors' => json_encode($colors), 'reason' => $reason, 'created_by' => $actor->id, 'updated_at' => now()];
            if ($draft) {
                DB::table('institution_brandings')->where('id', $draft->id)->update($values);
                $id = $draft->id;
                $version = (int) $draft->version;
            } else {
                $version = $this->nextVersion();
                $id = DB::table('institution_brandings')->insertGetId($values + ['version' => $version, 'status' => self::DRAFT, 'created_at' => now()]);
            }
            Audit::record($actor->id, 'platform_branding_draft_saved', $this->model($id), $reason, ['version' => $version, 'colors' => $colors, 'motto' => $motto]);

            return $version;
        });
    }

    /** Publie le brouillon lu (`$version`) ; la version publiée jusque-là est archivée. */
    public function publish(int $version, string $reason, User $actor): void
    {
        DB::transaction(function () use ($version, $reason, $actor) {
            $draft = DB::table('institution_brandings')->where('status', self::DRAFT)->lockForUpdate()->first();
            if (! $draft || (int) $draft->version !== $version) {
                throw ValidationException::withMessages(['revision' => 'Ce brouillon n’est plus celui à publier. Rechargez la page avant de recommencer.']);
            }
            $colors = $this->normalize((array) json_decode((string) $draft->colors, true), strict: true);
            if ($issues = self::contrast($colors)) {
                throw ValidationException::withMessages(['colors' => $this->describe($issues)]);
            }
            $previous = $this->archiveCurrent();
            DB::table('institution_brandings')->where('id', $draft->id)->update(['status' => self::PUBLISHED, 'published_by' => $actor->id, 'published_at' => now(), 'updated_at' => now()]);
            Audit::record($actor->id, 'platform_branding_published', $this->model($draft->id), $reason, ['version' => $version, 'previous' => $previous, 'colors' => $colors]);
        });
        Cache::forget(self::CACHE);
    }

    /**
     * Republie la version précédente (ou l'identité par défaut s'il n'y en a pas) sous un nouveau numéro, sans toucher
     * au brouillon en cours. `$current` : version publiée lue à l'écran (null = identité par défaut).
     */
    public function rollback(?int $current, string $reason, User $actor): int
    {
        $version = DB::transaction(function () use ($current, $reason, $actor) {
            $live = DB::table('institution_brandings')->where('status', self::PUBLISHED)->lockForUpdate()->first();
            if (($live ? (int) $live->version : null) !== $current) {
                throw ValidationException::withMessages(['revision' => 'L’identité publiée a changé entre-temps. Rechargez la page avant de recommencer.']);
            }
            if (! $live) {
                throw ValidationException::withMessages(['revision' => 'L’identité par défaut est déjà en place : il n’y a rien à annuler.']);
            }
            $target = DB::table('institution_brandings')->where('status', self::ARCHIVED)->where('version', '<', $live->version)->orderByDesc('version')->first();
            $this->archiveCurrent();
            $version = $this->nextVersion();
            $id = DB::table('institution_brandings')->insertGetId([
                'version' => $version, 'status' => self::PUBLISHED,
                'motto' => $target ? $target->motto : self::DEFAULT_MOTTO, 'colors' => $target ? $target->colors : json_encode(self::defaults()),
                'reason' => $reason, 'created_by' => $actor->id, 'published_by' => $actor->id, 'published_at' => now(),
                'restored_from' => $target?->version, 'created_at' => now(), 'updated_at' => now(),
            ]);
            Audit::record($actor->id, 'platform_branding_rolled_back', $this->model($id), $reason, ['version' => $version, 'undone' => (int) $live->version, 'restored' => $target?->version]);

            return $version;
        });
        Cache::forget(self::CACHE);

        return $version;
    }

    private function archiveCurrent(): ?int
    {
        $live = DB::table('institution_brandings')->where('status', self::PUBLISHED)->lockForUpdate()->first();
        if ($live) {
            DB::table('institution_brandings')->where('id', $live->id)->update(['status' => self::ARCHIVED, 'updated_at' => now()]);
        }

        return $live ? (int) $live->version : null;
    }

    private function nextVersion(): int
    {
        return (int) DB::table('institution_brandings')->max('version') + 1;
    }

    /**
     * Couleurs connues seulement, en hexadécimal minuscule ; `strict` refuse une couleur absente ou invalide,
     * sinon la valeur par défaut la remplace (lecture d'une ligne ancienne).
     *
     * @param  array<mixed>  $colors
     * @return array<string, string>
     */
    private function normalize(array $colors, bool $strict = false): array
    {
        $result = [];
        foreach (self::defaults() as $key => $default) {
            $value = is_string($colors[$key] ?? null) ? strtolower(trim($colors[$key])) : null;
            if ($value === null || ! preg_match('/^#[0-9a-f]{6}$/', $value)) {
                if ($strict) {
                    throw ValidationException::withMessages(["colors.{$key}" => 'Couleur invalide : utilisez le format #rrggbb.']);
                }
                $value = $default;
            }
            $result[$key] = $value;
        }

        return $result;
    }

    /** @param list<array{color: string, against: string, ratio: float, minimum: float, reason: string}> $issues */
    private function describe(array $issues): string
    {
        return 'Contraste insuffisant : '.collect($issues)->map(fn ($issue) => self::COLORS[$issue['color']][0].' ('.$issue['reason'].') : '
            .number_format($issue['ratio'], 2, ',', '').' pour '.number_format($issue['minimum'], 1, ',', '').' minimum')->implode(' ; ').'.';
    }

    /** @return array<string, mixed> */
    private function present(object $row): array
    {
        return [
            'version' => (int) $row->version, 'status' => $row->status, 'motto' => $row->motto, 'reason' => $row->reason,
            'colors' => $this->normalize((array) json_decode((string) $row->colors, true)), 'restored_from' => $row->restored_from !== null ? (int) $row->restored_from : null,
            'published_at' => $row->published_at ? Carbon::parse($row->published_at)->toIso8601String() : null,
            'updated_at' => $row->updated_at ? Carbon::parse($row->updated_at)->toIso8601String() : null,
        ];
    }

    /** Entité pour le journal d'audit (table et identifiant). */
    private function model(int $id): InstitutionBranding
    {
        return (new InstitutionBranding)->forceFill(['id' => $id]);
    }
}

<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\Faculty;
use App\Models\Level;
use App\Models\Student\FinanceTariff;
use App\Modules\Student\Application\Services\Money;
use Illuminate\Support\Collection;

/** Amounts shown on the public pages: the active tariffs, otherwise the amounts of the level file. Nothing is hard-coded. */
final class PublicTariffs
{
    private const CATEGORIES = ['national', 'foreign'];

    /** @return array{year: ?string, verified_on: string, faculties: array} */
    public function admission(): array
    {
        $year = AcademicYear::where('status', 'open')->orderByDesc('start_date')->first();
        $tariffs = $year ? $this->tariffs($year) : collect();
        $faculties = Faculty::where('is_active', true)->orderBy('name')->get(['id', 'name', 'description']);
        $levels = Level::where('is_active', true)->whereIn('faculty_id', $faculties->modelKeys())
            ->with(['detail', 'programs' => fn ($programs) => $programs->where('is_active', true)])->orderBy('code')->orderBy('title')->get();

        return [
            'year' => $year?->title,
            'faculties' => $faculties->map(fn (Faculty $faculty) => $faculty->only(['id', 'name', 'description']) + [
                'levels' => $levels->where('faculty_id', $faculty->id)->map(fn (Level $level) => [
                    'id' => $level->id, 'title' => $level->title,
                    'tuition' => collect(self::CATEGORIES)->mapWithKeys(fn ($category) => [$category => $this->tuition($level, $category, $tariffs)])->all(),
                    'extras' => $this->extras($level, $tariffs),
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /** @return Collection<int, FinanceTariff> */
    private function tariffs(AcademicYear $year): Collection
    {
        $today = today()->toDateString();

        return FinanceTariff::where('academic_year_id', $year->id)->where('status', 'active')
            ->whereDate('valid_from', '<=', $today)
            ->where(fn ($query) => $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today))
            ->orderByDesc('version')->orderByDesc('id')->get();
    }

    private function tuition(Level $level, string $category, Collection $tariffs): ?array
    {
        $programs = $level->programs->modelKeys();
        $cycles = $level->programs->pluck('academic_cycle_id')->all();
        $tariff = $tariffs->where('kind', 'tuition')->whereIn('category', [$category, 'all'])
            ->filter(fn ($row) => ($row->level_id === null || (int) $row->level_id === $level->id)
                && ($row->academic_program_id === null || in_array((int) $row->academic_program_id, $programs, true))
                && ($row->academic_cycle_id === null || in_array((int) $row->academic_cycle_id, $cycles))
                && ($row->faculty_id === null || (int) $row->faculty_id === (int) $level->faculty_id))
            ->sortByDesc(fn ($row) => [$row->category === $category, $row->level_id !== null, $row->academic_program_id !== null, $row->academic_cycle_id !== null, $row->id])
            ->first();
        if ($tariff) {
            return $this->plan(collect($tariff->schedule)->pluck('amount_cents')->map(fn ($cents) => (int) $cents)->all(), $tariff->currency);
        }
        $detail = $level->detail;
        $amounts = $detail ? array_filter([$detail->{"price_{$category}_first"}, $detail->{"price_{$category}_second"}], fn ($value) => $value !== null) : [];

        return $amounts === [] ? null : $this->plan(array_map(fn ($value) => Money::cents($value), array_values($amounts)), config('student.currency'));
    }

    private function plan(array $cents, string $currency): ?array
    {
        return array_sum($cents) > 0 ? ['tranches_cents' => array_values($cents), 'total_cents' => array_sum($cents), 'currency' => $currency] : null;
    }

    private function extras(Level $level, Collection $tariffs): array
    {
        return $tariffs->where('automatic', true)->where('kind', '!=', 'tuition')
            ->filter(fn ($row) => ($row->level_id === null || (int) $row->level_id === $level->id)
                && ($row->faculty_id === null || (int) $row->faculty_id === (int) $level->faculty_id))
            ->unique('kind')->map(fn ($row) => [
                'label' => $row->title, 'amount_cents' => (int) collect($row->schedule)->sum('amount_cents'), 'currency' => $row->currency,
            ])->values()->all();
    }
}

<?php

namespace Tests\Feature\Platform;

use App\Models\AcademicStructure\University;
use App\Models\AcademicYear;
use App\Models\Faculty;
use App\Models\User;
use App\Modules\Platform\Application\FeatureManager;
use App\Modules\Platform\Application\InstitutionStatistics;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** PR 3 : chiffres agrégés égaux aux comptages directs, sans donnée nominative. */
final class InstitutionStatisticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_figures_match_direct_counts_and_carry_no_personal_data(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $platform = User::factory()->create()->assignRole('super-admin');
        User::factory()->count(3)->create()->each->assignRole('student');
        User::factory()->count(2)->create()->each->assignRole('professor');
        User::factory()->create(['first_name' => 'Agent', 'last_name' => 'Confidentiel'])->assignRole('finance-officer');
        User::factory()->create()->assignRole('admin', 'dean');
        User::factory()->create()->assignRole('candidate', 'user');
        $university = University::create(['context_key' => 'current', 'code' => 'USK', 'name' => 'USK']);
        Faculty::create(['name' => 'Droit', 'code' => 'DR'])->forceFill(['university_id' => $university->id])->save();
        Faculty::create(['name' => 'Théologie', 'code' => 'TH']);
        AcademicYear::create(['title' => '2026-2027', 'start_date' => '2026-10-01', 'end_date' => '2027-07-31', 'status' => 'open']);
        app(FeatureManager::class)->change('communication', FeatureManager::DISABLED, 'Recette des chiffres', $platform, 0);

        $summary = app(InstitutionStatistics::class)->summary();
        $figures = collect([...$summary['structure'], ...$summary['people']])->pluck('value', 'label');

        $this->assertSame(2, $figures['Facultés']);
        $this->assertSame(1, $figures['Années académiques']);
        $this->assertSame(User::count(), $figures['Comptes']);
        $this->assertSame([3, 2, 2, 1], [$figures['Étudiants'], $figures['Enseignants'], $figures['Personnel administratif'], $figures['Candidats']]);
        $this->assertSame('2026-2027', $summary['year']);
        $this->assertSame(['open' => 7, 'maintenance' => 0, 'disabled' => 1], $summary['modules']);
        $this->assertStringNotContainsString('Confidentiel', json_encode($summary));
        $this->assertStringNotContainsString('@', json_encode($summary));
    }
}

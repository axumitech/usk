<?php

namespace Tests\Feature\Platform;

use App\Models\AcademicStructure\University;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** PR 3 : fiche complète de l'établissement, avec révision, motif et audit. */
final class InstitutionProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $platform;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->platform = User::factory()->create()->assignRole('super-admin');
        $this->actingAs($this->platform);
    }

    /** @return array<string, mixed> */
    private function profile(array $overrides = []): array
    {
        return [
            'name' => 'Université Simon Kimbangu', 'code' => 'usk', 'acronym' => 'USK', 'revision' => 0, 'reason' => 'Fiche officielle complète',
            'description' => 'Université privée', 'country' => 'République démocratique du Congo', 'city' => 'Kinshasa',
            'address' => '1, avenue de l’Université', 'contact_email' => 'contact@usk.test', 'contact_phone' => '+243 000 000',
            'website' => 'https://usk.test', 'timezone' => 'Africa/Kinshasa', 'locale' => 'fr', 'currency' => 'CDF',
            'date_format' => 'd/m/Y', 'academic_system' => 'LMD', ...$overrides,
        ];
    }

    public function test_the_full_profile_is_saved_with_its_contacts_and_audited(): void
    {
        $this->put(route('dashboard.platform.institution'), $this->profile())->assertSessionHasNoErrors();

        $university = University::where('context_key', 'current')->sole();
        $this->assertSame(['USK', 'Kinshasa', 'CDF', 'LMD', 1, 'active'], [$university->code, $university->city, $university->currency, $university->academic_system, $university->revision, $university->status]);
        $this->assertDatabaseHas('sites', ['id' => $university->site_id, 'contact_email' => 'contact@usk.test', 'address' => '1, avenue de l’Université']);
        $this->assertDatabaseHas('academic_audits', ['actor_id' => $this->platform->id, 'reason' => 'Fiche officielle complète']);

        $this->get(route('dashboard.platform.institution.edit'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('dashboard/platform/Institution')
            ->where('institution.city', 'Kinshasa')->where('institution.contact_email', 'contact@usk.test')
            ->where('institution.status', 'active')->where('statuses.suspended', 'Suspendu'));
    }

    public function test_a_stale_revision_is_refused(): void
    {
        $this->put(route('dashboard.platform.institution'), $this->profile())->assertSessionHasNoErrors();
        $this->put(route('dashboard.platform.institution'), $this->profile(['city' => 'Matadi']))->assertSessionHasErrors('revision');
        $this->assertSame('Kinshasa', University::sole()->city);
    }

    public function test_invalid_settings_are_refused(): void
    {
        $this->put(route('dashboard.platform.institution'), $this->profile(['timezone' => 'Mars/Olympus', 'currency' => 'XXX', 'website' => 'javascript:alert(1)', 'reason' => 'court']))
            ->assertSessionHasErrors(['timezone', 'currency', 'website', 'reason']);
        $this->assertDatabaseCount('universities', 0);
    }

    public function test_the_admin_form_keeps_working_without_the_new_fields(): void
    {
        $site = Site::create(['site_name' => 'USK', 'contact_email' => 'old@usk.test']);
        University::create(['context_key' => 'current', 'code' => 'USK', 'name' => 'USK', 'site_id' => $site->id, 'city' => 'Kinshasa', 'revision' => 1]);
        $this->put(route('dashboard.platform.institution'), ['name' => 'USK', 'code' => 'USK', 'revision' => 1, 'reason' => 'Correction du nom seul'])->assertSessionHasNoErrors();

        $this->assertSame('Kinshasa', University::sole()->city);
        $this->assertSame('old@usk.test', DB::table('sites')->value('contact_email'));
    }

    public function test_only_the_super_admin_edits_the_profile(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        $this->get(route('dashboard.platform.institution.edit'))->assertForbidden();
        $this->put(route('dashboard.platform.institution'), $this->profile())->assertForbidden();
    }
}

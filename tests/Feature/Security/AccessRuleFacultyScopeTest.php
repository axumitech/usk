<?php

namespace Tests\Feature\Security;

use App\Models\Faculty;
use App\Models\Level;
use App\Models\Student\AccessRule;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * SEC-V01 : un agent rattaché à une faculté ne peut ni créer, ni désactiver, ni consulter
 * les règles d'accès d'une autre faculté, ni les règles valables pour toute l'université.
 */
final class AccessRuleFacultyScopeTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/app/dashboard/admin/student-academic/rules';

    private const REASON = 'Contrôle d’accès de sécurité';

    private Level $own;

    private Level $other;

    private User $registrar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $law = Faculty::create(['name' => 'Droit', 'code' => 'DR']);
        $health = Faculty::create(['name' => 'Santé publique', 'code' => 'SP']);
        $this->own = Level::create(['faculty_id' => $law->id, 'title' => 'L1 Droit', 'code' => 'DR-L1']);
        $this->other = Level::create(['faculty_id' => $health->id, 'title' => 'L1 Santé', 'code' => 'SP-L1']);
        $this->registrar = User::factory()->create()->assignRole('registrar');
        $this->registrar->academicFaculties()->attach($law);
    }

    private function form(?int $level): array
    {
        return ['fee_kind' => 'tuition', 'feature' => 'results_view', 'level_id' => $level, 'mode' => 'open', 'reason' => self::REASON];
    }

    public function test_faculty_officer_cannot_create_a_rule_for_another_faculty_or_the_whole_university(): void
    {
        $this->actingAs($this->registrar)->post(self::URL, $this->form($this->other->id))->assertForbidden();
        $this->post(self::URL, $this->form(null))->assertForbidden();
        $this->assertSame(0, AccessRule::count());

        $this->post(self::URL, $this->form($this->own->id))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, AccessRule::where('level_id', $this->own->id)->count());
    }

    public function test_faculty_officer_cannot_deactivate_a_rule_outside_its_faculty(): void
    {
        $foreign = AccessRule::create(['feature' => 'results_view', 'level_id' => $this->other->id, 'mode' => 'open', 'is_active' => true]);
        $global = AccessRule::create(['feature' => 'materials_download', 'level_id' => null, 'mode' => 'open', 'is_active' => true]);
        $mine = AccessRule::create(['feature' => 'results_view', 'level_id' => $this->own->id, 'mode' => 'open', 'is_active' => true]);

        $this->actingAs($this->registrar);
        $this->post(self::URL.'/'.$foreign->id.'/deactivate', ['reason' => self::REASON])->assertForbidden();
        $this->post(self::URL.'/'.$global->id.'/deactivate', ['reason' => self::REASON])->assertForbidden();
        $this->assertTrue($foreign->fresh()->is_active);
        $this->assertTrue($global->fresh()->is_active);

        $this->post(self::URL.'/'.$mine->id.'/deactivate', ['reason' => self::REASON])->assertRedirect();
        $this->assertFalse($mine->fresh()->is_active);
    }

    public function test_faculty_officer_only_lists_its_rules_and_university_wide_ones(): void
    {
        $foreign = AccessRule::create(['feature' => 'results_view', 'level_id' => $this->other->id, 'mode' => 'open', 'is_active' => true]);
        $global = AccessRule::create(['feature' => 'materials_download', 'level_id' => null, 'mode' => 'open', 'is_active' => true]);
        $mine = AccessRule::create(['feature' => 'results_view', 'level_id' => $this->own->id, 'mode' => 'open', 'is_active' => true]);

        $this->actingAs($this->registrar)->get('/app/dashboard/admin/student-academic?tab=rules')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('rules', fn ($rules) => collect($rules)->pluck('id')->sort()->values()->all() === collect([$global->id, $mine->id])->sort()->values()->all()));
        $this->assertNotNull($foreign->id);
    }

    public function test_institution_wide_administrator_keeps_university_wide_rules(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin)->post(self::URL, $this->form(null))->assertRedirect()->assertSessionHasNoErrors();
        $this->post(self::URL, $this->form($this->other->id))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, AccessRule::count());
    }
}

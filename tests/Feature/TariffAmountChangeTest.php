<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\Student\AcademicEnrollment;
use App\Models\Student\FinanceTariff;
use App\Models\Student\StudentObligation;
use App\Models\User;
use App\Modules\Student\Application\Services\FeeTariffService;
use App\Modules\Student\Application\Services\StudentAdmissionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesStudentContext;
use Tests\TestCase;

final class TariffAmountChangeTest extends TestCase
{
    use CreatesStudentContext, RefreshDatabase;

    public function test_changing_the_amount_takes_effect_at_once_and_only_reprices_students_who_paid_nothing(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-16 10:00', 'Africa/Kinshasa'));
        $student = $this->studentContext();
        $student->update(['nationality_code' => 'CD']);
        $unpaid = $student->studentProfile->enrollments()->sole();
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $service = app(FeeTariffService::class);
        $tariff = $service->create($admin, [
            'academic_year_id' => $unpaid->academic_year_id, 'level_id' => $unpaid->level_id,
            'category' => 'national', 'kind' => 'tuition', 'title' => 'Frais académiques',
            'currency' => 'USD', 'valid_from' => '2026-10-01', 'valid_until' => '2027-09-30',
            'reason' => 'Barème approuvé pour cette année.', 'schedule' => [['amount' => '100.00', 'due_at' => '2026-12-01']],
        ]);
        $service->activate($tariff, $admin, 'Activation du barème académique.');
        $paid = app(StudentAdmissionService::class)->activate($this->application($unpaid), null, notify: false);
        $paid->payments()->create([
            'uuid' => (string) Str::uuid(), 'kind' => 'tuition', 'amount_cents' => 4000, 'currency' => 'USD',
            'status' => 'confirmed', 'method' => 'cash', 'reference' => 'REC-0001', 'recorded_by' => $admin->id,
        ]);
        $this->assertSame([10000], $unpaid->obligations()->pluck('amount_cents')->all());

        $this->actingAs($admin)->post(route('dashboard.admin.finance.tariffs.amount', $tariff), [
            'amount_0' => '200', 'reason' => 'Décision du conseil d’administration du 10 novembre.',
            'revision' => $service->revision($tariff->fresh(), $tariff->version),
        ])->assertRedirect()->assertSessionHas('success', fn ($message) => str_contains($message, 'Étudiants recalculés (rien payé) : 1')
            && str_contains($message, 'gardent leur montant (paiement ou aide déjà enregistré) : 1'));

        $current = FinanceTariff::where('scope_key', $tariff->scope_key)->where('status', 'active')->sole();
        $this->assertSame(2, $current->version);
        $this->assertSame('archived', $tariff->fresh()->status);
        $this->assertSame([20000], $unpaid->obligations()->pluck('amount_cents')->all());
        $this->assertSame([$current->id], $unpaid->obligations()->pluck('finance_tariff_id')->all());
        $this->assertSame([10000], $paid->obligations()->pluck('amount_cents')->all());
        $this->assertDatabaseHas('academic_audits', ['action' => 'finance_tariff_repriced', 'entity_id' => $unpaid->id]);

        // Outside a tariff change, an issued line still cannot be edited.
        $this->expectException(ValidationException::class);
        StudentObligation::where('academic_enrollment_id', $unpaid->id)->first()->update(['amount_cents' => 1]);
    }

    private function application(AcademicEnrollment $entry): Enrollment
    {
        return Enrollment::create([
            'student_id' => User::factory()->create(['nationality_code' => 'CD'])->id, 'level_id' => $entry->level_id,
            'academic_year_id' => $entry->academic_year_id, 'status' => 'validated', 'meta' => ['required_documents' => []],
        ]);
    }
}

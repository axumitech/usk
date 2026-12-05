<?php

namespace App\Models\Student;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class StudentObligation extends Model
{
    protected $table = 'student_obligations';

    protected $fillable = ['academic_enrollment_id', 'kind', 'title', 'installment', 'amount_cents', 'due_at', 'currency', 'finance_tariff_id', 'source_snapshot'];

    protected $casts = ['due_at' => 'date', 'source_snapshot' => 'array'];

    /** Set only while a tariff change reprices lines that nothing has been paid on. */
    private static bool $repricing = false;

    protected static function booted(): void
    {
        static::updating(function (self $obligation) {
            $allowed = ['amount_cents', 'finance_tariff_id', 'source_snapshot', 'updated_at'];
            if (! self::$repricing || array_diff(array_keys($obligation->getDirty()), $allowed)) {
                throw ValidationException::withMessages(['obligation' => 'Les obligations émises sont immuables ; utilisez une décision d’ajustement ou un échéancier.']);
            }
        });
        static::deleting(fn () => throw ValidationException::withMessages(['obligation' => 'Les obligations historiques sont conservées.']));
    }

    /**
     * The one exception to immutability: when the amount of a fee changes, a line that has
     * received no payment, no allocation and no aid follows the new amount. The caller audits it.
     */
    public static function reprice(self $obligation, FinanceTariff $tariff, int $amountCents): void
    {
        if (PaymentAllocation::where('student_obligation_id', $obligation->id)->exists()) {
            throw ValidationException::withMessages(['obligation' => 'Une échéance qui a reçu un paiement garde son montant.']);
        }
        self::$repricing = true;
        try {
            $obligation->update([
                'amount_cents' => $amountCents, 'finance_tariff_id' => $tariff->id,
                'source_snapshot' => $tariff->only(['id', 'version', 'title', 'category', 'currency', 'schedule']),
            ]);
        } finally {
            self::$repricing = false;
        }
    }

    public function enrollment()
    {
        return $this->belongsTo(AcademicEnrollment::class, 'academic_enrollment_id');
    }
}

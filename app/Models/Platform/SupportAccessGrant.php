<?php

namespace App\Models\Platform;

use App\Models\AcademicStructure\University;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Accès d'assistance d'un super administrateur à l'espace d'administration d'un établissement.
 *
 * @property int $id
 * @property int $university_id
 * @property int $user_id
 * @property string $scope
 * @property string $reason
 * @property int $duration_minutes
 * @property int|null $approved_by
 * @property Carbon|null $approved_at
 * @property Carbon|null $starts_at
 * @property Carbon|null $expires_at
 * @property int|null $refused_by
 * @property Carbon|null $refused_at
 * @property int|null $revoked_by
 * @property Carbon|null $revoked_at
 * @property string|null $decision_reason
 * @property Carbon|null $created_at
 */
class SupportAccessGrant extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer', 'approved_at' => 'datetime', 'starts_at' => 'datetime', 'expires_at' => 'datetime',
            'refused_at' => 'datetime', 'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<University, $this> */
    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class);
    }
}

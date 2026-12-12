<?php

namespace App\Models\Platform;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Incident de sécurité ouvert à partir d'une alerte (voir PlatformIncidents). */
class PlatformIncident extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'occurrences' => 'integer', 'opened_at' => 'datetime', 'last_seen_at' => 'datetime',
        'acknowledged_at' => 'datetime', 'resolved_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}

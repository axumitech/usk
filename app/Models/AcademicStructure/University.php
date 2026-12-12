<?php

namespace App\Models\AcademicStructure;

use App\Models\Faculty;
use App\Models\Site;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class University extends Model
{
    protected $fillable = ['context_key', 'code', 'name', 'acronym', 'site_id', 'department_choice_year', 'enrollment_activation_percentage', 'is_active', 'revision',
        'status', 'description', 'country', 'city', 'website', 'timezone', 'locale', 'currency', 'date_format', 'academic_system', 'suspended_at', 'suspension_reason'];

    protected $casts = ['is_active' => 'boolean', 'revision' => 'integer', 'department_choice_year' => 'integer', 'enrollment_activation_percentage' => 'integer', 'suspended_at' => 'datetime'];

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function faculties()
    {
        return $this->hasMany(Faculty::class);
    }
}

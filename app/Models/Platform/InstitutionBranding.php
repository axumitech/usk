<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Model;

/** Version de l'identité visuelle (voir BrandingService) : brouillon, publiée ou archivée. */
class InstitutionBranding extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['version' => 'integer', 'colors' => 'array', 'published_at' => 'datetime', 'restored_from' => 'integer'];
}

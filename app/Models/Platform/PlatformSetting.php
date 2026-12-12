<?php

namespace App\Models\Platform;

use Illuminate\Database\Eloquent\Model;

/** Valeur d'un paramètre global qui diffère de config/* (jamais un secret). */
class PlatformSetting extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}

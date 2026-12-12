<?php

/**
 * Author: Alvin Tey
 * Module: Facility Management
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name'])]
class FacilityCategory extends Model
{
    use HasFactory;

    public function facilities(): HasMany
    {
        return $this->hasMany(Facility::class, 'facility_category_id');
    }
}

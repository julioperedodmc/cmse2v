<?php

namespace App\Models;

use App\Services\VehicleBrandNormalizer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehicleBrand extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => VehicleBrandNormalizer::clearCache());
        static::deleted(fn () => VehicleBrandNormalizer::clearCache());
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(VehicleBrandAlias::class);
    }
}


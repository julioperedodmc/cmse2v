<?php

namespace App\Models;

use App\Services\VehicleBrandNormalizer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleBrandAlias extends Model
{
    use HasFactory;

    protected $fillable = [
        'vehicle_brand_id',
        'alias',
        'normalized_alias',
    ];

    protected static function booted(): void
    {
        static::saving(function (VehicleBrandAlias $alias): void {
            $alias->alias = trim((string) $alias->alias);
            $alias->normalized_alias = VehicleBrandNormalizer::canonicalKey($alias->alias);
        });

        static::saved(fn () => VehicleBrandNormalizer::clearCache());
        static::deleted(fn () => VehicleBrandNormalizer::clearCache());
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(VehicleBrand::class, 'vehicle_brand_id');
    }
}


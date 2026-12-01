<?php

namespace Database\Seeders;

use App\Models\VehicleBrand;
use App\Models\VehicleBrandAlias;
use App\Services\VehicleBrandNormalizer;
use Illuminate\Database\Seeder;

class VehicleBrandDictionarySeeder extends Seeder
{
    public function run(): void
    {
        foreach (VehicleBrandNormalizer::defaultDictionary() as $canonical => $aliases) {
            $brand = VehicleBrand::firstOrCreate(
                ['name' => $canonical],
                ['is_active' => true]
            );

            foreach ($aliases as $alias) {
                $normalized = VehicleBrandNormalizer::canonicalKey($alias);
                if ($normalized === '') {
                    continue;
                }

                VehicleBrandAlias::updateOrCreate(
                    ['normalized_alias' => $normalized],
                    [
                        'vehicle_brand_id' => $brand->id,
                        'alias' => trim($alias),
                    ]
                );
            }
        }

        VehicleBrandNormalizer::clearCache();
    }
}


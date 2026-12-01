<?php

namespace App\Services;

use App\Models\VehicleBrand;
use App\Models\VehicleBrandAlias;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class VehicleBrandNormalizer
{
    private const CACHE_KEY = 'vehicle_brand_dictionary_map_v1';

    /**
     * Normalize a raw brand string into a canonical key for dictionary lookup.
     */
    public static function canonicalKey(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $ascii = Str::ascii(trim($value));
        $lower = mb_strtolower($ascii, 'UTF-8');
        // Replace non-alphanumeric separators with a single space
        $cleaned = preg_replace('/[^a-z0-9]+/u', ' ', $lower) ?? '';

        return trim(preg_replace('/\s+/', ' ', $cleaned) ?? '');
    }

    /**
     * Normalize a raw brand name into its canonical brand name.
     */
    public static function normalize(?string $rawBrand): string
    {
        $key = self::canonicalKey($rawBrand);
        if ($key === '') {
            return 'Desconocida';
        }

        $dictionary = self::getDictionary();

        if (isset($dictionary['aliases'][$key])) {
            return $dictionary['aliases'][$key];
        }

        if (isset($dictionary['brands'][$key])) {
            return $dictionary['brands'][$key];
        }

        // Heuristic fallbacks for unmapped noise / prefixes
        if (preg_match('/^[0-9]+$/', $key) || preg_match('/^[0-9]{3,4}\s+[a-z]{3}$/', $key)) {
            return 'Desconocida';
        }

        $prefixMap = [
            'byd ' => 'BYD',
            'volkswagen ' => 'Volkswagen',
            'vw ' => 'Volkswagen',
            'changan ' => 'Changan',
            'deepal ' => 'Deepal',
            'gac ' => 'GAC',
            'aion ' => 'Aion',
            'dongfeng ' => 'Dongfeng',
            'mercedes' => 'Mercedes-Benz',
            'ford ' => 'Ford',
            'mini ' => 'Mini',
            'omoda ' => 'Omoda',
            'honda ' => 'Honda',
            'gwm ' => 'GWM',
            'icar ' => 'iCar',
            'geely ' => 'Geely',
            'chery ' => 'Chery',
            'kaiyi ' => 'Kaiyi',
            'riddara ' => 'Riddara',
            'jetour ' => 'Jetour',
            'hyptec ' => 'Hyptec',
            'avatr ' => 'Avatr',
        ];

        foreach ($prefixMap as $prefix => $canonical) {
            if (str_starts_with($key, $prefix)) {
                return $canonical;
            }
        }

        $trimmed = trim((string) $rawBrand);
        if (mb_strlen($trimmed) <= 4 && $trimmed === mb_strtoupper($trimmed, 'UTF-8') && preg_match('/^[A-Z0-9]+$/', $trimmed)) {
            return $trimmed;
        }

        return Str::title($key);
    }

    /**
     * Return all raw brand strings from a candidate list that match the requested brand filter.
     *
     * @param  string  $filter
     * @param  iterable<string>  $candidates
     * @return array<int, string>
     */
    public static function matchingRawVariants(string $filter, iterable $candidates): array
    {
        $normalizedFilter = self::normalize($filter);
        $filterLower = mb_strtolower(trim($filter), 'UTF-8');
        $matches = [];

        foreach ($candidates as $raw) {
            if (!is_string($raw) || trim($raw) === '') {
                continue;
            }
            if (self::normalize($raw) === $normalizedFilter || str_contains(mb_strtolower($raw, 'UTF-8'), $filterLower)) {
                $matches[] = $raw;
            }
        }

        return array_values(array_unique($matches));
    }

    /**
     * Return distinct raw brands present in vehicles / charging_sessions that are not yet in the dictionary.
     *
     * @return array<int, string>
     */
    public static function unmappedRawBrands(): array
    {
        $dictionary = self::getDictionary();
        $rawBrands = collect();

        if (Schema::hasTable('vehicles')) {
            $rawBrands = $rawBrands->merge(
                DB::table('vehicles')->whereNotNull('brand')->distinct()->pluck('brand')
            );
        }

        if (Schema::hasTable('charging_sessions')) {
            $rawBrands = $rawBrands->merge(
                DB::table('charging_sessions')->whereNotNull('vehicle_brand')->distinct()->pluck('vehicle_brand')
            );
        }

        return $rawBrands
            ->map(fn ($b) => trim((string) $b))
            ->filter(fn ($b) => $b !== '')
            ->unique()
            ->filter(function (string $raw) use ($dictionary): bool {
                $key = self::canonicalKey($raw);
                if ($key === '') {
                    return false;
                }

                return !isset($dictionary['aliases'][$key]) && !isset($dictionary['brands'][$key]);
            })
            ->sort()
            ->values()
            ->all();
    }

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget('report_filter_options');
    }

    /**
     * @return array{brands: array<string, string>, aliases: array<string, string>}
     */
    private static function getDictionary(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addHours(6), function (): array {
            $brands = [];
            $aliases = [];

            if (Schema::hasTable('vehicle_brands') && Schema::hasTable('vehicle_brand_aliases')) {
                $dbBrands = VehicleBrand::where('is_active', true)->get(['id', 'name']);
                foreach ($dbBrands as $brand) {
                    $brands[self::canonicalKey($brand->name)] = $brand->name;
                }

                $dbAliases = VehicleBrandAlias::with('brand:id,name,is_active')->get();
                foreach ($dbAliases as $alias) {
                    if ($alias->brand && $alias->brand->is_active) {
                        $aliases[$alias->normalized_alias] = $alias->brand->name;
                    }
                }
            }

            if (!empty($brands) || !empty($aliases)) {
                return ['brands' => $brands, 'aliases' => $aliases];
            }

            // Fallback built-in dictionary if tables are empty or not yet seeded
            foreach (self::defaultDictionary() as $canonical => $aliasList) {
                $brands[self::canonicalKey($canonical)] = $canonical;
                foreach ($aliasList as $alias) {
                    $key = self::canonicalKey($alias);
                    if ($key !== '') {
                        $aliases[$key] = $canonical;
                    }
                }
            }

            return ['brands' => $brands, 'aliases' => $aliases];
        });
    }

    /**
     * Default canonical brands and known aliases.
     *
     * @return array<string, array<int, string>>
     */
    public static function defaultDictionary(): array
    {
        return [
            'BYD' => ['byd', 'Byd', 'B4YD', 'BYB', 'BUD', 'Bdy', 'Bye', 'Dyd', 'Byd Yuan Up', 'BYd Dolphi', 'Dolphin Mini', 'bus', 'Han', 'CYB'],
            'GAC' => ['Gac', 'GAG', 'Gap', 'Gag I60', 'Gac S7', 'Gac Ion I60', 'GAC I60', 'GAC AXIONUT', 'Gac Aione', 'Gac Aion I60', 'Gac Aion', 'Gac - Aion', '6788 REK', 'Hace'],
            'Aion' => ['Aion', 'Aion Ut', 'Aion I60', 'AION GAC', 'aiin', 'Airón', 'Auon', 'IAON', 'Ion', 'I60', 'Akon'],
            'Changan' => ['Changan', 'Changang', 'Changan Q05', 'Changan Huntr', 'Changan Hunter', 'Changam', 'Changai', 'Changab', 'Changa', 'Chan Gan', 'Chan Gam', 'Chagan', 'Shangan', 'Cs5', 'Quiyuan'],
            'Deepal' => ['Deepal', 'Depal', 'Deepal S07', 'Deepal Changan', 'S07ev', 'Sepal'],
            'Volkswagen' => ['Volkswagen', 'Wolsvagen', 'Volstwagen', 'VW ID4'],
            'Dongfeng' => ['Dongfeng', 'Dong feng', 'Donfeng', 'Dondf', 'Dingfeng'],
            'Geely' => ['Geely', 'Geeley', 'Gel y'],
            'Riddara' => ['Riddara', 'RIDDDARA', 'Ridarra', 'Radar'],
            'Kaiyi' => ['Kaiyi', 'Kayi', 'Kiyi', 'Kaik'],
            'iCar' => ['Icar', 'Icaur', 'ICar 03', 'AIQAR'],
            'Lingbox' => ['Lingbox', 'b'],
            'Audi' => ['Audi', 'Si Sr'],
            'Chery' => ['Chery', 'Cherry'],
            'Mercedes-Benz' => ['Mercedes-Benz', 'Mercedes Benz', 'Mercedes'],
            'Ford' => ['Ford', 'Ford Mustang', 'Mustang'],
            'Mini' => ['Mini', 'Mini Cooper'],
            'Hyptec' => ['Hyptec', 'Hytep'],
            'Avatr' => ['Avatr', 'Avatar'],
            'Jetour' => ['Jetour', 'Jeture'],
            'GWM' => ['GWM', 'Gwm 500'],
            'Omoda' => ['Omoda', 'OMODA E5'],
            'Honda' => ['Honda', 'Honda Prologue'],
            'Porsche' => ['Porsche', 'Porche'],
            'Toyota' => ['Toyota', 'Vigo', 'Bz3'],
            'Tesla' => ['Tesla', 'Tes'],
            'JAC' => ['Jac', 'Tac', 'Fac', 'Fax'],
            'Jaecoo' => ['Jaecoo', 'Jail'],
            'GMC' => ['GMC', 'GM'],
            'Wuling' => ['Wuling', 'Wuling Motors'],
            'Lucid' => ['Lucid', 'Lucia'],
            'BMW' => ['Bmw'],
            'MG' => ['MG'],
            'ZNA' => ['Zna'],
            'DFSK' => ['DFSk'],
            'BAW' => ['Baw'],
            'JMEV' => ['JMEV'],
            'CNHTC' => ['CNHTC'],
            'Kia' => ['Kia'],
            'Nissan' => ['Nissan'],
            'Volvo' => ['Volvo'],
            'Subaru' => ['Subaru'],
            'Mazda' => ['Mazda'],
            'Chevrolet' => ['Chevrolet'],
            'Cadillac' => ['Cadillac'],
            'Lexus' => ['Lexus'],
            'Maxus' => ['Maxus'],
            'Nammi' => ['Nammi'],
            'Ora' => ['Ora'],
            'Rivian' => ['Rivian'],
            'Rox' => ['Rox'],
            'Rodaria' => ['Rodaria', 'Rodaría'],
            'Rely' => ['Rely'],
            'Reach' => ['Reach'],
            'Sitrak' => ['sitrak'],
            'Forthing' => ['Forthing', 'Fortin'],
            'Fisker' => ['Fisker'],
            'Ferplay' => ['Ferplay'],
            'Farizon' => ['Farizon'],
            'Fangchengbao' => ['Fangchengbao'],
            'ArcFox' => ['ArcFox'],
            'Hummer' => ['HUMMER'],
            'Karry' => ['Karry'],
            'Xpeng' => ['Xpeng'],
            'Xiaomi' => ['Xiaomi'],
            'Desconocida' => ['Desconocida', 'Desconocido', 'Vehículo', 'Avión', '2026', '0', 'ELECTRICO', 'Chino', 'SUC'],
        ];
    }
}


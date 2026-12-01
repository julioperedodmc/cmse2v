<?php

namespace Tests\Feature;

use App\Models\ChargingSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleBrand;
use App\Models\VehicleBrandAlias;
use App\Services\VehicleBrandNormalizer;
use Database\Seeders\VehicleBrandDictionarySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VehicleBrandNormalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalizer_maps_user_examples_and_seeder_dictionary(): void
    {
        $this->seed(VehicleBrandDictionarySeeder::class);

        $this->assertSame('GAC', VehicleBrandNormalizer::normalize('6788 REK'));
        $this->assertSame('Lingbox', VehicleBrandNormalizer::normalize('b'));
        $this->assertSame('BYD', VehicleBrandNormalizer::normalize('bus'));
        $this->assertSame('Audi', VehicleBrandNormalizer::normalize('Si Sr'));
        $this->assertSame('Desconocida', VehicleBrandNormalizer::normalize('Vehículo'));
        $this->assertSame('Desconocida', VehicleBrandNormalizer::normalize('Avión'));
        $this->assertSame('Desconocida', VehicleBrandNormalizer::normalize('2026'));
        $this->assertSame('Desconocida', VehicleBrandNormalizer::normalize('0'));

        $this->assertSame('BYD', VehicleBrandNormalizer::normalize('B4YD'));
        $this->assertSame('BYD', VehicleBrandNormalizer::normalize('BYd Dolphi'));
        $this->assertSame('Volkswagen', VehicleBrandNormalizer::normalize('Wolsvagen'));
        $this->assertSame('Volkswagen', VehicleBrandNormalizer::normalize('VW ID4'));
        $this->assertSame('Dongfeng', VehicleBrandNormalizer::normalize('Dondf'));
        $this->assertSame('Changan', VehicleBrandNormalizer::normalize('Chan Gam'));
        $this->assertSame('Deepal', VehicleBrandNormalizer::normalize('Deepal S07'));
        $this->assertSame('Kaiyi', VehicleBrandNormalizer::normalize('Kiyi'));
    }

    public function test_custom_alias_added_to_catalog_invalidates_cache_and_applies_immediately(): void
    {
        $this->seed(VehicleBrandDictionarySeeder::class);

        $gac = VehicleBrand::where('name', 'GAC')->firstOrFail();

        VehicleBrandAlias::create([
            'vehicle_brand_id' => $gac->id,
            'alias' => 'MiMarcaRara123',
        ]);

        $this->assertSame('GAC', VehicleBrandNormalizer::normalize('mimarcarara123'));
    }

    public function test_vehicle_report_groups_brand_variants_together(): void
    {
        $this->seed(VehicleBrandDictionarySeeder::class);

        $user = User::factory()->create();

        $v1 = Vehicle::create([
            'user_id' => $user->id,
            'brand' => 'BYD',
            'model' => 'Yuan Plus',
            'plate' => '111AAA',
            'battery_capacity' => 60,
        ]);

        $v2 = Vehicle::create([
            'user_id' => $user->id,
            'brand' => 'Byd',
            'model' => 'Dolphin',
            'plate' => '222BBB',
            'battery_capacity' => 44,
        ]);

        $v3 = Vehicle::create([
            'user_id' => $user->id,
            'brand' => 'bus',
            'model' => 'K9',
            'plate' => '333CCC',
            'battery_capacity' => 300,
        ]);

        $v4 = Vehicle::create([
            'user_id' => $user->id,
            'brand' => '6788 REK',
            'model' => 'Hino',
            'plate' => '444DDD',
            'battery_capacity' => 80,
        ]);

        ChargingSession::create([
            'transaction_id' => 1001,
            'charge_box_id' => 'CB01',
            'connector_id' => 1,
            'user_id' => $user->id,
            'vehicle_id' => $v1->id,
            'vehicle_brand' => 'B4YD',
            'vehicle_model' => 'Yuan Up',
            'vehicle_plate' => '111AAA',
            'start_time' => now()->subMinutes(40),
            'stop_time' => now()->subMinutes(10),
            'total_energy_kwh' => 15.5,
            'status' => 'COMPLETED',
        ]);

        ChargingSession::create([
            'transaction_id' => 1002,
            'charge_box_id' => 'CB01',
            'connector_id' => 1,
            'user_id' => $user->id,
            'vehicle_id' => $v2->id,
            'vehicle_brand' => 'Byd',
            'vehicle_model' => 'Dolphin',
            'vehicle_plate' => '222BBB',
            'start_time' => now()->subMinutes(70),
            'stop_time' => now()->subMinutes(20),
            'total_energy_kwh' => 20.0,
            'status' => 'COMPLETED',
        ]);

        ChargingSession::create([
            'transaction_id' => 1003,
            'charge_box_id' => 'CB01',
            'connector_id' => 1,
            'user_id' => $user->id,
            'vehicle_id' => $v4->id,
            'vehicle_brand' => '6788 REK',
            'vehicle_model' => 'Hino',
            'vehicle_plate' => '444DDD',
            'start_time' => now()->subMinutes(25),
            'stop_time' => now()->subMinutes(5),
            'total_energy_kwh' => 10.0,
            'status' => 'COMPLETED',
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/mobile/reports/vehicles');

        $response->assertOk();

        $topBrands = collect($response->json('top_brands'));
        $bydTop = $topBrands->firstWhere('brand', 'BYD');
        $gacTop = $topBrands->firstWhere('brand', 'GAC');

        $this->assertNotNull($bydTop);
        $this->assertSame(3, $bydTop['count']);
        $this->assertNull($topBrands->firstWhere('brand', 'Byd'));
        $this->assertNull($topBrands->firstWhere('brand', 'bus'));

        $this->assertNotNull($gacTop);
        $this->assertSame(1, $gacTop['count']);

        $durationByBrand = collect($response->json('charging_statistics.duration_by_brand'));
        $bydDuration = $durationByBrand->firstWhere('brand', 'BYD');
        $this->assertNotNull($bydDuration);
        $this->assertSame(2, $bydDuration['sessions_count']);
        $this->assertSame(40.0, (float) $bydDuration['avg_duration_minutes']);
    }
}


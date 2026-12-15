<?php

namespace Database\Seeders;

use App\Domain\Shipping\Models\DeliveryZone;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Bangladesh divisions, districts and thanas + three starter delivery zones.
 * Safe to run on production; does nothing if locations already exist.
 * Data source: database/data/bd-locations.json (see "source" inside).
 */
class LocationSeeder extends Seeder
{
    /** Dhaka-district upazilas and nearby districts priced as "suburbs". */
    private const SUBURB_THANAS = ['Savar', 'Keraniganj', 'Dhamrai', 'Dohar', 'Nawabganj'];

    private const SUBURB_DISTRICTS = ['Gazipur', 'Narayanganj'];

    public function run(): void
    {
        if (District::query()->exists()) {
            return;
        }

        $data = json_decode((string) file_get_contents(database_path('data/bd-locations.json')), true, flags: JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($data) {
            $inside = DeliveryZone::query()->create(['name' => 'Inside Dhaka', 'name_bn' => 'ঢাকার ভিতরে', 'charge' => (int) config('hellosquare.delivery.inside_dhaka_charge', 7000), 'estimated_days' => '1–2', 'position' => 0]);
            $suburbs = DeliveryZone::query()->create(['name' => 'Dhaka suburbs', 'name_bn' => 'ঢাকার আশেপাশে', 'charge' => 10000, 'estimated_days' => '2–3', 'position' => 1]);
            $outside = DeliveryZone::query()->create(['name' => 'Outside Dhaka', 'name_bn' => 'ঢাকার বাইরে', 'charge' => (int) config('hellosquare.delivery.outside_dhaka_charge', 13000), 'estimated_days' => '2–4', 'is_default' => true, 'position' => 2]);

            DB::table('divisions')->insert(array_map(fn ($d) => ['id' => $d['id'], 'name' => $d['name'], 'name_bn' => $d['bn']], $data['divisions']));

            foreach ($data['districts'] as $d) {
                $zone = match (true) {
                    $d['name'] === 'Dhaka' => $inside->id,
                    in_array($d['name'], self::SUBURB_DISTRICTS, true) => $suburbs->id,
                    default => $outside->id,
                };
                DB::table('districts')->insert(['id' => $d['id'], 'division_id' => $d['division_id'], 'name' => $d['name'], 'name_bn' => $d['bn'], 'delivery_zone_id' => $zone, 'is_active' => true]);
            }

            $dhakaId = collect($data['districts'])->firstWhere('name', 'Dhaka')['id'];
            $rows = [];
            foreach ($data['thanas'] as $t) {
                $zone = $t['district_id'] === $dhakaId && in_array($t['name'], self::SUBURB_THANAS, true) ? $suburbs->id : null;
                $rows[] = [
                    'district_id' => $t['district_id'], 'name' => $t['name'], 'name_bn' => $t['bn'],
                    'is_metro' => (bool) ($t['metro'] ?? false), 'delivery_zone_id' => $zone, 'is_active' => true,
                ];
            }
            foreach (array_chunk($rows, 200) as $chunk) {
                Thana::query()->insert($chunk);
            }
        });
    }
}

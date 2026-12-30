<?php

use App\Support\ServiceZoneMatcher;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SERVICE_ZONES = [
        ['code' => 'WIL-07', 'name' => 'Wilayah 7', 'area_description' => 'Taman'],
        ['code' => 'WIL-08', 'name' => 'Wilayah 8', 'area_description' => 'Buduran'],
        ['code' => 'WIL-09', 'name' => 'Wilayah 9', 'area_description' => 'Tenggilis Mejoyo'],
        ['code' => 'WIL-10', 'name' => 'Wilayah 10', 'area_description' => 'Wonocolo'],
        ['code' => 'WIL-11', 'name' => 'Wilayah 11', 'area_description' => 'Mulyorejo'],
    ];

    public function up(): void
    {
        $now = now();
        $zones = array_map(fn (array $zone): array => [
            ...$zone,
            'slot_count' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ], self::SERVICE_ZONES);

        DB::table('service_zones')->insertOrIgnore($zones);

        $matcher = app(ServiceZoneMatcher::class);
        DB::table('addresses')
            ->whereNull('service_zone_id')
            ->select(['id', 'full_address'])
            ->orderBy('id')
            ->get()
            ->each(function (object $address) use ($matcher): void {
                $serviceZone = $matcher->matchAddressText($address->full_address);

                if ($serviceZone !== null) {
                    DB::table('addresses')
                        ->where('id', $address->id)
                        ->whereNull('service_zone_id')
                        ->update(['service_zone_id' => $serviceZone->id]);
                }
            });
    }

    public function down(): void
    {
        DB::table('service_zones')
            ->whereIn('code', array_column(self::SERVICE_ZONES, 'code'))
            ->delete();
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SERVICE_ZONES = [
        [
            'code' => 'WIL-12',
            'name' => 'Wilayah 12',
            'area_description' => 'Gubeng / Genteng / Tegalsari / Simokerto / Sawahan / Bubutan / Wonokromo / Gayungan / Jambangan',
        ],
        [
            'code' => 'WIL-13',
            'name' => 'Wilayah 13',
            'area_description' => 'Tambaksari / Kenjeran / Bulak / Semampir / Pabean Cantian / Krembangan',
        ],
        [
            'code' => 'WIL-14',
            'name' => 'Wilayah 14',
            'area_description' => 'Asemrowo / Tandes / Sukomanunggal / Dukuh Pakis / Wiyung / Lakarsantri / Sambikerep / Benowo / Pakal',
        ],
        [
            'code' => 'WIL-15',
            'name' => 'Wilayah 15',
            'area_description' => 'Sidoarjo / Candi / Sukodono / Wonoayu',
        ],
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
    }

    public function down(): void
    {
        DB::table('service_zones')
            ->whereIn('code', array_column(self::SERVICE_ZONES, 'code'))
            ->delete();
    }
};

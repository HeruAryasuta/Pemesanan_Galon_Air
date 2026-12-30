<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const UPDATED_AREAS = [
        'WIL-1' => 'Gubeng / Genteng / Tegalsari / Simokerto / Sawahan / Bubutan / Wonokromo / Gayungan / Jambangan / Rungkut / Gunung Anyar / Tenggilis Mejoyo / Wonocolo',
        'WIL-2' => 'Tambaksari / Kenjeran / Bulak / Semampir / Pabean Cantian / Krembangan / Sukolilo / Mulyorejo',
        'WIL-3' => 'Asemrowo / Tandes / Sukomanunggal / Dukuh Pakis / Wiyung / Lakarsantri / Sambikerep / Benowo / Pakal / Karangpilang',
        'WIL-4' => 'Balongbendo / Buduran / Candi / Gedangan / Jabon / Krembung / Krian / Prambon / Porong / Sedati / Sidoarjo / Sukodono / Taman / Tanggulangin / Tarik / Tulangan / Waru / Wonoayu',
    ];

    private const PREVIOUS_AREAS = [
        'WIL-1' => 'Gubeng / Genteng / Tegalsari / Simokerto / Sawahan / Bubutan / Wonokromo / Gayungan / Jambangan / Rungkut / Gunung Anyar / Tenggilis Mejoyo / Wonocolo',
        'WIL-2' => 'Tambaksari / Kenjeran / Bulak / Semampir / Pabean Cantian / Krembangan / Sukolilo / Mulyorejo',
        'WIL-3' => 'Asemrowo / Tandes / Sukomanunggal / Dukuh Pakis / Wiyung / Lakarsantri / Sambikerep / Benowo / Pakal',
        'WIL-4' => 'Sidoarjo / Candi / Sukodono / Wonoayu / Waru / Gedangan / Sedati / Taman / Buduran',
    ];

    public function up(): void
    {
        $this->updateAreas(self::UPDATED_AREAS);
    }

    public function down(): void
    {
        $this->updateAreas(self::PREVIOUS_AREAS);
    }

    /**
     * @param  array<string, string>  $areasByCode
     */
    private function updateAreas(array $areasByCode): void
    {
        foreach ($areasByCode as $code => $areas) {
            DB::table('service_zones')
                ->where('code', $code)
                ->update([
                    'area_description' => $areas,
                    'updated_at' => now(),
                ]);
        }
    }
};

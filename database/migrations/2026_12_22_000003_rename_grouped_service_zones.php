<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const GROUPS = [
        'WIL-12' => [
            'code' => 'WIL-1',
            'name' => 'Wilayah 1',
            'region_label' => 'Surabaya tengah/selatan',
            'area_description' => 'Gubeng / Genteng / Tegalsari / Simokerto / Sawahan / Bubutan / Wonokromo / Gayungan / Jambangan / Rungkut / Gunung Anyar / Tenggilis Mejoyo / Wonocolo',
            'area_aliases' => 'Surabaya Tengah, Surabaya Selatan',
        ],
        'WIL-13' => [
            'code' => 'WIL-2',
            'name' => 'Wilayah 2',
            'region_label' => 'Surabaya timur/utara',
            'area_description' => 'Tambaksari / Kenjeran / Bulak / Semampir / Pabean Cantian / Krembangan / Sukolilo / Mulyorejo',
            'area_aliases' => 'Surabaya Timur, Surabaya Utara',
        ],
        'WIL-14' => [
            'code' => 'WIL-3',
            'name' => 'Wilayah 3',
            'region_label' => 'Surabaya barat',
            'area_description' => 'Asemrowo / Tandes / Sukomanunggal / Dukuh Pakis / Wiyung / Lakarsantri / Sambikerep / Benowo / Pakal',
            'area_aliases' => 'Surabaya Barat',
        ],
        'WIL-15' => [
            'code' => 'WIL-4',
            'name' => 'Wilayah 4',
            'region_label' => 'Sidoarjo',
            'area_description' => 'Sidoarjo / Candi / Sukodono / Wonoayu / Waru / Gedangan / Sedati / Taman / Buduran',
            'area_aliases' => 'Wadung Asri',
        ],
    ];

    public function up(): void
    {
        Schema::create('service_zone_display_backups', function (Blueprint $table): void {
            $table->string('entity_type', 20);
            $table->unsignedBigInteger('entity_id');
            $table->string('code', 20)->nullable();
            $table->string('name', 100)->nullable();
            $table->string('area_description', 255)->nullable();
            $table->unsignedSmallInteger('slot_count')->nullable();
            $table->boolean('is_active')->nullable();
            $table->string('region_label', 100)->nullable();
            $table->text('area_aliases')->nullable();
            $table->unsignedBigInteger('snapshot_zone_id')->nullable();
            $table->string('snapshot_zone_name')->nullable();
            $table->string('snapshot_zone_area')->nullable();
            $table->primary(['entity_type', 'entity_id']);
        });

        DB::table('service_zones')
            ->orderBy('id')
            ->chunkById(100, function ($zones): void {
                foreach ($zones as $zone) {
                    DB::table('service_zone_display_backups')->insert([
                        'entity_type' => 'zone',
                        'entity_id' => $zone->id,
                        'code' => $zone->code,
                        'name' => $zone->name,
                        'area_description' => $zone->area_description,
                        'slot_count' => $zone->slot_count,
                        'is_active' => $zone->is_active,
                    ]);
                }
            });

        Schema::table('service_zones', function (Blueprint $table): void {
            $table->string('region_label', 100)->nullable()->after('area_description');
            $table->text('area_aliases')->nullable()->after('region_label');
        });

        $targetIds = [];
        foreach (self::GROUPS as $oldCode => $group) {
            $target = DB::table('service_zones')->where('code', $oldCode)->first();
            if ($target === null) {
                throw new RuntimeException("Wilayah tujuan {$oldCode} tidak ditemukan.");
            }

            $targetIds[$oldCode] = (int) $target->id;
        }

        DB::table('orders')
            ->whereIn('order_service_zone_id', array_values($targetIds))
            ->orderBy('id')
            ->chunkById(100, function ($orders): void {
                foreach ($orders as $order) {
                    DB::table('service_zone_display_backups')->insert([
                        'entity_type' => 'order',
                        'entity_id' => $order->id,
                        'snapshot_zone_id' => $order->order_service_zone_id,
                        'snapshot_zone_name' => $order->order_service_zone_name,
                        'snapshot_zone_area' => $order->order_service_zone_area,
                    ]);
                }
            });

        DB::table('service_zones')
            ->whereIn('code', array_map(fn (int $number): string => 'WIL-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT), range(1, 11)))
            ->orderBy('id')
            ->get()
            ->each(function (object $zone): void {
                DB::table('service_zones')->where('id', $zone->id)->update([
                    'code' => 'OLD-'.$zone->code,
                    'name' => 'Arsip '.$zone->name,
                    'updated_at' => now(),
                ]);
            });

        foreach (self::GROUPS as $oldCode => $group) {
            $targetId = $targetIds[$oldCode];
            DB::table('service_zones')->where('id', $targetId)->update([
                ...$group,
                'updated_at' => now(),
            ]);

            DB::table('orders')
                ->where('order_service_zone_id', $targetId)
                ->update([
                    'order_service_zone_name' => $group['name'],
                    'order_service_zone_area' => $group['area_description'],
                ]);
        }
    }

    public function down(): void
    {
        DB::table('service_zone_display_backups')
            ->where('entity_type', 'order')
            ->orderBy('entity_id')
            ->chunkById(100, function ($orders): void {
                foreach ($orders as $order) {
                    DB::table('orders')->where('id', $order->entity_id)->update([
                        'order_service_zone_id' => $order->snapshot_zone_id,
                        'order_service_zone_name' => $order->snapshot_zone_name,
                        'order_service_zone_area' => $order->snapshot_zone_area,
                    ]);
                }
            }, 'entity_id', 'entity_id');

        DB::table('service_zones')->orderBy('id')->get(['id'])->each(function (object $zone): void {
            DB::table('service_zones')->where('id', $zone->id)->update([
                'code' => 'TMP-'.$zone->id,
            ]);
        });

        DB::table('service_zone_display_backups')
            ->where('entity_type', 'zone')
            ->orderBy('entity_id')
            ->chunkById(100, function ($zones): void {
                foreach ($zones as $zone) {
                    DB::table('service_zones')->where('id', $zone->entity_id)->update([
                        'code' => $zone->code,
                        'name' => $zone->name,
                        'area_description' => $zone->area_description,
                        'slot_count' => $zone->slot_count,
                        'is_active' => $zone->is_active,
                    ]);
                }
            }, 'entity_id', 'entity_id');

        Schema::table('service_zones', function (Blueprint $table): void {
            $table->dropColumn(['region_label', 'area_aliases']);
        });
        Schema::dropIfExists('service_zone_display_backups');
    }
};

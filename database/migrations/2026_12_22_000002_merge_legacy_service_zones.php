<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ZONE_MERGES = [
        'WIL-01' => 'WIL-15',
        'WIL-02' => 'WIL-15',
        'WIL-03' => 'WIL-15',
        'WIL-04' => 'WIL-12',
        'WIL-05' => 'WIL-12',
        'WIL-06' => 'WIL-13',
        'WIL-07' => 'WIL-15',
        'WIL-08' => 'WIL-15',
        'WIL-09' => 'WIL-12',
        'WIL-10' => 'WIL-12',
        'WIL-11' => 'WIL-13',
    ];

    private const ZONE_AREAS = [
        'WIL-12' => 'Gubeng / Genteng / Tegalsari / Simokerto / Sawahan / Bubutan / Wonokromo / Gayungan / Jambangan / Rungkut / Gunung Anyar / Tenggilis Mejoyo / Wonocolo',
        'WIL-13' => 'Tambaksari / Kenjeran / Bulak / Semampir / Pabean Cantian / Krembangan / Sukolilo / Mulyorejo',
        'WIL-15' => 'Sidoarjo / Candi / Sukodono / Wonoayu / Waru / Wadung Asri / Gedangan / Sedati / Taman / Buduran',
    ];

    public function up(): void
    {
        Schema::create('service_zone_merge_backups', function (Blueprint $table): void {
            $table->string('entity_type', 20);
            $table->unsignedBigInteger('entity_id');
            $table->unsignedBigInteger('service_zone_id')->nullable();
            $table->string('zone_name')->nullable();
            $table->string('zone_area')->nullable();
            $table->unsignedSmallInteger('slot_count')->nullable();
            $table->primary(['entity_type', 'entity_id']);
        });

        Schema::table('service_zones', function (Blueprint $table): void {
            $table->boolean('is_active')->default(true)->after('slot_count');
        });

        $sourceZones = [];
        foreach (self::ZONE_MERGES as $sourceCode => $targetCode) {
            $sourceZones[$sourceCode] = DB::table('service_zones')->where('code', $sourceCode)->first();
            if ($sourceZones[$sourceCode] === null) {
                throw new RuntimeException("Wilayah sumber {$sourceCode} tidak ditemukan.");
            }
        }

        $targetZones = [];
        foreach (array_unique(array_values(self::ZONE_MERGES)) as $targetCode) {
            $targetZones[$targetCode] = DB::table('service_zones')->where('code', $targetCode)->first();
            if ($targetZones[$targetCode] === null) {
                throw new RuntimeException("Wilayah tujuan {$targetCode} tidak ditemukan.");
            }
        }

        $this->backupZones([...$sourceZones, ...$targetZones]);

        $sourceIds = array_map(fn (object $zone): int => (int) $zone->id, $sourceZones);
        $this->backupAssignments('addresses', 'address', $sourceIds);
        $this->backupAssignments('couriers', 'courier', $sourceIds);
        $this->backupOrders($sourceIds);
        $this->backfillOrderZoneSnapshots();

        $courierCounts = [];
        foreach (self::ZONE_MERGES as $sourceCode => $targetCode) {
            $sourceZone = $sourceZones[$sourceCode];
            $targetZone = $targetZones[$targetCode];

            DB::table('addresses')
                ->where('service_zone_id', $sourceZone->id)
                ->update(['service_zone_id' => $targetZone->id]);
            DB::table('couriers')
                ->where('service_zone_id', $sourceZone->id)
                ->update(['service_zone_id' => $targetZone->id]);

            DB::table('orders')
                ->where('order_service_zone_id', $sourceZone->id)
                ->whereNotIn('status', ['delivered', 'cancelled'])
                ->update([
                    'order_service_zone_id' => $targetZone->id,
                    'order_service_zone_name' => $targetZone->name,
                    'order_service_zone_area' => self::ZONE_AREAS[$targetCode],
                ]);

            $courierCounts[$targetCode] = ($courierCounts[$targetCode] ?? (int) $targetZone->slot_count)
                + (int) $sourceZone->slot_count;
        }

        foreach (self::ZONE_AREAS as $targetCode => $area) {
            $targetZone = $targetZones[$targetCode];
            $assignedCouriers = DB::table('couriers')->where('service_zone_id', $targetZone->id)->count();
            DB::table('service_zones')
                ->where('id', $targetZone->id)
                ->update([
                    'area_description' => $area,
                    'slot_count' => min(100, max($courierCounts[$targetCode], $assignedCouriers)),
                    'updated_at' => now(),
                ]);
        }

        DB::table('service_zones')
            ->whereIn('code', array_keys(self::ZONE_MERGES))
            ->update(['is_active' => false, 'updated_at' => now()]);
    }

    public function down(): void
    {
        $this->restoreAssignments('address', 'addresses');
        $this->restoreAssignments('courier', 'couriers');
        $this->restoreOrders();
        $this->restoreZones();

        DB::table('service_zones')->update(['is_active' => true]);

        Schema::table('service_zones', function (Blueprint $table): void {
            $table->dropColumn('is_active');
        });
        Schema::dropIfExists('service_zone_merge_backups');
    }

    private function backupZones(array $zones): void
    {
        foreach ($zones as $zone) {
            DB::table('service_zone_merge_backups')->insert([
                'entity_type' => 'zone',
                'entity_id' => $zone->id,
                'service_zone_id' => $zone->id,
                'zone_name' => $zone->name,
                'zone_area' => $zone->area_description,
                'slot_count' => $zone->slot_count,
            ]);
        }
    }

    private function backupAssignments(string $table, string $entityType, array $sourceIds): void
    {
        DB::table($table)
            ->whereIn('service_zone_id', $sourceIds)
            ->select(['id', 'service_zone_id'])
            ->orderBy('id')
            ->chunkById(100, function ($rows) use ($entityType): void {
                foreach ($rows as $row) {
                    DB::table('service_zone_merge_backups')->insert([
                        'entity_type' => $entityType,
                        'entity_id' => $row->id,
                        'service_zone_id' => $row->service_zone_id,
                    ]);
                }
            });
    }

    private function backupOrders(array $sourceIds): void
    {
        DB::table('orders')
            ->where(function ($query) use ($sourceIds): void {
                $query->whereIn('order_service_zone_id', $sourceIds)
                    ->orWhereNull('order_service_zone_id')
                    ->orWhereNull('order_service_zone_name')
                    ->orWhereNull('order_service_zone_area');
            })
            ->select(['id', 'order_service_zone_id', 'order_service_zone_name', 'order_service_zone_area'])
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('service_zone_merge_backups')->insert([
                        'entity_type' => 'order',
                        'entity_id' => $row->id,
                        'service_zone_id' => $row->order_service_zone_id,
                        'zone_name' => $row->order_service_zone_name,
                        'zone_area' => $row->order_service_zone_area,
                    ]);
                }
            });
    }

    private function backfillOrderZoneSnapshots(): void
    {
        DB::table('orders')
            ->leftJoin('addresses', 'addresses.id', '=', 'orders.address_id')
            ->leftJoin('service_zones as snapshot_zones', 'snapshot_zones.id', '=', 'orders.order_service_zone_id')
            ->leftJoin('service_zones as address_zones', 'address_zones.id', '=', 'addresses.service_zone_id')
            ->where(function ($query): void {
                $query->whereNull('orders.order_service_zone_id')
                    ->orWhereNull('orders.order_service_zone_name')
                    ->orWhereNull('orders.order_service_zone_area');
            })
            ->select([
                'orders.id',
                'orders.order_service_zone_id',
                'orders.order_service_zone_name',
                'orders.order_service_zone_area',
                'addresses.service_zone_id as address_zone_id',
                'snapshot_zones.name as snapshot_zone_name',
                'snapshot_zones.area_description as snapshot_zone_area',
                'address_zones.name as address_zone_name',
                'address_zones.area_description as address_zone_area',
            ])
            ->orderBy('orders.id')
            ->chunkById(100, function ($orders): void {
                foreach ($orders as $order) {
                    DB::table('orders')->where('id', $order->id)->update([
                        'order_service_zone_id' => $order->order_service_zone_id ?? $order->address_zone_id,
                        'order_service_zone_name' => $order->order_service_zone_name
                            ?? $order->snapshot_zone_name
                            ?? $order->address_zone_name,
                        'order_service_zone_area' => $order->order_service_zone_area
                            ?? $order->snapshot_zone_area
                            ?? $order->address_zone_area,
                    ]);
                }
            }, 'orders.id', 'id');
    }

    private function restoreAssignments(string $entityType, string $table): void
    {
        DB::table('service_zone_merge_backups')
            ->where('entity_type', $entityType)
            ->orderBy('entity_id')
            ->chunkById(100, function ($rows) use ($table): void {
                foreach ($rows as $row) {
                    DB::table($table)->where('id', $row->entity_id)
                        ->update(['service_zone_id' => $row->service_zone_id]);
                }
            }, 'entity_id', 'entity_id');
    }

    private function restoreOrders(): void
    {
        DB::table('service_zone_merge_backups')
            ->where('entity_type', 'order')
            ->orderBy('entity_id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('orders')->where('id', $row->entity_id)->update([
                        'order_service_zone_id' => $row->service_zone_id,
                        'order_service_zone_name' => $row->zone_name,
                        'order_service_zone_area' => $row->zone_area,
                    ]);
                }
            }, 'entity_id', 'entity_id');
    }

    private function restoreZones(): void
    {
        DB::table('service_zone_merge_backups')
            ->where('entity_type', 'zone')
            ->orderBy('entity_id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('service_zones')->where('id', $row->entity_id)->update([
                        'name' => $row->zone_name,
                        'area_description' => $row->zone_area,
                        'slot_count' => $row->slot_count,
                    ]);
                }
            }, 'entity_id', 'entity_id');
    }
};

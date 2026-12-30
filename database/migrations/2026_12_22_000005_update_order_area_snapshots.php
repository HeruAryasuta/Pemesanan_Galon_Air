<?php

use App\Support\ServiceZoneMatcher;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_detected_area_backups', function (Blueprint $table): void {
            $table->unsignedBigInteger('order_id')->primary();
            $table->string('service_zone_area')->nullable();
        });

        $activeZoneIds = DB::table('service_zones')->where('is_active', true)->select('id');
        $matcher = app(ServiceZoneMatcher::class);

        DB::table('orders')
            ->whereIn('order_service_zone_id', $activeZoneIds)
            ->select(['id', 'order_address_text', 'order_service_zone_area'])
            ->orderBy('id')
            ->chunkById(100, function ($orders) use ($matcher): void {
                foreach ($orders as $order) {
                    DB::table('order_detected_area_backups')->insert([
                        'order_id' => $order->id,
                        'service_zone_area' => $order->order_service_zone_area,
                    ]);
                    DB::table('orders')->where('id', $order->id)->update([
                        'order_service_zone_area' => $matcher->matchAddressAreaName($order->order_address_text ?? ''),
                    ]);
                }
            });
    }

    public function down(): void
    {
        DB::table('order_detected_area_backups')->orderBy('order_id')->chunkById(100, function ($orders): void {
            foreach ($orders as $order) {
                DB::table('orders')->where('id', $order->order_id)->update([
                    'order_service_zone_area' => $order->service_zone_area,
                ]);
            }
        }, 'order_id', 'order_id');

        Schema::dropIfExists('order_detected_area_backups');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'split_at')) {
            Schema::table('orders', function (Blueprint $table): void {
                $table->timestamp('split_at')->nullable()->after('ordered_at');
            });
        }

        Schema::table('deliveries', function (Blueprint $table): void {
            $table->index('order_id');
            $table->dropUnique('deliveries_order_id_unique');
            $table->unsignedInteger('shipment_number')->default(1)->after('order_id');
            $table->unique(['order_id', 'shipment_number']);
        });

        Schema::create('delivery_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('delivery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();
            $table->unique(['delivery_id', 'order_item_id']);
            $table->index('order_item_id');
        });

        DB::table('deliveries')
            ->join('order_items', 'order_items.order_id', '=', 'deliveries.order_id')
            ->select('deliveries.id as delivery_id', 'order_items.id as order_item_id', 'order_items.quantity')
            ->orderBy('deliveries.id')
            ->orderBy('order_items.id')
            ->chunk(100, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('delivery_items')->insert([
                        'delivery_id' => $row->delivery_id,
                        'order_item_id' => $row->order_item_id,
                        'quantity' => $row->quantity,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        $hasSplitDeliveries = DB::table('deliveries')
            ->select('order_id')
            ->groupBy('order_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasSplitDeliveries || DB::table('orders')->whereNotNull('split_at')->exists()) {
            throw new RuntimeException('Split pengiriman sudah tercatat; migrasi tidak dapat dibatalkan tanpa menghapus riwayat split.');
        }

        Schema::dropIfExists('delivery_items');
        Schema::table('deliveries', function (Blueprint $table): void {
            $table->dropUnique(['order_id', 'shipment_number']);
            $table->dropColumn('shipment_number');
            $table->unique('order_id');
            $table->dropIndex(['order_id']);
        });
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn('split_at');
        });
    }
};

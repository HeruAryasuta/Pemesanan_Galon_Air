<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->timestamp('paid_at')->nullable()->index();
        });

        DB::table('orders')
            ->leftJoin('deliveries', 'deliveries.order_id', '=', 'orders.id')
            ->where('orders.payment_status', 'paid')
            ->orderBy('orders.id')
            ->select([
                'orders.id',
                'orders.payment_reviewed_at',
                'deliveries.delivered_at',
                'orders.updated_at',
                'orders.ordered_at',
            ])
            ->chunkById(100, function ($orders): void {
                foreach ($orders as $order) {
                    $paidAt = $order->payment_reviewed_at
                        ?? $order->delivered_at
                        ?? $order->updated_at
                        ?? $order->ordered_at;

                    if ($paidAt !== null) {
                        DB::table('orders')
                            ->where('id', $order->id)
                            ->update(['paid_at' => Carbon::parse($paidAt)]);
                    }
                }
            }, 'orders.id', 'id');
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['paid_at']);
            $table->dropColumn('paid_at');
        });
    }
};

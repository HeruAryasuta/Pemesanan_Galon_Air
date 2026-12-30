<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $orders = DB::table('orders')
            ->join('deliveries', 'deliveries.order_id', '=', 'orders.id')
            ->where('orders.status', 'delivered')
            ->where('orders.payment_method', 'cod')
            ->where('orders.payment_status', 'unpaid')
            ->where('deliveries.status', 'delivered')
            ->select([
                'orders.id',
                'orders.updated_at',
                'deliveries.delivered_at',
            ])
            ->orderBy('orders.id')
            ->get();

        foreach ($orders as $order) {
            DB::table('orders')
                ->where('id', $order->id)
                ->where('status', 'delivered')
                ->where('payment_method', 'cod')
                ->where('payment_status', 'unpaid')
                ->update([
                    'payment_status' => 'paid',
                    'paid_at' => $order->delivered_at ?? $order->updated_at ?? now(),
                ]);
        }
    }

    public function down(): void {}
};

<?php

namespace App\Services;

use App\Models\Courier;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\DeliveryUpdateNotification;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class OrderCancellationService
{
    public function cancel(Order $order, User $actor, ?string $reason = null): void
    {
        DB::transaction(function () use ($order, $actor, $reason): void {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $this->cancelLockedOrder($lockedOrder, $actor, $reason);
        });
    }

    public function expireUnpaidTransfer(Order $order): bool
    {
        return DB::transaction(function () use ($order): bool {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $deadline = $lockedOrder->payment_deadline_at;

            if (
                $lockedOrder->payment_method !== 'bank_transfer'
                || ! in_array($lockedOrder->payment_status, ['unpaid', 'rejected'], true)
                || ! in_array($lockedOrder->status, ['pending', 'confirmed'], true)
                || $lockedOrder->stock_restored_at !== null
                || $deadline === null
                || $deadline->isFuture()
            ) {
                return false;
            }

            $this->cancelLockedOrder(
                $lockedOrder,
                null,
                'Batas waktu pembayaran transfer telah berakhir.',
            );

            return true;
        });
    }

    public function markRefunded(Order $order, User $actor, string $reference, ?string $note = null): void
    {
        DB::transaction(function () use ($order, $actor, $reference, $note): void {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (
                $lockedOrder->status !== 'cancelled'
                || $lockedOrder->payment_status !== 'paid'
                || $lockedOrder->refund_status !== 'pending'
            ) {
                throw new RuntimeException('Pesanan ini tidak sedang menunggu pengembalian dana.');
            }

            $lockedOrder->update([
                'refund_status' => 'refunded',
                'refund_reference' => $reference,
                'refund_note' => $note,
                'refunded_at' => now(),
                'refund_processed_by' => $actor->id,
            ]);
        });
    }

    private function cancelLockedOrder(Order $lockedOrder, ?User $actor, ?string $reason): void
    {
        if (! in_array($lockedOrder->status, ['pending', 'confirmed'], true)) {
            throw new RuntimeException('Pesanan hanya dapat dibatalkan sebelum kurir mulai mengantar.');
        }
        if ($lockedOrder->stock_restored_at !== null) {
            throw new RuntimeException('Stok pesanan ini sudah pernah dipulihkan. Hubungi admin.');
        }

        $deliveries = Delivery::query()
            ->where('order_id', $lockedOrder->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        if ($deliveries->contains(fn (Delivery $delivery): bool => ! in_array($delivery->status, ['pending', 'assigned'], true))) {
            throw new RuntimeException('Pengantaran sudah dimulai atau ditutup sehingga pesanan tidak dapat dibatalkan.');
        }

        $deliveryIds = $deliveries->modelKeys();
        $routeStops = RouteStop::query()
            ->whereIn('delivery_id', $deliveryIds)
            ->orderBy('route_id')
            ->lockForUpdate()
            ->get();
        $routeIds = $routeStops->pluck('route_id')->unique()->sort()->values();
        $routes = Route::query()->whereIn('id', $routeIds)->orderBy('id')->lockForUpdate()->get();
        $courierIds = $deliveries->pluck('courier_id')->filter()->map(fn ($id): int => (int) $id);

        foreach ($routes as $route) {
            if ($route->status !== 'planned') {
                throw new RuntimeException('Kurir sudah memulai rute. Pesanan tidak dapat dibatalkan dari halaman ini.');
            }
            $courierIds->push((int) $route->courier_id);

            $otherDeliveries = Delivery::query()
                ->whereIn('id', $route->stops()->pluck('delivery_id'))
                ->whereNotIn('id', $deliveryIds)
                ->with('order.user')
                ->lockForUpdate()
                ->get();
            $otherDeliveries->each(function (Delivery $routeDelivery): void {
                $routeDelivery->update([
                    'courier_id' => null,
                    'status' => 'pending',
                ]);
            });
            $otherDeliveries->pluck('order')->unique('id')->each(
                fn (Order $otherOrder) => $otherOrder->user->notify(DeliveryUpdateNotification::scheduleRemoved($otherOrder)),
            );

            $route->delete();
        }

        $items = OrderItem::query()
            ->where('order_id', $lockedOrder->id)
            ->get(['id', 'product_id', 'quantity']);
        $products = Product::query()
            ->whereIn('id', $items->pluck('product_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if ($products->count() !== $items->pluck('product_id')->unique()->count()) {
            throw new RuntimeException('Stok pesanan tidak dapat dipulihkan karena data produk tidak lengkap. Hubungi admin.');
        }

        foreach ($items as $item) {
            $product = $products->get($item->product_id);
            $stockBefore = $product->stock;
            $stockAfter = $stockBefore + $item->quantity;
            $product->increment('stock', $item->quantity);
            StockMovement::create([
                'product_id' => $product->id,
                'recorded_by' => $actor?->id,
                'movement_type' => 'cancellation_return',
                'quantity' => $item->quantity,
                'stock_before' => $stockBefore,
                'stock_after' => $stockAfter,
                'reference_type' => 'order_item',
                'reference_id' => $item->id,
                'reference_label' => 'Pesanan #'.$lockedOrder->id,
                'notes' => $reason,
            ]);
        }

        $isPaid = $lockedOrder->payment_status === 'paid';
        $lockedOrder->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'cancelled_by' => $actor?->id,
            'cancellation_reason' => $reason,
            'stock_restored_at' => now(),
            'payment_status' => $isPaid ? 'paid' : 'cancelled',
            'refund_status' => $isPaid ? 'pending' : 'not_required',
        ]);

        if ($deliveries->isNotEmpty()) {
            $deliveries->each(function (Delivery $delivery): void {
                $delivery->update([
                    'courier_id' => null,
                    'status' => 'failed',
                    'delivered_at' => null,
                ]);
            });

            if ($actor?->id !== $lockedOrder->user_id) {
                $lockedOrder->user->notify(DeliveryUpdateNotification::statusChanged($lockedOrder, 'failed'));
            }
        }

        foreach ($courierIds->unique() as $courierId) {
            $hasActiveDeliveries = Courier::query()
                ->find($courierId)
                ?->deliveries()
                ->whereIn('status', ['assigned', 'in_transit'])
                ->exists();

            if (! $hasActiveDeliveries) {
                Courier::query()->whereKey($courierId)->update(['is_available' => true]);
            }
        }
    }
}

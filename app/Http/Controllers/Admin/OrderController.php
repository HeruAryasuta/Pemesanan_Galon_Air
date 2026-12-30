<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Courier;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Order;
use App\Models\Vehicle;
use App\Notifications\DeliveryUpdateNotification;
use App\Services\OrderCancellationService;
use App\Support\CourierCapacity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $orders = Order::query()
            ->with(['user', 'delivery'])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = trim((string) $request->string('search'));
                $query->where(function ($orders) use ($search): void {
                    if (ctype_digit($search)) {
                        $orders->where('id', (int) $search)->orWhereHas('user', function ($users) use ($search): void {
                            $users->where('name', 'like', "%{$search}%");
                        });

                        return;
                    }

                    $orders->whereHas('user', function ($users) use ($search): void {
                        $users->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
                });
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate(15);

        return view('admin.orders.index', compact('orders'));
    }

    public function show(Order $order): View
    {
        $order->load([
            'user',
            'address.serviceZone',
            'items.product',
            'deliveries.courier.serviceZone',
            'deliveries.routeStop.route',
            'deliveries.items.orderItem.product',
        ]);
        $splitCapacityOptions = Vehicle::query()
            ->where('is_active', true)
            ->orderBy('capacity')
            ->pluck('capacity')
            ->unique()
            ->values();
        $capacity = app(CourierCapacity::class);
        $orderLoad = $capacity->orderLoad($order);
        $maximumCapacity = $splitCapacityOptions->max();
        $orderCapacityStatus = $capacity->capacityStatus(
            (float) $orderLoad,
            (float) ($maximumCapacity ?: 0),
        );
        $canSplitDelivery = $order->split_at === null
            && in_array($order->status, ['pending', 'confirmed'], true)
            && ($order->payment_method !== 'bank_transfer' || $order->payment_status === 'paid')
            && $order->deliveries->isNotEmpty()
            && $order->deliveries->every(fn (Delivery $delivery): bool => $delivery->status === 'pending'
                && $delivery->courier_id === null
                && $delivery->routeStop === null)
            && $orderLoad > (float) $splitCapacityOptions->min();

        return view('admin.orders.show', compact(
            'order',
            'splitCapacityOptions',
            'orderLoad',
            'orderCapacityStatus',
            'canSplitDelivery',
        ));
    }

    public function splitDelivery(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'capacity' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $shipmentCount = DB::transaction(function () use ($order, $validated): int {
                $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                $capacity = (int) $validated['capacity'];
                $activeCapacities = Vehicle::query()
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->pluck('capacity')
                    ->map(fn ($value): int => (int) $value);

                if (! $activeCapacities->contains($capacity)) {
                    throw new \RuntimeException('Pilih kapasitas kendaraan aktif yang tersedia.');
                }

                if (
                    $lockedOrder->split_at !== null
                    || ! in_array($lockedOrder->status, ['pending', 'confirmed'], true)
                    || ($lockedOrder->payment_method === 'bank_transfer' && $lockedOrder->payment_status !== 'paid')
                ) {
                    throw new \RuntimeException('Pesanan ini tidak dapat dipecah pada status saat ini.');
                }

                $deliveries = Delivery::query()
                    ->where('order_id', $lockedOrder->id)
                    ->orderBy('shipment_number')
                    ->lockForUpdate()
                    ->get();

                if ($deliveries->isEmpty() || $deliveries->contains(
                    fn (Delivery $delivery): bool => $delivery->status !== 'pending'
                        || $delivery->courier_id !== null
                        || $delivery->routeStop()->exists(),
                )) {
                    throw new \RuntimeException('Pengiriman sudah dijadwalkan atau dimulai sehingga tidak dapat dipecah.');
                }

                $orderItems = $lockedOrder->items()->with('product')->orderBy('id')->lockForUpdate()->get();
                $totalLoad = (float) $orderItems->sum(
                    fn ($item): float => (int) $item->quantity * (float) ($item->product->poin_muatan ?? 1),
                );
                if ($totalLoad <= $capacity) {
                    throw new \RuntimeException('Muatan pesanan tidak melebihi kapasitas yang dipilih.');
                }

                $shipments = [];
                $currentShipment = [];
                $remainingCapacity = (float) $capacity;

                foreach ($orderItems as $item) {
                    $remainingQuantity = $item->quantity;
                    $loadPoint = (float) ($item->product->poin_muatan ?? 1);

                    while ($remainingQuantity > 0) {
                        if ($remainingCapacity <= 0) {
                            $shipments[] = $currentShipment;
                            $currentShipment = [];
                            $remainingCapacity = $capacity;
                        }

                        $availableQuantity = (int) floor($remainingCapacity / $loadPoint);
                        if ($availableQuantity < 1) {
                            $shipments[] = $currentShipment;
                            $currentShipment = [];
                            $remainingCapacity = $capacity;
                            continue;
                        }

                        $allocated = min($remainingQuantity, $availableQuantity);
                        $currentShipment[$item->id] = ($currentShipment[$item->id] ?? 0) + $allocated;
                        $remainingQuantity -= $allocated;
                        $remainingCapacity -= $allocated * $loadPoint;
                    }
                }

                if ($currentShipment !== []) {
                    $shipments[] = $currentShipment;
                }

                $firstDelivery = $deliveries->first();
                $firstDelivery->items()->delete();

                foreach ($shipments as $shipmentIndex => $allocations) {
                    $delivery = $shipmentIndex === 0
                        ? $firstDelivery
                        : Delivery::create([
                            'order_id' => $lockedOrder->id,
                            'shipment_number' => $shipmentIndex + 1,
                            'status' => 'pending',
                        ]);
                    $delivery->update(['shipment_number' => $shipmentIndex + 1]);

                    foreach ($allocations as $orderItemId => $quantity) {
                        DeliveryItem::create([
                            'delivery_id' => $delivery->id,
                            'order_item_id' => $orderItemId,
                            'quantity' => $quantity,
                        ]);
                    }
                }

                $lockedOrder->update(['split_at' => now()]);

                return count($shipments);
            });
        } catch (\RuntimeException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withInput()->with('error', 'Gagal memecah pesanan. Silakan coba lagi.');
        }

        return back()->with('success', "Pesanan dipecah menjadi {$shipmentCount} pengiriman. Faktur dan pembayaran tetap menggunakan satu pesanan utama.");
    }

    public function update(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:pending,confirmed,processing,delivered'],
        ]);

        try {
            DB::transaction(function () use ($order, $validated): void {
                $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                $allowedTransitions = [
                    'pending' => [],
                    'confirmed' => ['processing'],
                    'processing' => ['delivered'],
                ];

                if ($lockedOrder->status === $validated['status']) {
                    return;
                }

                if (! in_array($validated['status'], $allowedTransitions[$lockedOrder->status] ?? [], true)) {
                    throw new \RuntimeException('Perubahan status pesanan tidak sesuai urutan proses.');
                }

                if ($lockedOrder->payment_method === 'bank_transfer' && $lockedOrder->payment_status !== 'paid') {
                    throw new \RuntimeException('Pesanan transfer harus menunggu verifikasi pembayaran sebelum diproses.');
                }

                $deliveries = Delivery::query()
                    ->where('order_id', $lockedOrder->id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
                if ($validated['status'] === 'processing' && ! $deliveries->contains('status', 'in_transit')) {
                    throw new \RuntimeException('Pesanan hanya dapat ditandai dalam pengantaran setelah kurir memulai tugas.');
                }

                if (
                    $validated['status'] === 'delivered'
                    && ($deliveries->isEmpty() || $deliveries->contains(
                        fn (Delivery $delivery): bool => ! in_array($delivery->status, ['in_transit', 'delivered'], true),
                    ))
                ) {
                    throw new \RuntimeException('Setiap bagian pengiriman harus sudah dimulai sebelum pesanan dapat diselesaikan.');
                }

                $orderUpdates = $validated;
                if ($validated['status'] === 'delivered'
                    && $lockedOrder->payment_method === 'cod'
                    && $lockedOrder->payment_status !== 'paid') {
                    $orderUpdates['payment_status'] = 'paid';
                    $orderUpdates['paid_at'] = now();
                }

                $lockedOrder->update($orderUpdates);
                if ($validated['status'] === 'delivered' && $deliveries->isNotEmpty()) {
                    $courierIds = collect();
                    foreach ($deliveries as $delivery) {
                        if ($delivery->status !== 'in_transit') {
                            continue;
                        }
                        if ($delivery->courier_id) {
                            $courierIds->push($delivery->courier_id);
                        }
                        $delivery->update([
                            'status' => 'delivered',
                            'delivered_at' => now(),
                        ]);
                        $route = $delivery->routeStop?->route;
                        if ($route && ! $route->stops()
                            ->whereHas('delivery', fn ($query) => $query->where('status', '!=', 'delivered'))
                            ->exists()) {
                            $route->update(['status' => 'completed']);
                        }
                    }
                    $lockedOrder->user->notify(DeliveryUpdateNotification::statusChanged($lockedOrder, 'delivered'));

                    foreach ($courierIds->unique() as $courierId) {
                        $hasActiveDeliveries = Courier::find($courierId)?->deliveries()
                            ->whereIn('status', ['assigned', 'in_transit'])
                            ->exists();

                        if (! $hasActiveDeliveries) {
                            Courier::whereKey($courierId)->update(['is_available' => true]);
                        }
                    }
                }
            });

            return back()->with('success', 'Status pesanan diperbarui.');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Gagal update status order #'.$order->id.': '.$e->getMessage());

            return back()->with('error', 'Gagal memperbarui status pesanan.');
        }
    }

    public function cancel(Request $request, Order $order, OrderCancellationService $cancellationService): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $cancellationService->cancel($order, $request->user(), $validated['reason']);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['order' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            Log::error('Gagal membatalkan pesanan #'.$order->id.': '.$exception->getMessage());

            return back()->with('error', 'Pesanan gagal dibatalkan. Silakan coba lagi.');
        }

        $order->refresh();
        $message = $order->payment_status === 'paid'
            ? 'Pesanan dibatalkan. Pengembalian dana menunggu diproses oleh admin.'
            : 'Pesanan berhasil dibatalkan dan stok telah dikembalikan.';

        return back()->with('success', $message);
    }

    public function markRefunded(Request $request, Order $order, OrderCancellationService $cancellationService): RedirectResponse
    {
        $validated = $request->validate([
            'reference' => ['required', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $cancellationService->markRefunded(
                $order,
                $request->user(),
                $validated['reference'],
                $validated['note'] ?? null,
            );
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['reference' => $exception->getMessage()]);
        } catch (\Throwable $exception) {
            Log::error('Gagal mencatat refund pesanan #'.$order->id.': '.$exception->getMessage());

            return back()->with('error', 'Pengembalian dana gagal dicatat. Silakan coba lagi.');
        }

        return back()->with('success', 'Pengembalian dana berhasil dicatat.');
    }

    public function markPaid(Order $order): RedirectResponse
    {
        try {
            DB::transaction(function () use ($order): void {
                $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

                if ($lockedOrder->payment_method !== 'cod') {
                    throw new \RuntimeException('Pembayaran hanya dapat dicatat untuk pesanan COD.');
                }

                if ($lockedOrder->status !== 'delivered') {
                    throw new \RuntimeException('Pembayaran COD hanya dapat dicatat setelah pesanan selesai diantar.');
                }

                if ($lockedOrder->payment_status === 'paid') {
                    throw new \RuntimeException('Pembayaran pesanan ini sudah tercatat lunas.');
                }

                $lockedOrder->update([
                    'payment_status' => 'paid',
                    'paid_at' => now(),
                ]);
            });

            return back()->with('success', 'Pembayaran COD berhasil dicatat sebagai lunas.');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Gagal mencatat pembayaran order #'.$order->id.': '.$e->getMessage());

            return back()->with('error', 'Gagal mencatat pembayaran pesanan.');
        }
    }
}

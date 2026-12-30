<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ServiceZone;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\DeliveryAvailability;
use App\Services\DeliveryFeeCalculator;
use App\Support\CourierCapacity;
use App\Support\ServiceAreaRadius;
use App\Support\ServiceZoneMatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    private const FIRST_PURCHASE_DISCOUNT_PERCENT = 20;

    public function index(Request $request, ServiceZoneMatcher $serviceZoneMatcher, CourierCapacity $courierCapacity): View|RedirectResponse
    {
        $cart = session('cart', []);

        if (empty($cart)) {
            return redirect()->route('user.cart.index')->with('error', 'Keranjang Anda kosong.');
        }

        $products = Product::with('category')->whereIn('id', array_keys($cart))->get();

        if ($products->count() !== count($cart)) {
            return redirect()->route('user.cart.index')->with('error', 'Ada produk di keranjang yang sudah tidak tersedia. Silakan periksa kembali keranjang Anda.');
        }

        $addresses = $request->user()->addresses()
            ->where('is_saved', true)
            ->with('serviceZone')
            ->orderByDesc('is_primary')
            ->latest()
            ->get();
        $addresses->each(function (Address $address) use ($serviceZoneMatcher): void {
            $address->setAttribute(
                'suggested_detected_area',
                $address->detected_area ?? $serviceZoneMatcher->matchAddressAreaName($address->full_address),
            );
            if (! $address->service_zone_id) {
                $address->setAttribute(
                    'suggested_service_zone',
                    $serviceZoneMatcher->matchAddressText($address->full_address),
                );
                $address->setAttribute(
                    'suggested_service_zone_id',
                    $address->suggested_service_zone?->id,
                );
            }
        });
        $bankTransfer = config('payments.bank_transfer');
        $bankTransferConfigured = filled($bankTransfer['bank_name'])
            && filled($bankTransfer['account_name'])
            && filled($bankTransfer['account_number']);
        $cartHasUnavailableItems = $products->contains(
            fn (Product $product) => ! $product->is_active
                || $cart[$product->id] < $product->minimumOrderQuantity()
                || $product->stock < $cart[$product->id]
        );
        $hasCompletedPurchase = $request->user()->orders()->where('status', 'delivered')->exists();
        $hasUncompletedOrder = $request->user()->orders()
            ->whereNotIn('status', ['cancelled', 'delivered'])
            ->exists();
        $firstPurchaseDiscountAvailable = ! $hasCompletedPurchase && ! $hasUncompletedOrder;
        $subtotal = $products->sum(
            fn (Product $product): int => $product->unitPriceForQuantity((int) $cart[$product->id]) * (int) $cart[$product->id],
        );
        $discountEligibleSubtotal = $products->sum(
            fn (Product $product): int => $product->pricingTierForQuantity((int) $cart[$product->id]) === 'wholesale'
                ? 0
                : $product->unitPriceForQuantity((int) $cart[$product->id]) * (int) $cart[$product->id],
        );
        $discountAmount = $firstPurchaseDiscountAvailable
            ? $this->calculateFirstPurchaseDiscount($discountEligibleSubtotal)
            : 0;
        $firstPurchaseDiscountPercent = self::FIRST_PURCHASE_DISCOUNT_PERCENT;
        $cartLoadPoints = $this->cartLoadPoints($cart, $products);
        $cartCapacityStatus = $courierCapacity->capacityStatus(
            $cartLoadPoints,
            (float) $courierCapacity->maximumCheckoutCapacity(),
        );

        return view('user.checkout.index', compact(
            'products',
            'cart',
            'addresses',
            'cartHasUnavailableItems',
            'subtotal',
            'discountEligibleSubtotal',
            'discountAmount',
            'firstPurchaseDiscountPercent',
            'firstPurchaseDiscountAvailable',
            'cartLoadPoints',
            'cartCapacityStatus',
            'hasCompletedPurchase',
            'hasUncompletedOrder',
            'bankTransfer',
            'bankTransferConfigured',
        ));
    }

    public function shippingQuote(Request $request, DeliveryFeeCalculator $deliveryFeeCalculator, DeliveryAvailability $deliveryAvailability, ServiceAreaRadius $serviceAreaRadius): JsonResponse
    {
        if ($deliveryAvailability->isOnHoliday()) {
            return response()->json(['message' => 'Pengiriman sedang libur. Pesanan baru sementara tidak dapat dibuat.'], 422);
        }

        $validated = $request->validate([
            'address_id' => [
                'required',
                $request->input('address_id') === 'new'
                    ? Rule::in(['new'])
                    : Rule::exists('addresses', 'id')
                        ->where('user_id', $request->user()->id)
                        ->where('is_saved', true),
            ],
            'latitude' => ['required_if:address_id,new', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['required_if:address_id,new', 'nullable', 'numeric', 'between:-180,180'],
        ]);
        $cart = $request->session()->get('cart', []);
        if ($cart === []) {
            return response()->json(['message' => 'Keranjang Anda kosong.'], 422);
        }

        if ($validated['address_id'] === 'new') {
            $latitude = (float) $validated['latitude'];
            $longitude = (float) $validated['longitude'];
        } else {
            $address = $request->user()->addresses()
                ->where('is_saved', true)
                ->findOrFail($validated['address_id']);
            if ($address->latitude === null || $address->longitude === null) {
                return response()->json([
                    'message' => 'Alamat ini belum memiliki titik peta. Pilih alamat lain atau gunakan alamat baru dan tentukan titiknya.',
                ], 422);
            }
            $latitude = (float) $address->latitude;
            $longitude = (float) $address->longitude;
        }

        if (! $serviceAreaRadius->contains($latitude, $longitude)) {
            return response()->json(['message' => $serviceAreaRadius->outsideServiceAreaMessage()], 422);
        }

        try {
            $products = Product::query()
                ->whereIn('id', array_keys($cart))
                ->get(['id', 'poin_muatan']);
            $loadPoints = $this->cartLoadPoints($cart, $products);

            return response()->json($deliveryFeeCalculator->quote(
                $loadPoints,
                $latitude,
                $longitude,
            ));
        } catch (\RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function store(Request $request, DeliveryFeeCalculator $deliveryFeeCalculator, DeliveryAvailability $deliveryAvailability, ServiceAreaRadius $serviceAreaRadius, ServiceZoneMatcher $serviceZoneMatcher): RedirectResponse
    {
        if ($deliveryAvailability->isOnHoliday()) {
            return back()->withInput()->with('error', 'Pengiriman sedang libur. Pesanan baru sementara tidak dapat dibuat.');
        }

        $isNewAddress = $request->input('address_id') === 'new';
        $validated = $request->validate([
            'address_id' => [
                'required',
                $isNewAddress
                    ? Rule::in(['new'])
                    : Rule::exists('addresses', 'id')
                        ->where('user_id', $request->user()->id)
                        ->where('is_saved', true),
            ],
            'label' => [$isNewAddress ? 'required' : 'nullable', 'string', 'max:100'],
            'full_address' => [$isNewAddress ? 'required' : 'nullable', 'string', 'max:1000'],
            'house_number' => [$isNewAddress ? 'required' : 'nullable', 'string', 'max:50'],
            'recipient_name' => [$isNewAddress ? 'required' : 'nullable', 'string', 'max:255'],
            'service_zone_id' => [
                $isNewAddress ? 'required' : 'nullable',
                'integer',
                Rule::exists('service_zones', 'id')->where('is_active', true),
            ],
            'detected_area' => [$isNewAddress ? 'nullable' : 'prohibited', 'string', 'max:100'],
            'latitude' => [$isNewAddress ? 'required' : 'nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => [$isNewAddress ? 'required' : 'nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'is_primary' => ['nullable', 'boolean'],
            'payment_method' => ['required', Rule::in(['cod', 'bank_transfer'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if ($validated['payment_method'] === 'bank_transfer' && ! $this->bankTransferConfigured()) {
            return back()->withInput()->with('error', 'Pembayaran transfer belum dikonfigurasi. Admin perlu mengisi rekening bank atau e-wallet tujuan.');
        }

        $cart = session('cart', []);

        if (empty($cart)) {
            return redirect()->route('user.cart.index')->with('error', 'Keranjang Anda kosong.');
        }

        $address = $isNewAddress
            ? null
            : $request->user()->addresses()->where('is_saved', true)->findOrFail($validated['address_id']);
        if ($address) {
            $validated['house_number'] = filled($validated['house_number'] ?? null)
                ? trim($validated['house_number'])
                : $address->house_number;
            $validated['recipient_name'] = filled($validated['recipient_name'] ?? null)
                ? trim($validated['recipient_name'])
                : $address->recipient_name;
        }
        $detectedArea = $isNewAddress
            ? $serviceZoneMatcher->matchAddressAreaName($validated['full_address'])
                ?? ($validated['detected_area'] ?? null)
            : ($address->detected_area ?? $serviceZoneMatcher->matchAddressAreaName($address->full_address));
        $missingAddressDetails = [];
        if (! filled($validated['house_number'] ?? null)) {
            $missingAddressDetails['house_number'] = 'Nomor rumah wajib diisi.';
        }
        if (! filled($validated['recipient_name'] ?? null)) {
            $missingAddressDetails['recipient_name'] = 'Nama penerima wajib diisi.';
        }
        if ($missingAddressDetails !== []) {
            return back()
                ->withErrors($missingAddressDetails)
                ->withInput();
        }
        $serviceZoneId = $isNewAddress
            ? $validated['service_zone_id']
            : ($address->service_zone_id ?? $serviceZoneMatcher->matchAddressText($address->full_address)?->id);

        if (! $serviceZoneId) {
            return back()
                ->withErrors(['address_id' => 'Wilayah belum terdeteksi otomatis. Perbarui titik alamat pada menu Alamat Saya.'])
                ->withInput();
        }
        if (! ServiceZone::query()->whereKey($serviceZoneId)->where('is_active', true)->exists()) {
            return back()
                ->withErrors(['address_id' => 'Wilayah alamat ini sedang tidak aktif. Perbarui alamat atau hubungi admin sebelum membuat pesanan.'])
                ->withInput();
        }

        $deliveryLatitude = $isNewAddress ? $validated['latitude'] ?? null : $address->latitude;
        $deliveryLongitude = $isNewAddress ? $validated['longitude'] ?? null : $address->longitude;
        if ($deliveryLatitude === null || $deliveryLongitude === null) {
            return back()
                ->withErrors(['address_id' => 'Titik peta alamat wajib tersedia untuk menghitung ongkos kirim.'])
                ->withInput();
        }

        if (! $serviceAreaRadius->contains((float) $deliveryLatitude, (float) $deliveryLongitude)) {
            return back()
                ->withErrors([
                    $isNewAddress ? 'latitude' : 'address_id' => $serviceAreaRadius->outsideServiceAreaMessage(),
                ])
                ->withInput();
        }

        try {
            $quoteProducts = Product::query()
                ->whereIn('id', array_keys($cart))
                ->get(['id', 'poin_muatan']);
            $loadPoints = $this->cartLoadPoints($cart, $quoteProducts);
            $deliveryQuote = $deliveryFeeCalculator->quote(
                $loadPoints,
                (float) $deliveryLatitude,
                (float) $deliveryLongitude,
            );
        } catch (\RuntimeException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        try {
            $order = DB::transaction(function () use ($request, $validated, $cart, $address, $isNewAddress, $serviceZoneId, $detectedArea, $deliveryQuote, $deliveryLatitude, $deliveryLongitude) {
                $customer = User::query()->lockForUpdate()->findOrFail($request->user()->id);

                if ($isNewAddress) {
                    if ($validated['is_primary'] ?? false) {
                        $customer->addresses()->update(['is_primary' => false]);
                    }

                    $orderAddress = $customer->addresses()->create([
                        'label' => $validated['label'] ?? null,
                        'full_address' => $validated['full_address'],
                        'detected_area' => $detectedArea,
                        'house_number' => $validated['house_number'],
                        'recipient_name' => $validated['recipient_name'],
                        'service_zone_id' => $serviceZoneId,
                        'latitude' => $validated['latitude'] ?? null,
                        'longitude' => $validated['longitude'] ?? null,
                        'is_primary' => (bool) ($validated['is_primary'] ?? false),
                        'is_saved' => true,
                    ]);
                } else {
                    $orderAddress = $request->user()->addresses()
                        ->where('is_saved', true)
                        ->whereKey($address->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if (! $orderAddress->service_zone_id) {
                        $orderAddress->service_zone_id = $serviceZoneId;
                    }
                    if (! $orderAddress->detected_area) {
                        $orderAddress->detected_area = $detectedArea;
                    }
                    $orderAddress->house_number = $validated['house_number'];
                    $orderAddress->recipient_name = $validated['recipient_name'];
                    $orderAddress->save();

                    if (
                        (float) $orderAddress->latitude !== (float) $deliveryLatitude
                        || (float) $orderAddress->longitude !== (float) $deliveryLongitude
                    ) {
                        throw new \RuntimeException('Alamat berubah saat checkout. Muat ulang checkout untuk menghitung ongkir kembali.');
                    }
                }

                $products = Product::with('category')->whereIn('id', array_keys($cart))->lockForUpdate()->get();

                if ($products->count() !== count($cart)) {
                    throw new \RuntimeException('Ada produk di keranjang yang sudah tidak tersedia. Silakan periksa kembali keranjang Anda.');
                }

                $subtotal = 0;
                $discountEligibleSubtotal = 0;
                foreach ($products as $product) {
                    $qty = $cart[$product->id];

                    if (! $product->is_active || $product->stock < $qty) {
                        throw new \RuntimeException("Stok {$product->name} tidak mencukupi.");
                    }
                    if ($qty < $product->minimumOrderQuantity()) {
                        throw new \RuntimeException("Minimal pemesanan {$product->minimumOrderQuantity()} {$product->unit} untuk {$product->name}.");
                    }

                    $unitPrice = $product->unitPriceForQuantity($qty);
                    $lineSubtotal = $unitPrice * $qty;
                    $subtotal += $lineSubtotal;
                    if ($product->pricingTierForQuantity($qty) !== 'wholesale') {
                        $discountEligibleSubtotal += $lineSubtotal;
                    }
                }

                $deliveryFee = $deliveryQuote['delivery_fee'];
                $discountAmount = $this->canUseFirstPurchaseDiscount($customer)
                    ? $this->calculateFirstPurchaseDiscount($discountEligibleSubtotal)
                    : 0;
                $serviceZone = ServiceZone::query()
                    ->whereKey($serviceZoneId)
                    ->lockForUpdate()
                    ->firstOrFail();
                if (! $serviceZone->is_active) {
                    throw new \RuntimeException('Wilayah alamat ini sedang tidak aktif. Perbarui alamat atau hubungi admin sebelum membuat pesanan.');
                }
                $orderedAt = now();
                $order = Order::create([
                    'user_id' => $request->user()->id,
                    'address_id' => $orderAddress->id,
                    'status' => $validated['payment_method'] === 'cod' ? 'confirmed' : 'pending',
                    'total_price' => $subtotal - $discountAmount + $deliveryFee,
                    'discount_amount' => $discountAmount,
                    'order_address_label' => $orderAddress->label,
                    'order_address_text' => $orderAddress->full_address,
                    'order_house_number' => $orderAddress->house_number,
                    'order_recipient_name' => $orderAddress->recipient_name,
                    'order_latitude' => $deliveryLatitude,
                    'order_longitude' => $deliveryLongitude,
                    'order_service_zone_id' => $serviceZone->id,
                    'order_service_zone_name' => $serviceZone->name,
                    'order_service_zone_area' => $detectedArea,
                    'delivery_fee' => $deliveryFee,
                    'payment_method' => $validated['payment_method'],
                    'payment_status' => 'unpaid',
                    'payment_deadline_at' => $validated['payment_method'] === 'bank_transfer'
                        ? $orderedAt->copy()->addHours((int) config('payments.bank_transfer.deadline_hours', 24))
                        : null,
                    'notes' => $validated['notes'] ?? null,
                    'ordered_at' => $orderedAt,
                ]);

                foreach ($products as $product) {
                    $qty = $cart[$product->id];

                    $orderItem = OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $product->id,
                        'quantity' => $qty,
                        'price_snapshot' => $product->unitPriceForQuantity($qty),
                    ]);

                    $stockBefore = $product->stock;
                    $stockAfter = $stockBefore - $qty;
                    $product->decrement('stock', $qty);
                    StockMovement::create([
                        'product_id' => $product->id,
                        'recorded_by' => $customer->id,
                        'movement_type' => 'sale',
                        'quantity' => -$qty,
                        'stock_before' => $stockBefore,
                        'stock_after' => $stockAfter,
                        'reference_type' => 'order_item',
                        'reference_id' => $orderItem->id,
                        'reference_label' => 'Pesanan #'.$order->id,
                        'notes' => 'Stok keluar saat checkout.',
                    ]);
                }

                $tripLoads = $deliveryQuote['trip_loads'] ?? [$loadPoints];
                $deliveries = $this->createSplitDeliveries($order, $tripLoads);
                if (count($deliveries) > 1) {
                    $order->update(['split_at' => now()]);
                }

                return $order;
            });

            session()->forget('cart');

            return redirect()->route('user.orders.index')->with('success', 'Pesanan berhasil dibuat.');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Checkout gagal: '.$e->getMessage());

            return back()->with('error', 'Terjadi kesalahan saat memproses pesanan. Silakan coba lagi.');
        }
    }

    private function bankTransferConfigured(): bool
    {
        $bankTransfer = config('payments.bank_transfer');

        return filled($bankTransfer['bank_name'])
            && filled($bankTransfer['account_name'])
            && filled($bankTransfer['account_number']);
    }

    private function cartLoadPoints(array $cart, $products): float
    {
        return (float) $products->sum(
            fn (Product $product): float => (int) ($cart[$product->id] ?? 0) * (float) $product->poin_muatan,
        );
    }

    /**
     * @param  array<int, float>  $tripLoads
     * @return array<int, Delivery>
     */
    private function createSplitDeliveries(Order $order, array $tripLoads): array
    {
        $orderItems = $order->items()->with('product')->orderBy('id')->get();
        $allocationsByTrip = array_fill(0, count($tripLoads), []);
        $remainingTripCapacity = $tripLoads;
        $tripIndex = 0;

        foreach ($orderItems as $orderItem) {
            $remainingQuantity = (int) $orderItem->quantity;

            while ($remainingQuantity > 0) {
                if (! isset($remainingTripCapacity[$tripIndex])) {
                    throw new \RuntimeException('Muatan pesanan tidak dapat dibagi sesuai kapasitas kendaraan.');
                }

                if ($remainingTripCapacity[$tripIndex] === 0) {
                    $tripIndex++;
                    continue;
                }

                $loadPoint = (float) ($orderItem->product->poin_muatan ?? 1);
                $availableQuantity = (int) floor($remainingTripCapacity[$tripIndex] / $loadPoint);
                if ($availableQuantity < 1) {
                    $tripIndex++;
                    continue;
                }

                $allocated = min($remainingQuantity, $availableQuantity);
                $allocationsByTrip[$tripIndex][$orderItem->id] = $allocated;
                $remainingTripCapacity[$tripIndex] -= $allocated * $loadPoint;
                $remainingQuantity -= $allocated;
            }
        }

        $deliveries = [];
        foreach ($allocationsByTrip as $shipmentIndex => $allocations) {
            $delivery = Delivery::create([
                'order_id' => $order->id,
                'shipment_number' => $shipmentIndex + 1,
                'status' => 'pending',
            ]);

            foreach ($allocations as $orderItemId => $quantity) {
                DeliveryItem::create([
                    'delivery_id' => $delivery->id,
                    'order_item_id' => $orderItemId,
                    'quantity' => $quantity,
                ]);
            }

            $deliveries[] = $delivery;
        }

        return $deliveries;
    }

    private function calculateFirstPurchaseDiscount(int $subtotal): int
    {
        return intdiv($subtotal * self::FIRST_PURCHASE_DISCOUNT_PERCENT, 100);
    }

    private function canUseFirstPurchaseDiscount(User $customer): bool
    {
        return ! $customer->orders()->where('status', 'delivered')->exists()
            && ! $customer->orders()->whereNotIn('status', ['cancelled', 'delivered'])
                ->exists();
    }
}

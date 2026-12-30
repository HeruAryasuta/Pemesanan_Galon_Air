@extends('layouts.admin')

@section('title', 'Pesanan #' . $order->id)

@section('content')
    @php($statusLabels = ['pending' => $order->payment_method === 'bank_transfer' ? 'Menunggu pembayaran/verifikasi' : 'Menunggu konfirmasi', 'confirmed' => 'Dikonfirmasi', 'processing' => 'Dalam pengantaran', 'delivered' => 'Selesai', 'cancelled' => 'Dibatalkan'])
    <a href="{{ route('admin.orders.index') }}" class="text-xs font-bold text-[#31569e] hover:underline">← Kembali ke pesanan</a>
    <div class="mb-6 mt-4 flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#4162a5]">Kelola pesanan</p>
            <h1 class="mt-1 text-2xl font-extrabold tracking-tight sm:text-3xl">Pesanan #{{ $order->id }}</h1>
            <p class="mt-1 text-sm text-slate-500">Dibuat {{ ($order->ordered_at ?? $order->created_at)->timezone(config('app.display_timezone'))->format('d M Y, H:i') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.orders.invoice', $order) }}" target="_blank" rel="noopener" class="inline-flex min-h-9 items-center rounded-lg border border-[#dce4f5] bg-white px-3 py-2 text-xs font-bold text-[#31569e] hover:bg-[#edf2ff]">Buka faktur</a>
            <span class="rounded-full bg-[#edf2ff] px-3 py-1.5 text-xs font-bold text-[#31569e]">{{ $statusLabels[$order->status] ?? $order->status }}</span>
        </div>
    </div>

    <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#e5ebf8] bg-[#f8faff] px-4 py-3">
        <div>
            <p class="text-[9px] font-bold uppercase tracking-wider text-slate-500">Muatan pesanan</p>
            <p class="mt-1 text-sm font-extrabold text-[#202a3b]">{{ number_format($orderLoad, 2, ',', '.') }} poin muatan</p>
        </div>
        <div class="text-right">
            <span class="rounded-full px-2.5 py-1 text-[10px] font-bold {{ $orderCapacityStatus['status'] === 'hijau' ? 'bg-emerald-50 text-emerald-700' : ($orderCapacityStatus['status'] === 'kuning' ? 'bg-amber-50 text-amber-800' : 'bg-rose-50 text-rose-700') }}">
                {{ ucfirst($orderCapacityStatus['status']) }} · {{ number_format($orderCapacityStatus['percentage'], 2, ',', '.') }}%
            </span>
            <p class="mt-1 text-[9px] text-slate-500">{{ $orderCapacityStatus['label'] }} · Kapasitas terbesar {{ number_format($orderCapacityStatus['capacity'], 0, ',', '.') }} poin.</p>
        </div>
    </div>

    <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div class="space-y-5">
            <section class="rounded-2xl border border-[#e8ecf6] bg-white p-4 shadow-sm sm:p-5">
                <h2 class="text-base font-bold">Rincian produk</h2>
                <div class="mt-4 divide-y divide-[#edf0f7]">
                    @foreach ($order->items as $item)
                        <div class="flex items-start justify-between gap-4 py-3 first:pt-0">
                            <div>
                                <p class="text-sm font-semibold">{{ $item->product->name }}</p>
                                <p class="mt-1 text-xs text-slate-500">{{ $item->quantity }} × Rp{{ number_format($item->price_snapshot, 0, ',', '.') }}</p>
                            </div>
                            <p class="shrink-0 text-sm font-bold">Rp{{ number_format($item->quantity * $item->price_snapshot, 0, ',', '.') }}</p>
                        </div>
                    @endforeach
                </div>
                <div class="mt-3 space-y-2 border-t border-[#edf0f7] pt-3 text-xs">
                    <div class="flex justify-between"><span class="text-slate-600">Subtotal produk</span><span>Rp{{ number_format($order->items->sum(fn ($item) => $item->quantity * $item->price_snapshot), 0, ',', '.') }}</span></div>
                    @if ($order->discount_amount > 0)
                        <div class="flex justify-between text-emerald-700"><span>Diskon pembelian pertama</span><span>−Rp{{ number_format($order->discount_amount, 0, ',', '.') }}</span></div>
                    @endif
                    <div class="flex justify-between"><span class="text-slate-600">Biaya pengantaran</span><span>Rp{{ number_format($order->delivery_fee, 0, ',', '.') }}</span></div>
                    <div class="flex justify-between border-t border-[#edf0f7] pt-3 text-sm font-extrabold text-[#09296d]"><span>Total pesanan</span><span>Rp{{ number_format($order->total_price, 0, ',', '.') }}</span></div>
                </div>
            </section>

            <section class="rounded-2xl border border-[#e8ecf6] bg-white p-4 shadow-sm sm:p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold">Bagian pengiriman</h2>
                        <p class="mt-1 text-[11px] leading-5 text-slate-500">Faktur dan pembayaran tetap satu untuk seluruh pesanan. Muatan setiap bagian dibagi berdasarkan kapasitas kendaraan yang dipilih.</p>
                    </div>
                    <span class="rounded-full bg-[#edf2ff] px-3 py-1 text-[10px] font-bold text-[#31569e]">{{ $order->deliveries->count() }} pengiriman</span>
                </div>
                @if ($order->deliveries->isNotEmpty())
                    <div class="mt-4 divide-y divide-[#edf0f7]">
                        @foreach ($order->deliveries as $delivery)
                            <div class="py-3 first:pt-0 last:pb-0">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-xs font-bold text-[#202a3b]">Bagian {{ $delivery->shipment_number }} · {{ number_format(app(\App\Support\CourierCapacity::class)->deliveryLoad($delivery), 2, ',', '.') }} poin muatan</p>
                                    <p class="text-[10px] font-semibold text-slate-500">{{ ['pending' => 'Menunggu rute', 'assigned' => 'Dijadwalkan', 'in_transit' => 'Dalam perjalanan', 'delivered' => 'Selesai', 'failed' => 'Dibatalkan'][$delivery->status] ?? $delivery->status }}{{ $delivery->courier ? ' · '.$delivery->courier->name : '' }}</p>
                                </div>
                                <ul class="mt-2 space-y-1">
                                    @foreach ($delivery->items as $deliveryItem)
                                        <li class="flex justify-between gap-3 text-[10px] text-slate-600">
                                            <span>{{ $deliveryItem->orderItem->product->name }}</span>
                                            <span class="font-semibold">{{ $deliveryItem->quantity }} {{ $deliveryItem->orderItem->product->unit }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                @endif
                @if ($canSplitDelivery)
                    <form method="POST" action="{{ route('admin.orders.split-delivery', $order) }}" class="mt-4 grid gap-3 border-t border-[#edf0f7] pt-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end" onsubmit="return confirm('Pecah pesanan ini menjadi beberapa pengiriman? Faktur, pembayaran, dan stok pesanan tidak berubah.');">
                        @csrf
                        <div>
                            <label for="split-capacity" class="mb-1.5 block text-[10px] font-semibold text-slate-600">Batas muatan tiap pengiriman</label>
                            <select id="split-capacity" name="capacity" required class="w-full rounded-lg border-[#dce4f5] text-xs focus:border-[#31569e] focus:ring-[#31569e]">
                                @foreach ($splitCapacityOptions as $capacityOption)
                                    @if ($orderLoad > $capacityOption)
                                        <option value="{{ $capacityOption }}" @selected(old('capacity') == $capacityOption)>{{ $capacityOption }} poin — sekitar {{ (int) ceil($orderLoad / $capacityOption) }} pengiriman minimum</option>
                                    @endif
                                @endforeach
                            </select>
                            @error('capacity')<p class="mt-1 text-[10px] text-rose-700">{{ $message }}</p>@enderror
                            <p class="mt-1 text-[9px] text-slate-500">Muatan saat ini: {{ number_format($orderLoad, 2, ',', '.') }} poin. Pilih kapasitas kendaraan aktif; sistem membagi jumlah tiap produk berdasarkan poin muatan tanpa mengubah total pesanan.</p>
                        </div>
                        <button class="min-h-9 rounded-lg bg-[#12377f] px-4 py-2 text-[10px] font-bold text-white hover:bg-[#09296d]">Pecah untuk pengiriman</button>
                    </form>
                @elseif ($order->split_at)
                    <p class="mt-4 border-t border-[#edf0f7] pt-3 text-[10px] text-slate-500">Pesanan dipecah {{ $order->split_at->timezone(config('app.display_timezone'))->format('d M Y, H:i') }}. Pembagian pengiriman sudah dikunci untuk menjaga riwayat operasional.</p>
                @endif
            </section>

            <section class="rounded-2xl border border-[#e8ecf6] bg-white p-4 shadow-sm sm:p-5">
                <h2 class="text-base font-bold">Pelanggan & pengantaran</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Pelanggan</p>
                        <p class="mt-1 text-sm font-semibold">{{ $order->user->name }}</p>
                        <p class="text-xs text-slate-500">{{ $order->user->email }}</p>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Alamat</p>
                        <p class="mt-1 text-xs font-semibold text-slate-700">{{ $order->delivery_address_label ?: 'Alamat pengantaran' }}</p>
                        <p class="mt-1 text-xs leading-5 text-slate-700">Penerima: {{ $order->delivery_recipient_name ?: 'Belum diisi' }} · Nomor rumah: {{ $order->delivery_house_number ?: 'Belum diisi' }}</p>
                        <p class="mt-1 text-xs leading-5 text-slate-700">{{ $order->delivery_address }}</p>
                        <p class="mt-1 text-[10px] font-semibold text-[#31569e]">{{ $order->delivery_service_zone_name ?: 'Wilayah belum dipilih' }}{{ $order->delivery_service_zone_area ? ' · '.$order->delivery_service_zone_area : '' }}</p>
                    </div>
                </div>
                @if ($order->notes)
                    <div class="mt-4 border-t border-[#edf0f7] pt-3">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Catatan pelanggan</p>
                        <p class="mt-1 whitespace-pre-line text-xs leading-5 text-slate-700">{{ $order->notes }}</p>
                    </div>
                @endif
                <div class="mt-4 border-t border-[#edf0f7] pt-3">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Kurir</p>
                    @if ($order->deliveries->contains(fn ($delivery) => $delivery->courier !== null))
                        @foreach ($order->deliveries->whereNotNull('courier_id') as $delivery)
                            <p class="mt-1 text-sm font-semibold">{{ $delivery->courier->name }} <span class="text-[10px] font-normal text-slate-500">· Bagian {{ $delivery->shipment_number }}</span></p>
                            <p class="text-xs text-slate-500">{{ $delivery->courier->phone }} · {{ $delivery->courier->vehicle_type }}</p>
                        @endforeach
                    @else
                        <p class="mt-1 text-xs text-slate-500">Kurir belum ditugaskan.</p>
                    @endif
                </div>
            </section>
        </div>

        <aside class="space-y-5">
            <section class="rounded-2xl border border-[#e8ecf6] bg-white p-4 shadow-sm sm:p-5">
                <h2 class="text-sm font-bold">Status pesanan</h2>
                @php($nextStatuses = ['processing' => ['delivered']][$order->status] ?? [])
                @if ($nextStatuses && ($order->payment_method !== 'bank_transfer' || $order->payment_status === 'paid'))
                    <form method="POST" action="{{ route('admin.orders.update', $order) }}" class="mt-4 space-y-3">
                        @csrf
                        @method('PUT')
                        <label for="order-status" class="block text-xs font-semibold text-slate-600">Status berikutnya</label>
                        <select id="order-status" name="status" required class="w-full rounded-lg border-[#dce4f5] text-sm focus:border-[#31569e] focus:ring-[#31569e]">
                            @foreach ($nextStatuses as $value)
                                <option value="{{ $value }}">{{ $statusLabels[$value] }}</option>
                            @endforeach
                        </select>
                        <button class="w-full rounded-lg bg-[#12377f] px-4 py-2.5 text-xs font-bold text-white hover:bg-[#09296d]">Simpan status</button>
                    </form>
                @elseif ($order->status === 'pending' && $order->payment_method === 'bank_transfer' && $order->payment_status !== 'paid')
                    <p class="mt-2 text-[10px] leading-5 text-slate-500">Pesanan transfer menunggu verifikasi pembayaran. Status akan dikonfirmasi otomatis setelah pembayaran disetujui.</p>
                @elseif ($order->status === 'confirmed')
                    <p class="mt-2 text-[10px] leading-5 text-slate-500">Pesanan telah dikonfirmasi otomatis. Status pengantaran diperbarui oleh kurir.</p>
                @elseif ($order->status === 'processing')
                    <p class="mt-2 text-[10px] leading-5 text-slate-500">Pesanan sedang diantar. Status selesai diperbarui setelah pengantaran ditandai selesai.</p>
                @else
                    <p class="mt-2 text-[10px] leading-5 text-slate-500">Pesanan baru COD dikonfirmasi otomatis saat checkout. Pesanan transfer dikonfirmasi setelah pembayaran diverifikasi.</p>
                @endif
                @if ($order->payment_method === 'bank_transfer' && $order->payment_status !== 'paid' && $order->status !== 'cancelled')
                    <p class="mt-2 text-[10px] leading-4 text-amber-700">Pesanan transfer hanya dapat diproses setelah pembayaran terverifikasi.</p>
                @endif
                @if (in_array($order->status, ['pending', 'confirmed'], true) && $order->deliveries->isNotEmpty() && $order->deliveries->every(fn ($delivery) => in_array($delivery->status, ['pending', 'assigned'], true) && $delivery->routeStop?->route?->status !== 'in_progress'))
                    <form method="POST" action="{{ route('admin.orders.cancel', $order) }}" class="mt-4 border-t border-[#edf0f7] pt-4" onsubmit="return confirm('Batalkan pesanan dan kembalikan stok?');">
                        @csrf
                        <label for="admin-cancellation-reason" class="block text-[10px] font-semibold text-slate-600">Alasan pembatalan</label>
                        <textarea id="admin-cancellation-reason" name="reason" rows="2" maxlength="500" required class="mt-1.5 w-full rounded-lg border-[#dce4f5] text-xs focus:border-[#31569e] focus:ring-[#31569e]" placeholder="Wajib diisi untuk audit">{{ old('reason') }}</textarea>
                        @error('reason')<p class="mt-1 text-[10px] text-rose-700">{{ $message }}</p>@enderror
                        @error('order')<p class="mt-1 text-[10px] text-rose-700">{{ $message }}</p>@enderror
                        <button class="mt-2 w-full rounded-lg border border-rose-200 px-4 py-2.5 text-xs font-bold text-rose-700 hover:bg-rose-50">Batalkan pesanan</button>
                    </form>
                @endif
            </section>

            <section class="rounded-2xl border border-[#e8ecf6] bg-white p-4 shadow-sm sm:p-5">
                <h2 class="text-sm font-bold">Pembayaran</h2>
                @php($paymentStatusLabels = ['unpaid' => 'Belum dibayar', 'pending_verification' => 'Menunggu verifikasi', 'rejected' => 'Ditolak', 'paid' => 'Lunas / terverifikasi', 'cancelled' => 'Pesanan dibatalkan'])
                <div class="mt-3 flex items-center justify-between gap-3 text-xs">
                    <span class="text-slate-600">Metode</span>
                    <span class="font-semibold">{{ $order->payment_method === 'cod' ? 'COD' : 'Transfer manual' }}</span>
                </div>
                <div class="mt-2 flex items-center justify-between gap-3 text-xs">
                    <span class="text-slate-600">Status</span>
                    <span class="font-bold {{ $order->payment_status === 'paid' ? 'text-emerald-700' : ($order->payment_status === 'rejected' ? 'text-rose-700' : 'text-amber-700') }}">{{ $paymentStatusLabels[$order->payment_status] ?? $order->payment_status }}</span>
                </div>
                @if ($order->payment_method === 'bank_transfer' && $order->payment_deadline_at)
                    <div class="mt-2 flex items-center justify-between gap-3 text-xs">
                        <span class="text-slate-600">Batas pembayaran</span>
                        <span class="text-right font-semibold">{{ $order->payment_deadline_at->timezone(config('app.display_timezone'))->format('d M Y, H:i') }}</span>
                    </div>
                @endif
                @if ($order->refund_status !== 'not_required')
                    <div class="mt-3 rounded-lg {{ $order->refund_status === 'pending' ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-800' }} p-3 text-[10px] leading-5">
                        <p class="font-bold">Refund: {{ $order->refund_status === 'pending' ? 'Menunggu diproses' : 'Sudah diproses' }}</p>
                        @if ($order->refund_reference)
                            <p>Referensi: {{ $order->refund_reference }}</p>
                        @endif
                        @if ($order->refund_note)
                            <p>Catatan: {{ $order->refund_note }}</p>
                        @endif
                    </div>
                @endif
                @if ($order->refund_status === 'pending')
                    <form method="POST" action="{{ route('admin.orders.refund', $order) }}" class="mt-4 space-y-3 border-t border-[#edf0f7] pt-4">
                        @csrf
                        <p class="text-[10px] leading-4 text-amber-800">Lakukan refund secara manual terlebih dahulu, lalu catat bukti atau nomor referensinya.</p>
                        <div>
                            <label for="refund-reference" class="mb-1.5 block text-[10px] font-semibold text-slate-700">Referensi refund</label>
                            <input id="refund-reference" name="reference" type="text" maxlength="255" required value="{{ old('reference') }}" class="w-full rounded-lg border-[#dce4f5] text-xs focus:border-[#31569e] focus:ring-[#31569e]" placeholder="Nomor transaksi / bukti transfer">
                            @error('reference')<p class="mt-1 text-[10px] text-rose-700">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="refund-note" class="mb-1.5 block text-[10px] font-semibold text-slate-700">Catatan <span class="font-normal">(opsional)</span></label>
                            <textarea id="refund-note" name="note" rows="2" maxlength="1000" class="w-full rounded-lg border-[#dce4f5] text-xs focus:border-[#31569e] focus:ring-[#31569e]">{{ old('note') }}</textarea>
                        </div>
                        <button class="w-full rounded-lg bg-emerald-700 px-4 py-2.5 text-xs font-bold text-white hover:bg-emerald-800">Catat refund selesai</button>
                    </form>
                @endif
                @if ($order->payment_method === 'bank_transfer')
                    @if ($order->payment_proof_path && $order->status !== 'cancelled')
                        <a href="{{ route('admin.orders.payment-proof.show', $order) }}" target="_blank" rel="noopener" class="mt-4 inline-flex min-h-9 w-full items-center justify-center rounded-lg border border-[#dce4f5] px-4 py-2 text-xs font-bold text-[#31569e] hover:bg-[#edf2ff]">Lihat bukti transfer</a>
                    @endif
                    @if ($order->payment_submitted_at)
                        <p class="mt-2 text-[10px] text-slate-500">Dikirim {{ $order->payment_submitted_at->timezone(config('app.display_timezone'))->format('d M Y, H:i') }}</p>
                    @endif
                    @if ($order->payment_review_note)
                        <p class="mt-3 rounded-lg {{ $order->payment_status === 'rejected' ? 'bg-rose-50 text-rose-800' : 'bg-emerald-50 text-emerald-800' }} p-3 text-[10px] leading-5"><span class="font-bold">Catatan review:</span> {{ $order->payment_review_note }}</p>
                    @endif
                    @if ($order->payment_status === 'pending_verification' && $order->payment_proof_path)
                        <form method="POST" action="{{ route('admin.orders.review-payment', $order) }}" class="mt-4 space-y-3 border-t border-[#edf0f7] pt-4">
                            @csrf
                            <div>
                                <label for="payment-review-note" class="mb-1.5 block text-[10px] font-semibold text-slate-700">Catatan untuk pelanggan <span class="font-normal text-slate-500">(wajib jika ditolak)</span></label>
                                <textarea id="payment-review-note" name="note" rows="3" maxlength="1000" class="w-full rounded-lg border-[#dce4f5] text-xs focus:border-[#31569e] focus:ring-[#31569e]" placeholder="Contoh: nominal transfer tidak sesuai, silakan unggah bukti yang jelas.">{{ old('note') }}</textarea>
                            </div>
                            @error('decision')<p class="text-[10px] text-rose-700">{{ $message }}</p>@enderror
                            @error('note')<p class="text-[10px] text-rose-700">{{ $message }}</p>@enderror
                            <div class="grid gap-2">
                                <button name="decision" value="approve" class="min-h-9 rounded-lg bg-emerald-700 px-3 py-2 text-[10px] font-bold text-white hover:bg-emerald-800">Terima dan verifikasi pembayaran</button>
                                <button name="decision" value="reject" class="min-h-9 rounded-lg border border-rose-200 px-3 py-2 text-[10px] font-bold text-rose-700 hover:bg-rose-50">Tolak bukti pembayaran</button>
                            </div>
                        </form>
                    @endif
                @endif
                @if ($order->payment_method === 'cod' && $order->payment_status !== 'paid')
                    @if ($order->status === 'delivered')
                        <form method="POST" action="{{ route('admin.orders.mark-paid', $order) }}" class="mt-4">
                            @csrf
                            <button class="w-full rounded-lg bg-emerald-700 px-4 py-2.5 text-xs font-bold text-white hover:bg-emerald-800">Catat pembayaran diterima</button>
                        </form>
                    @else
                        <p class="mt-3 rounded-lg bg-amber-50 p-3 text-[11px] leading-5 text-amber-800">Pembayaran COD dapat dicatat lunas setelah pesanan selesai diantar.</p>
                    @endif
                @endif
            </section>
        </aside>
    </div>
@endsection

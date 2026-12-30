<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Faktur {{ $order->invoice_number }} | Padmatirta Wisesa Depo</title>
    @vite(['resources/css/app.css'])
    <style>
        @media print {
            body { background: white !important; }
            .print-hidden { display: none !important; }
            .invoice-paper { max-width: none !important; border: 0 !important; box-shadow: none !important; }
        }
    </style>
</head>
<body class="min-h-screen bg-[#f7f8fc] px-4 py-8 font-sans text-[#172033] antialiased sm:px-6">
    @php
        $paymentStatusLabels = [
            'unpaid' => 'Belum dibayar',
            'pending_verification' => 'Menunggu verifikasi',
            'rejected' => 'Bukti pembayaran ditolak',
            'paid' => 'Lunas',
            'cancelled' => 'Dibatalkan',
        ];
        $refundStatusLabels = [
            'not_required' => 'Tidak ada refund',
            'pending' => 'Refund menunggu diproses',
            'refunded' => 'Refund sudah diproses',
        ];
    @endphp

    <div class="print-hidden mx-auto mb-4 flex max-w-4xl flex-wrap items-center justify-between gap-3">
        <a href="{{ auth()->user()->isAdmin() ? route('admin.orders.show', $order) : route('user.orders.show', $order) }}" class="text-xs font-bold text-[#31569e] hover:underline">← Kembali ke pesanan</a>
        <button type="button" onclick="window.print()" class="min-h-10 rounded-lg bg-[#12377f] px-4 py-2 text-xs font-bold text-white hover:bg-[#09296d]">Cetak / Simpan PDF</button>
    </div>

    <main class="invoice-paper mx-auto max-w-4xl rounded-2xl border border-[#e6ebf5] bg-white p-5 shadow-sm sm:p-9">
        <header class="flex flex-wrap items-start justify-between gap-5 border-b-2 border-[#12377f] pb-5">
            <div>
                <p class="text-xs font-extrabold uppercase tracking-[0.12em] text-[#12377f]">Padmatirta Wisesa Depo</p>
                <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-[#172033]">Faktur Pesanan</h1>
                <p class="mt-1 text-xs text-slate-500">Dokumen tagihan untuk pesanan pelanggan</p>
            </div>
            <div class="text-left sm:text-right">
                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Nomor faktur</p>
                <p class="mt-1 text-base font-extrabold text-[#12377f]">{{ $order->invoice_number }}</p>
                <p class="mt-2 text-xs text-slate-600">Tanggal: {{ ($order->ordered_at ?? $order->created_at)->timezone(config('app.display_timezone'))->format('d M Y') }}</p>
                <p class="mt-1 text-xs text-slate-600">Pesanan: #{{ $order->id }}</p>
            </div>
        </header>

        <section class="grid gap-5 border-b border-[#e6ebf5] py-5 sm:grid-cols-2">
            <div>
                <h2 class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Ditagihkan kepada</h2>
                <p class="mt-2 text-sm font-bold text-[#202a3b]">{{ $order->delivery_recipient_name ?: $order->user->name }}</p>
                <p class="mt-1 text-xs text-slate-600">{{ $order->user->email }}</p>
                <p class="mt-2 text-xs font-semibold text-slate-700">{{ $order->delivery_address_label ?: 'Alamat pengantaran' }}</p>
                <p class="mt-1 whitespace-pre-line text-xs leading-5 text-slate-600">{{ $order->delivery_address ?: $order->address?->full_address }}</p>
                @if ($order->delivery_house_number)
                    <p class="mt-1 text-xs text-slate-600">Nomor rumah: {{ $order->delivery_house_number }}</p>
                @endif
            </div>
            <div>
                <h2 class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Status pembayaran</h2>
                <p class="mt-2 text-sm font-bold {{ $order->payment_status === 'paid' && $order->status !== 'cancelled' ? 'text-emerald-700' : 'text-amber-700' }}">{{ $paymentStatusLabels[$order->payment_status] ?? $order->payment_status }}</p>
                <p class="mt-1 text-xs text-slate-600">Metode: {{ $order->payment_method === 'cod' ? 'COD' : 'Transfer bank/e-wallet' }}</p>
                @if ($order->paid_at)
                    <p class="mt-1 text-xs text-slate-600">Dibayar: {{ $order->paid_at->timezone(config('app.display_timezone'))->format('d M Y, H:i') }}</p>
                @endif
                @if ($order->status === 'cancelled')
                    <p class="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-800">Pesanan dibatalkan · {{ $refundStatusLabels[$order->refund_status] ?? $order->refund_status }}</p>
                @endif
            </div>
        </section>

        <section class="py-5">
            <h2 class="text-sm font-bold text-[#202a3b]">Rincian tagihan</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full min-w-[520px] text-left text-xs">
                    <thead class="border-y border-[#e6ebf5] bg-[#f8faff] text-[10px] font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th scope="col" class="px-3 py-3">Produk</th>
                            <th scope="col" class="px-3 py-3 text-right">Jumlah</th>
                            <th scope="col" class="px-3 py-3 text-right">Harga satuan</th>
                            <th scope="col" class="px-3 py-3 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#edf0f7]">
                        @foreach ($order->items as $item)
                            <tr>
                                <td class="px-3 py-3 font-semibold text-[#202a3b]">{{ $item->product->name }}</td>
                                <td class="px-3 py-3 text-right">{{ number_format($item->quantity, 0, ',', '.') }} {{ $item->product->unit }}</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right">Rp{{ number_format($item->price_snapshot, 0, ',', '.') }}</td>
                                <td class="whitespace-nowrap px-3 py-3 text-right font-semibold">Rp{{ number_format($item->quantity * $item->price_snapshot, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="ml-auto max-w-sm border-t border-[#e6ebf5] pt-4 text-xs">
            <div class="flex justify-between gap-4 py-1.5"><span class="text-slate-600">Subtotal produk</span><span class="font-semibold">Rp{{ number_format($order->items->sum(fn ($item) => $item->quantity * $item->price_snapshot), 0, ',', '.') }}</span></div>
            @if ($order->discount_amount > 0)
                <div class="flex justify-between gap-4 py-1.5 text-emerald-700"><span>Diskon</span><span class="font-semibold">−Rp{{ number_format($order->discount_amount, 0, ',', '.') }}</span></div>
            @endif
            <div class="flex justify-between gap-4 py-1.5"><span class="text-slate-600">Biaya pengantaran</span><span class="font-semibold">Rp{{ number_format($order->delivery_fee, 0, ',', '.') }}</span></div>
            <div class="mt-2 flex justify-between gap-4 border-t-2 border-[#12377f] pt-3 text-sm font-extrabold text-[#12377f]"><span>Total tagihan</span><span>Rp{{ number_format($order->total_price, 0, ',', '.') }}</span></div>
        </section>

        <footer class="mt-8 border-t border-dashed border-[#dce4f5] pt-4 text-[10px] leading-5 text-slate-500">
            <p>Faktur ini diterbitkan berdasarkan rincian pesanan pada sistem Padmatirta Wisesa Depo.</p>
            <p>Dokumen ini merupakan faktur pesanan dan bukan faktur pajak.</p>
        </footer>
    </main>
</body>
</html>

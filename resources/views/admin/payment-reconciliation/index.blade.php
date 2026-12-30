@extends('layouts.admin')

@section('title', 'Rekonsiliasi Pembayaran')

@section('content')
    @php
        $paymentStatusLabels = [
            'unpaid' => 'Belum dibayar',
            'pending_verification' => 'Menunggu verifikasi',
            'rejected' => 'Ditolak',
            'paid' => 'Lunas',
            'cancelled' => 'Dibatalkan',
        ];
        $refundStatusLabels = [
            'not_required' => '—',
            'pending' => 'Menunggu refund',
            'refunded' => 'Refund selesai',
        ];
    @endphp

    <div class="mb-6">
        <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#4162a5]">Keuangan</p>
        <h1 class="mt-1 text-2xl font-extrabold tracking-tight sm:text-3xl">Rekonsiliasi Pembayaran</h1>
        <p class="mt-1 text-sm text-slate-500">Bandingkan status pembayaran pesanan, nilai yang tercatat lunas, tagihan terbuka, dan refund.</p>
    </div>

    <div class="mb-5 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-xs leading-5 text-sky-900">
        Rekap ini menggunakan catatan internal aplikasi dan periode tanggal pesanan. Cocokkan pembayaran transfer dengan mutasi bank/e-wallet secara manual; laporan ini tidak membaca rekening eksternal.
    </div>

    <form method="GET" action="{{ route('admin.payment-reconciliation.index') }}" class="mb-5 grid gap-3 rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:grid-cols-2 xl:grid-cols-[1fr_1fr_1fr_1fr_auto] xl:items-end">
        <div>
            <label for="reconciliation-from" class="mb-1.5 block text-xs font-semibold text-slate-700">Dari tanggal</label>
            <input id="reconciliation-from" type="date" name="from" value="{{ $from->toDateString() }}" required class="w-full rounded-lg border-[#dce4f5] text-xs focus:border-[#31569e] focus:ring-[#31569e]">
        </div>
        <div>
            <label for="reconciliation-to" class="mb-1.5 block text-xs font-semibold text-slate-700">Sampai tanggal</label>
            <input id="reconciliation-to" type="date" name="to" value="{{ $to->toDateString() }}" required class="w-full rounded-lg border-[#dce4f5] text-xs focus:border-[#31569e] focus:ring-[#31569e]">
        </div>
        <div>
            <label for="reconciliation-method" class="mb-1.5 block text-xs font-semibold text-slate-700">Metode pembayaran</label>
            <select id="reconciliation-method" name="payment_method" class="w-full rounded-lg border-[#dce4f5] text-xs focus:border-[#31569e] focus:ring-[#31569e]">
                <option value="">Semua metode</option>
                @foreach ($paymentMethods as $value => $label)
                    <option value="{{ $value }}" @selected(request('payment_method') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="reconciliation-status" class="mb-1.5 block text-xs font-semibold text-slate-700">Status pembayaran</label>
            <select id="reconciliation-status" name="payment_status" class="w-full rounded-lg border-[#dce4f5] text-xs focus:border-[#31569e] focus:ring-[#31569e]">
                <option value="">Semua status</option>
                @foreach ($paymentStatuses as $value => $label)
                    <option value="{{ $value }}" @selected(request('payment_status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex gap-2">
            <button class="min-h-9 rounded-lg bg-[#12377f] px-4 text-xs font-bold text-white hover:bg-[#09296d]">Terapkan</button>
            <a href="{{ route('admin.payment-reconciliation.index') }}" class="inline-flex min-h-9 items-center rounded-lg border border-[#dce4f5] px-3 text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
        </div>
    </form>

    <p class="mb-3 text-xs text-slate-500">Periode pesanan {{ $from->format('d M Y') }} – {{ $to->format('d M Y') }}. Ringkasan tidak berubah saat filter status tabel digunakan.</p>
    <section class="mb-6 overflow-hidden rounded-xl border border-[#e6ebf5] bg-white shadow-sm" aria-labelledby="reconciliation-summary-title">
        <div class="border-b border-[#edf0f7] px-4 py-3 sm:px-5">
            <h2 id="reconciliation-summary-title" class="text-sm font-bold text-[#202a3b]">Ringkasan per metode pembayaran</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-left text-xs">
                <thead class="bg-[#eef3ff] text-[10px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th scope="col" class="px-4 py-3">Metode</th>
                        <th scope="col" class="px-4 py-3 text-right">Pembayaran tercatat lunas</th>
                        <th scope="col" class="px-4 py-3 text-right">Lunas, pesanan aktif</th>
                        <th scope="col" class="px-4 py-3 text-right">Tagihan terbuka</th>
                        <th scope="col" class="px-4 py-3 text-right">Refund menunggu</th>
                        <th scope="col" class="px-4 py-3 text-right">Refund selesai</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#edf0f7]">
                    @foreach ($summary as $row)
                        <tr>
                            <td class="px-4 py-3 font-semibold text-[#202a3b]">{{ $row['method'] }}</td>
                            <td class="px-4 py-3 text-right font-semibold">Rp{{ number_format($row['gross_received'], 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right text-emerald-700">Rp{{ number_format($row['active_paid'], 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right text-amber-700">Rp{{ number_format($row['outstanding'], 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right text-rose-700">Rp{{ number_format($row['refund_pending'], 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right text-slate-600">Rp{{ number_format($row['refunded'], 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="border-t border-[#edf0f7] px-4 py-3 text-[10px] leading-5 text-slate-500 sm:px-5">Pembayaran tercatat lunas mencakup pesanan yang sudah dibatalkan; nominal refund ditampilkan terpisah agar tidak dihitung sebagai tagihan aktif.</p>
    </section>

    <section class="overflow-hidden rounded-xl border border-[#e6ebf5] bg-white shadow-sm" aria-label="Daftar pesanan untuk rekonsiliasi">
        <div class="flex items-center justify-between gap-3 border-b border-[#edf0f7] px-4 py-3 sm:px-5">
            <h2 class="text-sm font-bold text-[#202a3b]">Rincian pesanan</h2>
            <span class="text-xs text-slate-500">{{ $orders->total() }} pesanan</span>
        </div>
        @if ($orders->isEmpty())
            <div class="px-5 py-10 text-center text-sm text-slate-500">Tidak ada pesanan untuk filter ini.</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[1050px] text-left text-xs">
                    <thead class="bg-[#f8faff] text-[10px] font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th scope="col" class="px-4 py-3">Faktur / tanggal</th>
                            <th scope="col" class="px-4 py-3">Pelanggan</th>
                            <th scope="col" class="px-4 py-3">Metode</th>
                            <th scope="col" class="px-4 py-3">Status pembayaran</th>
                            <th scope="col" class="px-4 py-3 text-right">Total</th>
                            <th scope="col" class="px-4 py-3">Tanggal lunas</th>
                            <th scope="col" class="px-4 py-3">Refund</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#edf0f7]">
                        @foreach ($orders as $order)
                            <tr>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <a href="{{ route('admin.orders.invoice', $order) }}" target="_blank" rel="noopener" class="font-bold text-[#31569e] hover:underline">{{ $order->invoice_number }}</a>
                                    <p class="mt-1 text-[10px] text-slate-500">{{ ($order->ordered_at ?? $order->created_at)->timezone(config('app.display_timezone'))->format('d M Y, H:i') }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-[#202a3b]">{{ $order->user->name }}</p>
                                    <p class="mt-1 text-[10px] text-slate-500">Pesanan #{{ $order->id }}</p>
                                </td>
                                <td class="px-4 py-3 text-slate-600">{{ $paymentMethods[$order->payment_method] ?? $order->payment_method }}</td>
                                <td class="px-4 py-3">
                                    <span class="font-semibold {{ $order->payment_status === 'paid' ? 'text-emerald-700' : (in_array($order->payment_status, ['rejected', 'cancelled'], true) ? 'text-rose-700' : 'text-amber-700') }}">{{ $paymentStatusLabels[$order->payment_status] ?? $order->payment_status }}</span>
                                    <p class="mt-1 text-[10px] text-slate-500">Pesanan: {{ $order->status }}</p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-bold text-[#202a3b]">Rp{{ number_format($order->total_price, 0, ',', '.') }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $order->paid_at?->timezone(config('app.display_timezone'))->format('d M Y, H:i') ?? '—' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $refundStatusLabels[$order->refund_status] ?? $order->refund_status }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-[#edf0f7] px-4 py-3 sm:px-5">{{ $orders->links() }}</div>
        @endif
    </section>
@endsection

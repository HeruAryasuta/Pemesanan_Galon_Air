<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PaymentReconciliationController extends Controller
{
    private const PAYMENT_METHODS = [
        'cod' => 'COD',
        'bank_transfer' => 'Transfer bank/e-wallet',
    ];

    private const PAYMENT_STATUSES = [
        'unpaid' => 'Belum dibayar',
        'pending_verification' => 'Menunggu verifikasi',
        'rejected' => 'Ditolak',
        'paid' => 'Lunas',
        'cancelled' => 'Dibatalkan',
    ];

    public function index(Request $request): View
    {
        $validated = $request->validate([
            'from' => ['nullable', 'required_with:to', 'date'],
            'to' => ['nullable', 'required_with:from', 'date', 'after_or_equal:from'],
            'payment_method' => ['nullable', Rule::in(array_keys(self::PAYMENT_METHODS))],
            'payment_status' => ['nullable', Rule::in(array_keys(self::PAYMENT_STATUSES))],
        ]);

        $timezone = config('app.display_timezone');
        $today = CarbonImmutable::now($timezone);
        $from = isset($validated['from'])
            ? CarbonImmutable::parse($validated['from'], $timezone)->startOfDay()
            : $today->startOfMonth();
        $to = isset($validated['to'])
            ? CarbonImmutable::parse($validated['to'], $timezone)->endOfDay()
            : $today->endOfMonth();

        $ordersInPeriod = Order::query()
            ->whereBetween(DB::raw('COALESCE(ordered_at, created_at)'), [$from->utc(), $to->utc()]);
        $summaryRows = (clone $ordersInPeriod)
            ->when(
                $validated['payment_method'] ?? null,
                fn (Builder $query, string $method) => $query->where('payment_method', $method),
            )
            ->select('payment_method')
            ->selectRaw("SUM(CASE WHEN payment_status = 'paid' THEN total_price ELSE 0 END) AS gross_received")
            ->selectRaw("SUM(CASE WHEN status != 'cancelled' AND payment_status = 'paid' THEN total_price ELSE 0 END) AS active_paid")
            ->selectRaw("SUM(CASE WHEN status != 'cancelled' AND payment_status IN ('unpaid', 'pending_verification', 'rejected') THEN total_price ELSE 0 END) AS outstanding")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' AND refund_status = 'pending' THEN total_price ELSE 0 END) AS refund_pending")
            ->selectRaw("SUM(CASE WHEN status = 'cancelled' AND refund_status = 'refunded' THEN total_price ELSE 0 END) AS refunded")
            ->groupBy('payment_method')
            ->get()
            ->keyBy('payment_method');

        $summary = collect(self::PAYMENT_METHODS)
            ->map(function (string $label, string $method) use ($summaryRows): array {
                $row = $summaryRows->get($method);

                return [
                    'method' => $label,
                    'gross_received' => (int) ($row?->gross_received ?? 0),
                    'active_paid' => (int) ($row?->active_paid ?? 0),
                    'outstanding' => (int) ($row?->outstanding ?? 0),
                    'refund_pending' => (int) ($row?->refund_pending ?? 0),
                    'refunded' => (int) ($row?->refunded ?? 0),
                ];
            });

        $orders = (clone $ordersInPeriod)
            ->with('user')
            ->when(
                $validated['payment_method'] ?? null,
                fn (Builder $query, string $method) => $query->where('payment_method', $method),
            )
            ->when(
                $validated['payment_status'] ?? null,
                fn (Builder $query, string $status) => $query->where('payment_status', $status),
            )
            ->orderByDesc(DB::raw('COALESCE(ordered_at, created_at)'))
            ->paginate(30)
            ->withQueryString();

        return view('admin.payment-reconciliation.index', [
            'orders' => $orders,
            'summary' => $summary,
            'from' => $from,
            'to' => $to,
            'paymentMethods' => self::PAYMENT_METHODS,
            'paymentStatuses' => self::PAYMENT_STATUSES,
        ]);
    }
}

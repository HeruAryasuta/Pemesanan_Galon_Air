<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderInvoiceController extends Controller
{
    public function show(Request $request, Order $order): View
    {
        abort_unless(
            $request->user()->isAdmin() || $order->user_id === $request->user()->id,
            403,
        );

        $order->load(['user', 'items.product', 'address']);

        return view('invoices.show', compact('order'));
    }
}

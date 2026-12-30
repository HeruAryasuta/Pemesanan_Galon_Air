<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DeliveryAvailability;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DeliveryAvailabilityController extends Controller
{
    public function update(Request $request, DeliveryAvailability $deliveryAvailability): RedirectResponse
    {
        $validated = $request->validate([
            'delivery_holiday' => ['required', 'boolean'],
        ]);
        $isOnHoliday = (bool) $validated['delivery_holiday'];
        $deliveryAvailability->setHoliday($isOnHoliday);

        return back()->with(
            'success',
            $isOnHoliday
                ? 'Libur pengiriman diaktifkan. Pesanan baru sementara tidak dapat dibuat.'
                : 'Pengiriman kembali dibuka. Pelanggan dapat membuat pesanan baru.',
        );
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceZone;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $customers = User::query()
            ->where('role', 'customer')
            ->withCount('orders')
            ->with(['addresses' => fn ($query) => $query
                ->with('serviceZone')
                ->where('is_saved', true)
                ->orderByDesc('is_primary')
                ->latest()])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = '%'.$request->string('search').'%';

                $query->where(function ($customerQuery) use ($search): void {
                    $customerQuery
                        ->where('name', 'like', $search)
                        ->orWhere('email', 'like', $search)
                        ->orWhere('phone', 'like', $search);
                });
            })
            ->when($request->filled('service_zone_id'), function ($query) use ($request): void {
                $query->whereHas('addresses', fn ($addressQuery) => $addressQuery
                    ->where('is_saved', true)
                    ->where('service_zone_id', (int) $request->input('service_zone_id')));
            })
            ->latest()
            ->paginate(15);

        $serviceZones = ServiceZone::query()->where('is_active', true)->orderBy('region_label')->get();

        return view('admin.customers.index', compact('customers', 'serviceZones'));
    }

    public function show(User $customer): View
    {
        abort_if($customer->role !== 'customer', 404);

        $customer->loadCount('orders')->load([
            'addresses' => fn ($query) => $query
                ->with('serviceZone')
                ->where('is_saved', true)
                ->orderByDesc('is_primary')
                ->latest(),
            'orders' => fn ($query) => $query->with('address')->latest()->take(10),
        ]);

        return view('admin.customers.show', compact('customer'));
    }
}

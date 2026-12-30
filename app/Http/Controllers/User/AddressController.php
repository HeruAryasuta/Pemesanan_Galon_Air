<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Support\ServiceAreaRadius;
use App\Support\ServiceZoneMatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AddressController extends Controller
{
    public function index(Request $request, ServiceZoneMatcher $serviceZoneMatcher): View
    {
        $addresses = $request->user()->addresses()->where('is_saved', true)->with('serviceZone')->get();
        $addresses->each(function (Address $address) use ($serviceZoneMatcher): void {
            $zone = $address->serviceZone ?? $serviceZoneMatcher->matchAddressText($address->full_address);
            $address->setAttribute('detected_zone', $zone);
            $address->setAttribute(
                'detected_area_label',
                $address->detected_area ?? $serviceZoneMatcher->matchAddressAreaName($address->full_address),
            );
        });
        return view('user.addresses.index', compact('addresses'));
    }

    public function store(Request $request, ServiceAreaRadius $serviceAreaRadius, ServiceZoneMatcher $serviceZoneMatcher): RedirectResponse
    {
        $validated = $this->validated($request, $serviceAreaRadius, $serviceZoneMatcher);

        try {
            if ($validated['is_primary'] ?? false) {
                $request->user()->addresses()->update(['is_primary' => false]);
            }

            $request->user()->addresses()->create($validated);

            return back()->with('success', 'Alamat berhasil ditambahkan.');
        } catch (\Throwable $e) {
            Log::error('Gagal tambah alamat: '.$e->getMessage());

            return back()->withInput()->with('error', 'Gagal menyimpan alamat.');
        }
    }

    public function update(Request $request, Address $address, ServiceAreaRadius $serviceAreaRadius, ServiceZoneMatcher $serviceZoneMatcher): RedirectResponse
    {
        abort_if($address->user_id !== $request->user()->id, 403);

        $validated = $this->validated($request, $serviceAreaRadius, $serviceZoneMatcher);

        try {
            if ($validated['is_primary'] ?? false) {
                $request->user()->addresses()->where('id', '!=', $address->id)->update(['is_primary' => false]);
            }

            $address->update($validated);

            return back()->with('success', 'Alamat berhasil diperbarui.');
        } catch (\Throwable $e) {
            Log::error('Gagal update alamat #'.$address->id.': '.$e->getMessage());

            return back()->withInput()->with('error', 'Gagal memperbarui alamat.');
        }
    }

    public function destroy(Request $request, Address $address): RedirectResponse
    {
        abort_if($address->user_id !== $request->user()->id, 403);

        try {
            if ($address->orders()->exists()) {
                return back()->with('error', 'Alamat tidak bisa dihapus karena sudah dipakai di riwayat pesanan.');
            }

            $address->delete();

            return back()->with('success', 'Alamat berhasil dihapus.');
        } catch (\Throwable $e) {
            Log::error('Gagal hapus alamat #'.$address->id.': '.$e->getMessage());

            return back()->with('error', 'Gagal menghapus alamat.');
        }
    }

    private function validated(Request $request, ServiceAreaRadius $serviceAreaRadius, ServiceZoneMatcher $serviceZoneMatcher): array
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'full_address' => ['required', 'string', 'max:1000'],
            'house_number' => ['required', 'string', 'max:50'],
            'recipient_name' => ['required', 'string', 'max:255'],
            'service_zone_id' => ['required', Rule::exists('service_zones', 'id')->where('is_active', true)],
            'detected_area' => ['nullable', 'string', 'max:100'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'is_primary' => ['boolean'],
        ]);
        $validated['detected_area'] = $serviceZoneMatcher->matchAddressAreaName($validated['full_address'])
            ?? ($validated['detected_area'] ?? null);

        if (
            filled($validated['latitude'] ?? null)
            && filled($validated['longitude'] ?? null)
            && ! $serviceAreaRadius->contains((float) $validated['latitude'], (float) $validated['longitude'])
        ) {
            throw ValidationException::withMessages([
                'latitude' => $serviceAreaRadius->outsideServiceAreaMessage(),
            ]);
        }

        return $validated;
    }
}

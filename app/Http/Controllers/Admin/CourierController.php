<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Courier;
use App\Models\ServiceZone;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\CourierCapacity;
use App\Support\CourierUsernameGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CourierController extends Controller
{
    public function index(): View
    {
        $couriers = Courier::with(['user', 'serviceZone', 'vehicle'])->latest()->paginate(15);
        $serviceZones = ServiceZone::query()->where('is_active', true)->withCount('couriers')->orderBy('id')->get();

        return view('admin.couriers.index', compact('couriers', 'serviceZones'));
    }

    public function create(): View
    {
        $serviceZones = ServiceZone::query()->where('is_active', true)->withCount('couriers')->orderBy('id')->get();
        $vehicles = Vehicle::query()->where('is_active', true)->whereDoesntHave('courier')->orderBy('code')->get();

        return view('admin.couriers.create', compact('serviceZones', 'vehicles'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);

        try {
            $username = DB::transaction(function () use ($validated): string {
                $this->assertServiceZoneSlot((int) $validated['service_zone_id']);
                $vehicle = $this->lockAvailableVehicle((int) $validated['vehicle_id']);
                $courier = Courier::create([
                    'name' => $validated['name'],
                    'phone' => $validated['phone'],
                    'nik' => $validated['nik'],
                    'vehicle_type' => $vehicle->vehicle_type,
                    'vehicle_id' => $vehicle->id,
                    'service_zone_id' => $validated['service_zone_id'],
                    'is_available' => $validated['is_available'] ?? false,
                ]);
                $username = app(CourierUsernameGenerator::class)->generate($courier);
                $account = User::create([
                    'name' => $validated['name'],
                    'username' => $username,
                    'email' => $validated['email'],
                    'phone' => $validated['phone'],
                    'password' => Hash::make($validated['password']),
                    'role' => 'courier',
                ]);
                $courier->user()->associate($account);
                $courier->save();

                return $username;
            });

            return redirect()->route('admin.couriers.index')->with('success', "Kurir berhasil ditambahkan. Username login: {$username}");
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Gagal tambah kurir: '.$e->getMessage());

            return back()->withInput()->with('error', 'Gagal menyimpan data kurir.');
        }
    }

    public function edit(Courier $courier): View
    {
        $courier->load(['user', 'vehicle']);
        $serviceZones = ServiceZone::query()->where('is_active', true)->withCount('couriers')->orderBy('id')->get();
        $vehicles = Vehicle::query()
            ->where('is_active', true)
            ->where(function ($query) use ($courier): void {
                $query->whereDoesntHave('courier')
                    ->orWhereHas('courier', fn ($couriers) => $couriers->whereKey($courier->id));
            })
            ->orderBy('code')
            ->get();

        return view('admin.couriers.edit', compact('courier', 'serviceZones', 'vehicles'));
    }

    public function update(Request $request, Courier $courier): RedirectResponse
    {
        $validated = $this->validated($request, $courier);

        try {
            $username = DB::transaction(function () use ($courier, $validated): ?string {
                $lockedCourier = Courier::query()->whereKey($courier->id)->lockForUpdate()->firstOrFail();
                $vehicle = $this->lockAvailableVehicle((int) $validated['vehicle_id'], $lockedCourier->id);
                $hasActiveDeliveries = $lockedCourier->deliveries()->whereIn('status', ['assigned', 'in_transit'])->exists();
                if (
                    $lockedCourier->service_zone_id !== (int) $validated['service_zone_id']
                    && $hasActiveDeliveries
                ) {
                    throw new \RuntimeException('Wilayah kurir tidak dapat diubah selama masih ada pengantaran aktif.');
                }
                if ($lockedCourier->vehicle_id !== $vehicle->id && $hasActiveDeliveries) {
                    throw new \RuntimeException('Kendaraan kurir tidak dapat diubah selama masih ada pengantaran aktif.');
                }

                $capacity = app(CourierCapacity::class);
                $activeLoad = $capacity->activeLoad($lockedCourier);
                if ($activeLoad > $vehicle->capacity) {
                    throw new \RuntimeException('Kapasitas kendaraan baru tidak mencukupi muatan pengantaran aktif.');
                }

                $this->assertServiceZoneSlot((int) $validated['service_zone_id'], $lockedCourier->id);
                $account = $lockedCourier->user;

                if (! $account) {
                    $username = app(CourierUsernameGenerator::class)->generate($lockedCourier);
                    $account = User::create([
                        'name' => $validated['name'],
                        'username' => $username,
                        'email' => $validated['email'],
                        'phone' => $validated['phone'],
                        'password' => Hash::make($validated['password']),
                        'role' => 'courier',
                    ]);
                    $lockedCourier->user()->associate($account);
                } else {
                    $username = $account->username ?: app(CourierUsernameGenerator::class)->generate($lockedCourier);
                    $account->update([
                        'name' => $validated['name'],
                        'username' => $username,
                        'email' => $validated['email'],
                        'phone' => $validated['phone'],
                        ...(! empty($validated['password']) ? ['password' => Hash::make($validated['password'])] : []),
                    ]);
                }

                $lockedCourier->update([
                    'name' => $validated['name'],
                    'phone' => $validated['phone'],
                    'nik' => $validated['nik'],
                    'vehicle_type' => $vehicle->vehicle_type,
                    'vehicle_id' => $vehicle->id,
                    'service_zone_id' => $validated['service_zone_id'],
                    'is_available' => $validated['is_available'] ?? false,
                ]);

                return $username;
            });

            $message = $username
                ? "Data kurir diperbarui. Username login: {$username}"
                : 'Data kurir diperbarui.';

            return redirect()->route('admin.couriers.index')->with('success', $message);
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Gagal update kurir #'.$courier->id.': '.$e->getMessage());

            return back()->withInput()->with('error', 'Gagal memperbarui data kurir.');
        }
    }

    public function destroy(Courier $courier): RedirectResponse
    {
        try {
            if ($courier->deliveries()->exists()) {
                return back()->with('error', 'Kurir tidak bisa dihapus karena memiliki riwayat pengantaran.');
            }

            DB::transaction(function () use ($courier): void {
                $account = $courier->user;
                $courier->delete();
                $account?->delete();
            });

            return back()->with('success', 'Kurir berhasil dihapus.');
        } catch (\Throwable $e) {
            Log::error('Gagal hapus kurir #'.$courier->id.': '.$e->getMessage());

            return back()->with('error', 'Gagal menghapus kurir.');
        }
    }

    public function addServiceZoneSlot(ServiceZone $serviceZone): RedirectResponse
    {
        try {
            DB::transaction(function () use ($serviceZone): void {
                $zone = ServiceZone::query()->where('is_active', true)->whereKey($serviceZone->id)->lockForUpdate()->firstOrFail();
                if ($zone->slot_count >= 100) {
                    throw new \RuntimeException('Batas slot wilayah sudah mencapai 100.');
                }

                $zone->increment('slot_count');
            });
        } catch (\RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', "Slot {$serviceZone->name} berhasil ditambahkan.");
    }

    private function validated(Request $request, ?Courier $courier = null): array
    {
        $hasAccount = $courier?->user_id !== null;

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'nik' => ['required', 'regex:/\A[0-9]{16}\z/'],
            'vehicle_id' => ['required', 'integer', Rule::exists('vehicles', 'id')->where('is_active', true)],
            'service_zone_id' => ['required', 'integer', Rule::exists('service_zones', 'id')->where('is_active', true)],
            'is_available' => ['boolean'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($courier?->user_id)],
            'password' => [$hasAccount ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
        ], [
            'nik.regex' => 'NIK harus terdiri dari tepat 16 digit angka.',
            'vehicle_id.exists' => 'Pilih kendaraan armada yang tersedia.',
        ]);
    }

    private function assertServiceZoneSlot(int $serviceZoneId, ?int $exceptCourierId = null): void
    {
        $zone = ServiceZone::query()->where('is_active', true)->whereKey($serviceZoneId)->lockForUpdate()->firstOrFail();
        $assignedCount = Courier::query()
            ->where('service_zone_id', $zone->id)
            ->when($exceptCourierId, fn ($query) => $query->where('id', '!=', $exceptCourierId))
            ->count();

        if ($assignedCount >= $zone->slot_count) {
            throw new \RuntimeException('Slot wilayah sudah penuh. Tambahkan slot wilayah terlebih dahulu atau pilih wilayah lain.');
        }
    }

    private function lockAvailableVehicle(int $vehicleId, ?int $exceptCourierId = null): Vehicle
    {
        $vehicle = Vehicle::query()
            ->whereKey($vehicleId)
            ->where('is_active', true)
            ->lockForUpdate()
            ->first();

        if (! $vehicle) {
            throw new \RuntimeException('Kendaraan tidak aktif atau tidak ditemukan.');
        }

        if (Courier::query()->where('vehicle_id', $vehicle->id)->when($exceptCourierId, fn ($query) => $query->where('id', '!=', $exceptCourierId))->exists()) {
            throw new \RuntimeException('Kendaraan tersebut sudah ditetapkan kepada kurir lain.');
        }

        return $vehicle;
    }
}

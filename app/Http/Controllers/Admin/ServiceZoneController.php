<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\ServiceZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ServiceZoneController extends Controller
{
    public function index(Request $request): View
    {
        return $this->page($request, null);
    }

    public function store(Request $request): RedirectResponse
    {
        ServiceZone::create($this->validated($request));

        return redirect()->route('admin.service-zones.index')
            ->with('success', 'Wilayah berhasil ditambahkan.');
    }

    public function edit(Request $request, ServiceZone $serviceZone): View
    {
        return $this->page($request, $serviceZone);
    }

    public function update(Request $request, ServiceZone $serviceZone): RedirectResponse
    {
        $validated = $this->validated($request, $serviceZone);

        $updated = DB::transaction(function () use ($serviceZone, $validated): bool {
            $lockedZone = ServiceZone::query()
                ->whereKey($serviceZone->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedZone->is_active && ! $validated['is_active']) {
                if ($lockedZone->couriers()->exists()) {
                    return false;
                }

                if (Order::query()
                    ->whereNotIn('status', ['cancelled', 'delivered'])
                    ->where(fn ($query) => $query
                        ->where('order_service_zone_id', $lockedZone->id)
                        ->orWhereHas('address', fn ($addresses) => $addresses->where('service_zone_id', $lockedZone->id)))
                    ->exists()) {
                    return false;
                }
            }

            $lockedZone->update($validated);

            return true;
        });

        if (! $updated) {
            return back()->withInput()->with(
                'error',
                'Wilayah tidak dapat dinonaktifkan karena masih memiliki kurir atau pesanan yang belum selesai. Pindahkan kurir atau selesaikan pesanan terlebih dahulu.'
            );
        }

        return redirect()->route('admin.service-zones.index')
            ->with('success', 'Data wilayah berhasil diperbarui.');
    }

    private function page(Request $request, ?ServiceZone $editingZone): View
    {
        $showInactive = $request->boolean('include_inactive') || ($editingZone !== null && ! $editingZone->is_active);
        $serviceZones = ServiceZone::query()
            ->withCount(['couriers', 'addresses'])
            ->when(! $showInactive, fn ($query) => $query->where('is_active', true))
            ->orderBy('code')
            ->paginate(20)
            ->withQueryString();
        $districtGroups = config('service_zones.district_groups', []);

        if ($editingZone) {
            $knownDistricts = collect($districtGroups)
                ->flatMap(fn (array $group): array => $group['districts'])
                ->all();
            $storedDistricts = preg_split('/\s*\/\s*/u', $editingZone->area_description) ?: [];
            $customDistricts = collect($storedDistricts)
                ->map(fn (string $area): string => trim($area))
                ->filter(fn (string $area): bool => $area !== '' && ! in_array($area, $knownDistricts, true))
                ->values()
                ->all();

            if ($customDistricts !== []) {
                $districtGroups[] = [
                    'label' => 'Area tersimpan di luar daftar kecamatan',
                    'districts' => $customDistricts,
                ];
            }
        }

        return view('admin.service-zones.index', compact('serviceZones', 'editingZone', 'showInactive', 'districtGroups'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?ServiceZone $serviceZone = null): array
    {
        $districtGroups = config('service_zones.district_groups', []);
        $availableDistricts = collect($districtGroups)
            ->flatMap(fn (array $group): array => $group['districts'])
            ->merge(preg_split('/\s*\/\s*/u', $serviceZone?->area_description ?? '') ?: [])
            ->unique()
            ->values()
            ->all();
        $selectedDistricts = $request->input('service_areas');
        $areaDescription = trim((string) $request->input('area_description'));
        $regionLabel = $serviceZone?->region_label;
        if (is_array($selectedDistricts)) {
            $selectedDistricts = collect($selectedDistricts)
                ->filter(fn ($area): bool => is_string($area))
                ->map(fn (string $area): string => trim($area))
                ->filter()
                ->unique()
                ->values();
            $areaDescription = $selectedDistricts->implode(' / ');
            $matchingGroups = collect($districtGroups)
                ->filter(fn (array $group): bool => $selectedDistricts->intersect($group['districts'])->isNotEmpty())
                ->values();

            if ($matchingGroups->count() === 1) {
                $regionLabel = trim((string) Str::after($matchingGroups->first()['label'], '—'));
            } elseif ($matchingGroups->count() > 1) {
                $regionLabel = 'Wilayah gabungan';
            }
        }

        $code = strtoupper(trim((string) $request->input('code')));
        $name = $serviceZone?->code === $code
            ? $serviceZone->name
            : (preg_match('/^WIL-(\d+)$/', $code, $matches) === 1 ? 'Wilayah '.$matches[1] : $code);

        $request->merge([
            'code' => $code,
            'name' => $name,
            'area_description' => $areaDescription,
            'region_label' => $regionLabel,
            'area_aliases' => $serviceZone?->area_aliases,
        ]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/', Rule::unique('service_zones', 'code')->ignore($serviceZone)],
            'name' => ['required', 'string', 'max:100'],
            'area_description' => ['required', 'string', 'max:255'],
            'service_areas' => ['sometimes', 'array', 'min:1'],
            'service_areas.*' => ['required', 'string', 'distinct', Rule::in($availableDistricts)],
            'region_label' => ['nullable', 'string', 'max:100'],
            'area_aliases' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['required', 'boolean'],
        ]);

        $this->validateUniqueAreaNames($request, $serviceZone);

        return $validated;
    }

    private function validateUniqueAreaNames(Request $request, ?ServiceZone $serviceZone): void
    {
        if (! $request->boolean('is_active')) {
            return;
        }

        $requestedNames = collect([$request->input('area_description'), $request->input('area_aliases')])
            ->filter()
            ->flatMap(fn (string $value): array => preg_split('/\s*[,\/]\s*/u', $value) ?: [])
            ->map(fn (string $area): string => $this->normalizeArea($area))
            ->filter()
            ->unique()
            ->values();

        if ($requestedNames->isEmpty()) {
            return;
        }

        $conflict = ServiceZone::query()
            ->where('is_active', true)
            ->when($serviceZone, fn ($query) => $query->where('id', '!=', $serviceZone->id))
            ->get(['id', 'code', 'name', 'area_description', 'area_aliases'])
            ->first(function (ServiceZone $zone) use ($requestedNames): bool {
                $configuredNames = collect([$zone->area_description, $zone->area_aliases])
                    ->filter()
                    ->flatMap(fn (string $value): array => preg_split('/\s*[,\/]\s*/u', $value) ?: [])
                    ->map(fn (string $area): string => $this->normalizeArea($area));

                return $configuredNames->intersect($requestedNames)->isNotEmpty();
            });

        if ($conflict) {
            $request->validate([
                'area_description' => [function (string $attribute, mixed $value, \Closure $fail) use ($conflict): void {
                    $fail("Nama area atau alias sudah digunakan oleh {$conflict->code} — {$conflict->name}.");
                }],
            ]);
        }
    }

    private function normalizeArea(string $area): string
    {
        $area = Str::lower(trim($area));
        $area = preg_replace('/^(?:kecamatan|kec\.?|kabupaten|kab\.?|kota)\s+/u', '', $area) ?? $area;

        return trim($area, " \t\n\r\0\x0B.,");
    }
}

<?php

namespace App\Support;

use App\Models\ServiceZone;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ServiceZoneMatcher
{
    /**
     * @param  array<string, mixed>  $address
     */
    public function matchGeocodedAddress(array $address): ?ServiceZone
    {
        return $this->matchAreaNames([
            $address['neighbourhood'] ?? null,
            $address['neighborhood'] ?? null,
            $address['quarter'] ?? null,
            $address['residential'] ?? null,
            $address['suburb'] ?? null,
            $address['borough'] ?? null,
            $address['city_district'] ?? null,
            $address['district'] ?? null,
            $address['town'] ?? null,
            $address['village'] ?? null,
            $address['municipality'] ?? null,
            $address['county'] ?? null,
        ]);
    }

    public function matchAddressText(string $address): ?ServiceZone
    {
        $zones = $this->zones();
        $matches = collect(explode(',', $address))
            ->map(function (string $area): string {
                return $this->normalizeAreaName($area);
            })
            ->filter()
            ->map(fn (string $area): ?ServiceZone => $this->findZone($area, $zones))
            ->filter()
            ->unique('id');

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * @param  array<string, mixed>  $address
     */
    public function matchGeocodedAreaName(array $address): ?string
    {
        return $this->matchConfiguredAreaName([
            $address['neighbourhood'] ?? null,
            $address['neighborhood'] ?? null,
            $address['quarter'] ?? null,
            $address['residential'] ?? null,
            $address['suburb'] ?? null,
            $address['borough'] ?? null,
            $address['city_district'] ?? null,
            $address['district'] ?? null,
            $address['town'] ?? null,
            $address['village'] ?? null,
            $address['municipality'] ?? null,
            $address['county'] ?? null,
        ]);
    }

    public function matchAddressAreaName(string $address): ?string
    {
        return $this->matchConfiguredAreaName(explode(',', $address));
    }

    /**
     * @param  iterable<mixed>  $areas
     */
    private function matchAreaNames(iterable $areas): ?ServiceZone
    {
        $zones = $this->zones();

        foreach ($areas as $area) {
            if (! is_string($area) || trim($area) === '') {
                continue;
            }

            $zone = $this->findZone($this->normalizeAreaName($area), $zones);

            if ($zone) {
                return $zone;
            }
        }

        return null;
    }

    /**
     * @param  iterable<mixed>  $areas
     */
    private function matchConfiguredAreaName(iterable $areas): ?string
    {
        $zones = $this->zones();

        foreach ($areas as $area) {
            if (! is_string($area) || trim($area) === '') {
                continue;
            }

            if (preg_match('/^(?:kabupaten|kab\.?|kota)\s+/iu', trim($area)) === 1) {
                continue;
            }

            $normalizedArea = $this->normalizeAreaName($area);
            foreach ($zones as $zone) {
                $configuredAreas = preg_split('/\s*[,\/]\s*/u', $zone->area_description) ?: [];

                foreach ($configuredAreas as $configuredArea) {
                    if ($this->normalizeAreaName($configuredArea) === $normalizedArea) {
                        return trim($configuredArea);
                    }
                }
            }
        }

        return null;
    }

    private function findZone(string $area, Collection $zones): ?ServiceZone
    {
        $matches = $zones->filter(function (ServiceZone $zone) use ($area): bool {
            $configuredAreas = collect([$zone->area_description, $zone->area_aliases])
                ->filter()
                ->flatMap(fn (string $description): array => preg_split('/\s*[,\/]\s*/u', $description) ?: []);

            foreach ($configuredAreas as $configuredArea) {
                if ($this->normalizeAreaName($configuredArea) === $area) {
                    return true;
                }
            }

            return false;
        });

        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function normalizeAreaName(string $area): string
    {
        $area = Str::lower(trim($area));
        $area = preg_replace('/^(?:kecamatan|kec\.?|kabupaten|kab\.?|kota)\s+/u', '', $area) ?? $area;

        return trim($area, " \t\n\r\0\x0B.,");
    }

    private function zones(): Collection
    {
        $query = ServiceZone::query()->orderBy('id');

        if (Schema::hasColumn('service_zones', 'is_active')) {
            $query->where('is_active', true);
        }

        return $query->get();
    }
}

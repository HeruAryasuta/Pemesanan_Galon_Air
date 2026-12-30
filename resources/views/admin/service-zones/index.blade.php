@extends('layouts.admin')

@section('title', 'Master Wilayah')

@section('content')
    @php
        $isEditing = $editingZone !== null;
        $selectedServiceAreas = old('service_areas');
        if (! is_array($selectedServiceAreas)) {
            $storedAreaDescription = old('area_description', $editingZone?->area_description);
            $selectedServiceAreas = filled($storedAreaDescription)
                ? (preg_split('/\s*\/\s*/u', (string) $storedAreaDescription) ?: [])
                : [];
        }
        $selectedServiceAreas = array_map('trim', $selectedServiceAreas);
    @endphp
    <div class="mb-6">
        <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#4162a5]">Master data</p>
        <h1 class="mt-1 text-2xl font-extrabold tracking-tight sm:text-3xl">Master Wilayah</h1>
        <p class="mt-1 text-sm text-slate-500">Kelola area layanan dan nama wilayah yang digunakan saat alamat pelanggan terdeteksi.</p>
    </div>

    @if (session('success'))
        <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ session('error') }}</div>
    @endif

    <section class="mb-6 rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:p-6">
        <h2 class="text-base font-bold text-[#202a3b]">{{ $isEditing ? 'Ubah data wilayah' : 'Tambah wilayah' }}</h2>
        <p class="mt-1 text-xs text-slate-500">Pilih satu atau beberapa kecamatan yang termasuk dalam wilayah layanan ini. Nama area aktif tidak boleh dipakai wilayah lain.</p>
        <form method="POST" action="{{ $isEditing ? route('admin.service-zones.update', $editingZone) : route('admin.service-zones.store') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
            @csrf
            @if ($isEditing)
                @method('PUT')
            @endif
            <div class="sm:col-span-2">
                <label for="zone-code" class="mb-1.5 block text-xs font-semibold text-slate-700">Kode wilayah <span class="text-rose-600">*</span></label>
                <input id="zone-code" name="code" type="text" maxlength="20" value="{{ old('code', $editingZone?->code) }}" required class="w-full rounded-lg border-[#dce4f5] text-sm uppercase focus:border-[#31569e] focus:ring-[#31569e]" placeholder="Contoh: WIL-5">
                @error('code')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2">
                <fieldset>
                    <legend class="mb-1.5 block text-xs font-semibold text-slate-700">Kecamatan/area layanan <span class="text-rose-600">*</span></legend>
                    <p class="mb-2 text-[10px] text-slate-500">Daftar mencakup 31 kecamatan Surabaya dan 18 kecamatan Kabupaten Sidoarjo. Pilih semua kecamatan yang dilayani wilayah ini.</p>
                    <div class="max-h-80 space-y-3 overflow-y-auto rounded-lg border border-[#dce4f5] bg-[#fbfcff] p-3">
                        @foreach ($districtGroups as $group)
                            <fieldset class="rounded-lg border border-[#e6ebf5] bg-white p-3">
                                <legend class="px-1 text-[10px] font-bold uppercase tracking-wide text-[#31569e]">{{ $group['label'] }}</legend>
                                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                    @foreach ($group['districts'] as $district)
                                        <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                                            <input type="checkbox" name="service_areas[]" value="{{ $district }}" @checked(in_array($district, $selectedServiceAreas, true)) class="rounded border-slate-300 text-[#12377f] focus:ring-[#31569e]">
                                            {{ $district }}
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach
                    </div>
                </fieldset>
                @error('service_areas')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
                @if ($errors->has('service_areas.*'))<p class="mt-1 text-xs text-rose-700">Pilih kecamatan yang tersedia dan tidak duplikat.</p>@endif
                @error('area_description')<p class="mt-1 text-xs text-rose-700">{{ $message }}</p>@enderror
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 sm:col-span-2">
                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editingZone?->is_active ?? true)) class="rounded border-slate-300 text-[#12377f] focus:ring-[#31569e]">
                    Aktif (dapat dipilih untuk alamat dan penugasan baru)
                </label>
                <div class="flex gap-2">
                    @if ($isEditing)
                        <a href="{{ route('admin.service-zones.index') }}" class="inline-flex min-h-10 items-center justify-center rounded-lg border border-[#dce4f5] px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50">Batal</a>
                    @endif
                    <button class="min-h-10 rounded-lg bg-[#12377f] px-4 py-2 text-xs font-bold text-white hover:bg-[#09296d]">{{ $isEditing ? 'Simpan perubahan' : 'Tambah wilayah' }}</button>
                </div>
            </div>
        </form>
        <p class="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Wilayah yang memiliki kurir atau pesanan belum selesai tidak dapat dinonaktifkan. Slot kurir tetap dikelola dari menu Kurir.</p>
    </section>

    <section class="rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:p-6">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-base font-bold text-[#202a3b]">Daftar wilayah</h2>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $serviceZones->total() }} wilayah ditampilkan
                    {{ $showInactive ? '(termasuk nonaktif)' : '(wilayah nonaktif disembunyikan)' }}
                </p>
            </div>
            @if ($showInactive)
                <a href="{{ route('admin.service-zones.index') }}" class="text-xs font-bold text-[#31569e] hover:underline">Sembunyikan wilayah nonaktif</a>
            @else
                <a href="{{ route('admin.service-zones.index', ['include_inactive' => 1]) }}" class="text-xs font-bold text-[#31569e] hover:underline">Tampilkan wilayah nonaktif</a>
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-xs">
                <thead class="bg-[#eef3ff] text-[10px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th scope="col" class="px-3 py-3">Kode / Nama wilayah</th>
                        <th scope="col" class="px-3 py-3">Area layanan</th>
                        <th scope="col" class="px-3 py-3">Kurir</th>
                        <th scope="col" class="px-3 py-3">Alamat tersimpan</th>
                        <th scope="col" class="px-3 py-3">Status</th>
                        <th scope="col" class="px-3 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#edf0f7]">
                    @forelse ($serviceZones as $zone)
                        <tr>
                            <td class="px-3 py-3">
                                <p class="font-bold text-[#202a3b]">{{ $zone->code }}</p>
                                <p class="mt-0.5 text-[10px] font-semibold text-slate-600">{{ $zone->region_label ?: $zone->name }}</p>
                            </td>
                            <td class="max-w-md px-3 py-3 text-slate-600">
                                <p>{{ $zone->area_description }}</p>
                            </td>
                            <td class="px-3 py-3 text-slate-600">{{ $zone->couriers_count }}</td>
                            <td class="px-3 py-3 text-slate-600">{{ $zone->addresses_count }}</td>
                            <td class="px-3 py-3">
                                <span class="rounded-full px-2.5 py-1 text-[10px] font-bold {{ $zone->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $zone->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            </td>
                            <td class="px-3 py-3 text-right">
                                <a href="{{ route('admin.service-zones.edit', $zone) }}" class="font-bold text-[#31569e] hover:underline">Edit</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-8 text-center text-slate-500">Belum ada wilayah layanan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $serviceZones->links() }}</div>
    </section>
@endsection

@extends('layouts.admin')

@section('title', 'Master Kendaraan')

@section('content')
    <div class="mb-6">
        <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#4162a5]">Operasional</p>
        <h1 class="mt-1 text-2xl font-extrabold tracking-tight sm:text-3xl">Master Kendaraan</h1>
        <p class="mt-1 text-sm text-slate-500">Tetapkan satu jenis kendaraan tetap pada setiap kurir. Jenis kendaraan mengikuti profil kurir dan tidak dapat dipilih ulang saat membuat rute.</p>
    </div>

    <section class="mb-5 overflow-hidden rounded-xl border border-[#e6ebf5] bg-white shadow-sm">
        <div class="border-b border-[#edf0f7] px-4 py-4 sm:px-5">
            <h2 class="text-sm font-bold text-[#202a3b]">Armada operasional</h2>
            <p class="mt-1 text-[10px] text-slate-500">Target sopir: {{ $targetDrivers }} orang. Jumlah kendaraan setiap tipe dibatasi sesuai armada yang tersedia.</p>
            <p class="mt-1 text-[10px] text-slate-500">{{ $assignedVehicles }} kendaraan ditetapkan · {{ $availableVehicles }} belum ditetapkan.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-left text-xs">
                <thead class="bg-[#eef3ff] text-[9px] font-bold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th scope="col" class="px-4 py-3">Kode kendaraan</th>
                        <th scope="col" class="px-4 py-3">Jenis kendaraan</th>
                        <th scope="col" class="px-4 py-3 text-right">Kapasitas per kendaraan</th>
                        <th scope="col" class="px-4 py-3">Kurir tetap</th>
                        <th scope="col" class="px-4 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#edf0f7]">
                    @foreach ($vehicles as $vehicle)
                        <tr>
                            <td class="px-4 py-3 font-semibold text-[#202a3b]">{{ $vehicle->code }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $vehicle->vehicle_type }}</td>
                            <td class="px-4 py-3 text-right text-slate-600">{{ number_format($vehicle->capacity, 0, ',', '.') }} poin muatan</td>
                            <td class="px-4 py-3 text-slate-600">
                                @if ($vehicle->courier)
                                    <a href="{{ route('admin.couriers.edit', $vehicle->courier) }}" class="font-semibold text-[#31569e] hover:underline">{{ $vehicle->courier->name }}</a>
                                @else
                                    <span class="text-slate-400">Belum ditetapkan</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if (! $vehicle->is_active)
                                    <span class="rounded-full bg-slate-100 px-2 py-1 text-[9px] font-bold text-slate-500">Nonaktif</span>
                                @elseif ($vehicle->courier)
                                    <span class="rounded-full bg-emerald-50 px-2 py-1 text-[9px] font-bold text-emerald-700">Ditugaskan</span>
                                @else
                                    <span class="rounded-full bg-amber-50 px-2 py-1 text-[9px] font-bold text-amber-800">Tersedia</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="rounded-xl border border-[#e6ebf5] bg-white p-4 shadow-sm sm:p-5">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-[#202a3b]">Kurir yang perlu ditetapkan</h2>
                <p class="mt-1 text-[10px] text-slate-500">Kurir belum dapat menerima rute sampai satu kendaraan aktif ditetapkan.</p>
            </div>
            <span class="rounded-full bg-amber-50 px-3 py-1 text-[10px] font-bold text-amber-800">{{ $unassignedCouriers->count() }} kurir</span>
        </div>
        @forelse ($unassignedCouriers as $courier)
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-[#edf0f7] py-3">
                <div>
                    <p class="text-xs font-semibold text-[#202a3b]">{{ $courier->name }}</p>
                    <p class="mt-1 text-[10px] text-slate-500">Pilih salah satu jenis kendaraan armada baru pada profil kurir.</p>
                </div>
                <a href="{{ route('admin.couriers.edit', $courier) }}" class="inline-flex min-h-9 items-center rounded-lg border border-[#dce4f5] px-3 text-[10px] font-bold text-[#31569e] hover:bg-[#edf2ff]">Tetapkan kendaraan</a>
            </div>
        @empty
            <p class="border-t border-[#edf0f7] py-4 text-xs text-emerald-700">Semua kurir sudah ditetapkan ke jenis kendaraan armada.</p>
        @endforelse
    </section>
@endsection

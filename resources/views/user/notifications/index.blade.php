@extends('layouts.user')

@section('title', 'Notifikasi | Padmatirta Wisesa Depo')

@section('content')
    <div class="flex min-h-screen flex-col bg-[#f8f9ff]">
        <header class="bg-[#f8f9ff]">
            <nav class="mx-auto flex min-h-[53px] max-w-7xl flex-wrap items-center justify-between gap-x-4 px-3 py-1 sm:px-5 lg:flex-nowrap lg:px-8 lg:py-0" aria-label="Navigasi utama">
                <a href="{{ route('user.home') }}" class="shrink-0 text-[13px] font-extrabold tracking-tight text-[#09296d] sm:text-sm">Padmatirta Wisesa Depo</a>
                <div class="order-3 flex w-full justify-start overflow-x-auto sm:justify-center lg:order-2 lg:w-auto">
                    <x-user-navigation />
                </div>
                <a href="{{ route('profile.edit') }}" class="ml-auto rounded-md bg-[#09296d] px-2.5 py-1.5 text-[9px] font-bold text-white transition hover:bg-[#123a8e] lg:order-3">Akun</a>
            </nav>
        </header>

        <main class="mx-auto w-full max-w-5xl flex-1 px-4 py-6 sm:px-6 sm:py-9 lg:px-8">
            <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#4162a5]">Informasi pesanan</p>
                    <h1 class="mt-1 text-2xl font-extrabold tracking-tight text-[#172033] sm:text-3xl">Notifikasi</h1>
                    <p class="mt-1 text-xs text-slate-500">Pembaruan status dan jadwal pengiriman pesanan Anda.</p>
                </div>
                @if (auth()->user()->unreadNotifications()->exists())
                    <form method="POST" action="{{ route('user.notifications.read-all') }}">
                        @csrf
                        @method('PATCH')
                        <button class="rounded-lg border border-[#dce4f5] bg-white px-3 py-2 text-[10px] font-bold text-[#31569e] hover:bg-[#edf2ff]">Tandai semua dibaca</button>
                    </form>
                @endif
            </div>

            @if (session('success'))
                <p class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-800" role="status">{{ session('success') }}</p>
            @endif

            <section class="space-y-3" aria-label="Daftar notifikasi">
                @forelse ($notifications as $notification)
                    <article class="rounded-xl border p-4 shadow-sm {{ $notification->read_at ? 'border-[#e8ecf6] bg-white' : 'border-sky-200 bg-sky-50/70' }}">
                        <div class="flex items-start gap-3">
                            @unless ($notification->read_at)
                                <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-[#31569e]" aria-label="Belum dibaca"></span>
                            @endunless
                            <div class="min-w-0 flex-1">
                                <h2 class="text-xs font-bold text-[#202a3b]">{{ $notification->data['title'] ?? 'Pembaruan pesanan' }}</h2>
                                <p class="mt-1 text-xs leading-5 text-slate-600">{{ $notification->data['message'] ?? 'Ada pembaruan pada pesanan Anda.' }}</p>
                                <p class="mt-2 text-[10px] text-slate-500">{{ $notification->created_at->timezone(config('app.display_timezone'))->diffForHumans() }}</p>
                            </div>
                            <form method="POST" action="{{ route('user.notifications.open', $notification->id) }}">
                                @csrf
                                <button class="shrink-0 text-[10px] font-bold text-[#31569e] hover:underline">Lihat pesanan</button>
                            </form>
                        </div>
                    </article>
                @empty
                    <div class="rounded-2xl border border-dashed border-[#dce4f5] bg-white px-5 py-12 text-center">
                        <h2 class="text-sm font-bold text-[#202a3b]">Belum ada notifikasi</h2>
                        <p class="mt-2 text-xs text-slate-500">Pembaruan status dan jadwal pengiriman akan muncul di sini.</p>
                    </div>
                @endforelse
            </section>

            <div class="mt-5">{{ $notifications->links() }}</div>
        </main>
    </div>
@endsection

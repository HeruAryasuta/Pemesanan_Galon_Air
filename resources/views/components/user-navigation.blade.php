<div class="flex items-center gap-5 whitespace-nowrap text-base font-semibold text-[#454652]">
    <a
        href="{{ route('user.home') }}"
        class="border-b-2 py-3 transition hover:text-[#09296d] {{ request()->routeIs('user.home') ? 'border-[#173c91] text-[#09296d]' : 'border-transparent' }}"
        @if (request()->routeIs('user.home')) aria-current="page" @endif
    >Beranda</a>
    <a
        href="{{ route('user.products.index') }}"
        class="border-b-2 py-3 transition hover:text-[#09296d] {{ request()->routeIs('user.products.*') ? 'border-[#173c91] text-[#09296d]' : 'border-transparent' }}"
        @if (request()->routeIs('user.products.*')) aria-current="page" @endif
    >Produk</a>
    <a
        href="{{ route('user.recommendations.index') }}"
        class="border-b-2 py-3 transition hover:text-[#09296d] {{ request()->routeIs('user.recommendations.*') ? 'border-[#173c91] text-[#09296d]' : 'border-transparent' }}"
        @if (request()->routeIs('user.recommendations.*')) aria-current="page" @endif
    >Rekomendasi</a>
    @auth
        @php($unreadNotificationsCount = auth()->user()->unreadNotifications()->count())
        <a
            href="{{ route('user.notifications.index') }}"
            data-notification-count-url="{{ route('user.notifications.unread-count') }}"
            class="relative border-b-2 py-3 transition hover:text-[#09296d] {{ request()->routeIs('user.notifications.*') ? 'border-[#173c91] text-[#09296d]' : 'border-transparent' }}"
            @if (request()->routeIs('user.notifications.*')) aria-current="page" @endif
        >
            Notifikasi
            <span
                data-unread-notifications-badge
                class="ml-1 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-[#dc2626] px-1 text-[10px] font-extrabold leading-none text-white shadow-sm ring-2 ring-white {{ $unreadNotificationsCount > 0 ? '' : 'hidden' }}"
                aria-live="polite"
                aria-label="Ada {{ $unreadNotificationsCount }} notifikasi baru"
                @if ($unreadNotificationsCount === 0) hidden @endif
            >{{ $unreadNotificationsCount > 99 ? '99+' : $unreadNotificationsCount }}</span>
        </a>
    @endauth
    <a href="{{ route('user.home') }}#cara-pesan" class="border-b-2 border-transparent py-3 transition hover:text-[#09296d]">Cara Pesan</a>
    <a href="{{ route('user.home') }}#tentang-kami" class="border-b-2 border-transparent py-3 transition hover:text-[#09296d]">Tentang Kami</a>
</div>

@php
    $currentUser = auth()->user();
    $currentRole = $currentUser->role;
    $dashboardRoute = $currentRole === 'mekanik' ? 'admin.workshop' : 'admin.dashboard';
    $resolvedInitialPage = $initialPage ?? request()->query('page', request()->routeIs('admin.workshop') ? 'workshop' : 'dashboard');
    $pendingCount = $currentRole === 'super_admin'
        ? \App\Models\User::query()->where('status', 'pending')->whereIn('role', ['admin', 'mekanik', 'supir'])->count()
        : 0;
    $pendingPhotoCount = $currentRole === 'admin'
        ? \App\Models\DoPhoto::query()->where('status_verifikasi', 'menunggu')->where('created_at', '>=', now('UTC')->subDay())->count()
        : 0;
    $recentCompletedCount = $currentRole === 'admin'
        ? \App\Models\DeliveryOrder::query()->where('status', 'completed')->where('waktu_selesai', '>=', now('UTC')->subDay())->count()
        : 0;
    $notificationCount = $currentRole === 'super_admin' ? $pendingCount : $pendingPhotoCount + $recentCompletedCount;
    $roleLabel = ['super_admin' => 'Super Admin', 'admin' => 'Admin Operasional', 'mekanik' => 'Mekanik'][$currentRole] ?? $currentRole;
    $defaultDashboardTitle = [
        'super_admin' => 'Dashboard Eksekutif',
        'admin' => 'Dashboard Operasional',
        'mekanik' => 'Dashboard Bengkel & Armada',
    ][$currentRole] ?? 'Dashboard';
    $reverbHost = config('broadcasting.connections.reverb.options.host') ?: env('REVERB_HOST', '10.50.95.129');
    $reverbPort = config('broadcasting.connections.reverb.options.port') ?: env('REVERB_PORT', 8081);
    $reverbScheme = config('broadcasting.connections.reverb.options.scheme') ?: env('REVERB_SCHEME', 'http');
    $reverbKey = config('broadcasting.connections.reverb.key') ?: env('REVERB_APP_KEY', '');
    $moduleRoutes = [
        'dashboard' => route('admin.dashboard'),
        'delivery-orders' => route('admin.delivery-orders.index'),
        'trips' => route('admin.tracking.index'),
        'chat' => route('admin.chat.index'),
        'drivers' => route('admin.drivers.index'),
        'units' => route('admin.units.index'),
        'customers' => route('admin.customers.index'),
        'invoices' => route('admin.invoices.index'),
        'reports' => route('admin.reports.index'),
        'workshop' => route('admin.workshop'),
        'maintenances' => route('admin.maintenances.index'),
        'fleet-status' => route('admin.fleet-status.index'),
        'maintenance-history' => route('admin.maintenance-history.index'),
    ];
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon-pjl.svg') }}">
    <script>
        window.pjlConfig = {
            baseUrl: @json(url('/')),
            apiBaseUrl: @json(url('/api')),
            loginUrl: @json(route('login')),
            userName: @json($currentUser->name),
            routes: @json($moduleRoutes),
            reverb: {
                key: @json($reverbKey),
                host: @json($reverbHost),
                port: @json((int) $reverbPort),
                scheme: @json($reverbScheme),
            }
        };
        window.pjlAccountApprovalUrl = @json($currentRole === 'super_admin' ? route('admin.accounts.pending') : null);
    </script>
    <title>@yield('title', 'Dashboard') | {{ config('company.name') }}</title>
    @vite(['resources/css/operations.css', 'resources/css/pjl-web.css'])
    @stack('head')
</head>
<body class="admin-shell" data-user-role="{{ $currentRole }}" data-initial-page="{{ $resolvedInitialPage }}">
<aside class="sidebar" id="sidebar" aria-label="Navigasi PJL">
    <a class="brand-lockup" href="{{ route($dashboardRoute) }}">
        <img class="sidebar-logo-svg" src="{{ asset('images/pjl-logo.svg') }}" alt="CV Putra Jaya Logistik">
    </a>
    <nav class="side-nav" aria-label="Navigasi utama">
        @php $lastSection = null; @endphp
        @foreach (config('menu.'.$currentRole, []) as $menuItem)
            @if (($menuItem['section'] ?? '') !== $lastSection)
                <p class="nav-caption">{{ $menuItem['section'] ?? 'Menu' }}</p>
                @php $lastSection = $menuItem['section'] ?? ''; @endphp
            @endif
            @php
                $routeName = $menuItem['route'];
                $href = route($routeName);
                $active = request()->routeIs($routeName);
            @endphp
            <a class="nav-link{{ $active ? ' is-active' : '' }}"
               href="{{ $href }}"
               @if ($active) aria-current="page" @endif>
                <x-nav-icon :name="$menuItem['icon'] ?? 'grid'" />
                <span class="nav-label">{{ $menuItem['label'] }}</span>
                @if ($routeName === 'admin.accounts.pending' && $pendingCount > 0)
                    <span class="nav-count">{{ $pendingCount > 99 ? '99+' : $pendingCount }}</span>
                @endif
            </a>
        @endforeach
    </nav>

    <div class="sidebar-system-status is-connecting" id="reverb-sidebar-card" aria-label="Status koneksi sistem">
        <span class="reverb-indicator" id="reverb-sidebar-dot" aria-hidden="true"></span>
        <span id="reverb-sidebar-title">Menghubungkan...</span>
    </div>

    <div class="sidebar-profile">
        <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($currentUser->name, 0, 1)) }}</span>
        <span class="profile-copy"><strong>{{ $currentUser->name }}</strong><small>{{ $roleLabel }}</small></span>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="logout-button" type="submit" aria-label="Keluar" title="Keluar"><span aria-hidden="true">↗</span></button></form>
    </div>
</aside>
<div class="sidebar-backdrop" id="sidebar-backdrop" hidden></div>
<main class="main-shell">
    <header class="topbar">
        <div class="topbar-heading">
            <button class="icon-button mobile-menu" id="mobile-menu" type="button" aria-label="Buka navigasi" aria-expanded="false"><span aria-hidden="true">☰</span></button>
            <div class="topbar-title-group">
                <h1 id="page-title">@yield('page-title', $defaultDashboardTitle)</h1>
                <time class="topbar-date-sub" id="business-date">{{ now(config('company.timezone'))->locale('id')->translatedFormat('l, d F Y') }}</time>
            </div>
        </div>
        <div class="topbar-meta">
            @if (in_array($currentRole, ['super_admin', 'admin'], true))
                <form class="topbar-search" id="global-search-form" role="search" action="{{ route('admin.delivery-orders.index') }}" method="get">
                    <svg class="topbar-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                    <input id="global-search-input" name="search" type="search" value="{{ request()->query('search', '') }}" placeholder="Cari nomor DO, kontainer, atau customer..." aria-label="Pencarian cepat">
                </form>
            @endif
            <span class="sync-chip is-connecting" id="sync-chip" title="Status pemantauan operasional">
                <span class="live-dot" id="sync-dot"></span>
                <span id="sync-status">Menghubungkan...</span>
            </span>
            @if (in_array($currentRole, ['super_admin', 'admin'], true))
                <div class="notification-wrap" id="notification-wrap">
                    <button class="notification-button" id="notification-toggle" type="button" aria-expanded="false" aria-controls="notification-popover" aria-label="Notifikasi, {{ $notificationCount }} perlu ditinjau" title="Notifikasi">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg>
                        @if ($notificationCount > 0)<i>{{ $notificationCount > 9 ? '9+' : $notificationCount }}</i>@endif
                    </button>
                    <section class="notification-popover" id="notification-popover" aria-label="Notifikasi terbaru" hidden>
                        <h2>Perlu ditinjau</h2>
                        @if ($currentRole === 'super_admin')
                            @if ($pendingCount > 0)
                                <a class="notification-item" href="{{ route('admin.accounts.pending') }}"><strong>{{ $pendingCount }} akun menunggu persetujuan</strong><small>Tinjau pendaftar baru dan putuskan akses.</small></a>
                            @else
                                <p class="notification-empty">Tidak ada akun baru yang menunggu persetujuan.</p>
                            @endif
                        @else
                            @if ($pendingPhotoCount > 0)
                                <a class="notification-item" href="{{ route('admin.tracking.index') }}"><strong>{{ $pendingPhotoCount }} foto bukti baru</strong><small>Verifikasi atau minta supir mengunggah ulang.</small></a>
                            @endif
                            @if ($recentCompletedCount > 0)
                                <a class="notification-item" href="{{ route('admin.delivery-orders.index') }}"><strong>{{ $recentCompletedCount }} DO selesai</strong><small>Diselesaikan dalam 24 jam terakhir.</small></a>
                            @endif
                            @if ($notificationCount === 0)
                                <p class="notification-empty">Tidak ada bukti baru atau DO selesai dalam 24 jam terakhir.</p>
                            @endif
                        @endif
                    </section>
                </div>
            @endif
            <div class="topbar-user-pill" title="{{ $currentUser->name }} ({{ $roleLabel }})">
                <span class="topbar-user-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($currentUser->name, 0, 1)) }}</span>
                <span class="topbar-user-name">{{ $currentUser->name }}</span>
            </div>
        </div>
    </header>
    <div id="alert-region" aria-live="polite"></div>
    @yield('content')
</main>
@vite('resources/js/layout.js')
@stack('scripts')
</body>
</html>

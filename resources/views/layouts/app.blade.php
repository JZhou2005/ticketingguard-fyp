<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'TicketingGuard') · Secure Box Office</title>
    <meta name="description" content="TicketingGuard secure concert ticketing and anti-scalping gateway.">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/ticketingguard.css') }}?v={{ filemtime(public_path('css/ticketingguard.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/concert-discovery.css') }}?v={{ filemtime(public_path('css/concert-discovery.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/admin-alerts.css') }}?v={{ filemtime(public_path('css/admin-alerts.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/theme-consistency.css') }}?v={{ filemtime(public_path('css/theme-consistency.css')) }}">
    @yield('head')
</head>
<body class="@yield('body-class', 'ticketing-theme')">
    <header class="site-header">
        <a class="brand" href="{{ route('home') }}">
            <span class="brand-mark" aria-hidden="true">◆</span>
            <span><strong>TicketingGuard</strong><small>Secure Box Office</small></span>
        </a>
        <nav class="{{ auth()->check() && auth()->user()->isAdmin() ? 'admin-nav' : '' }}" aria-label="Main navigation">
            @auth
                @if(auth()->user()->isAdmin())
                    <a href="{{ route('admin.dashboard') }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif>Dashboard</a>
                    @php $adminUnreadCount = \App\Models\AdminAlert::unreviewed()->count() + \App\Models\AccessRecoveryRequest::unreviewed()->count(); @endphp
                    <details class="admin-nav-menu">
                        <summary>Security &amp; access <span id="admin-alert-count" class="admin-alert-count" @if($adminUnreadCount === 0) hidden @endif>{{ $adminUnreadCount }}</span><span class="menu-chevron" aria-hidden="true">⌄</span></summary>
                        <div class="admin-nav-dropdown">
                            <span class="admin-menu-label">Review activity</span>
                            <a href="{{ route('admin.alerts.index') }}" @if(request()->routeIs('admin.alerts.*')) aria-current="page" @endif>Alerts &amp; recovery</a>
                            <a href="{{ route('admin.audit-logs') }}" @if(request()->routeIs('admin.audit-logs')) aria-current="page" @endif>Audit logs</a>
                            <a href="{{ route('admin.risk-assessments') }}" @if(request()->routeIs('admin.risk-assessments')) aria-current="page" @endif>Risk assessments</a>
                            <a href="{{ route('admin.blacklist') }}" @if(request()->routeIs('admin.blacklist*')) aria-current="page" @endif>Access blocks</a>
                            <a href="{{ route('admin.users.index') }}" @if(request()->routeIs('admin.users.*')) aria-current="page" @endif>User accounts</a>
                        </div>
                    </details>
                    <details class="admin-nav-menu">
                        <summary>Management <span class="menu-chevron" aria-hidden="true">⌄</span></summary>
                        <div class="admin-nav-dropdown">
                            <span class="admin-menu-label">Configure &amp; inspect</span>
                            <a href="{{ route('admin.dashboard') }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif>Dashboard overview</a>
                            <a href="{{ route('admin.settings') }}" @if(request()->routeIs('admin.settings*')) aria-current="page" @endif>Security thresholds</a>
                            <a href="{{ route('admin.ticket-limits') }}" @if(request()->routeIs('admin.ticket-limits*')) aria-current="page" @endif>Ticket limits</a>
                            <a href="{{ route('admin.transactions') }}" @if(request()->routeIs('admin.transactions')) aria-current="page" @endif>Transactions</a>
                        </div>
                    </details>
                @else
                    <a href="{{ route('items.index') }}">World Tours</a>
                    <a href="{{ route('cart.index') }}">Cart <span class="nav-count">{{ auth()->user()->cartItems()->sum('quantity') }}</span></a>
                    <a href="{{ route('pending.index') }}">Pending</a>
                    <a href="{{ route('tickets.index') }}">My tickets</a>
                @endif
                <form action="{{ route('logout') }}" method="POST">@csrf<button class="nav-button">Log out</button></form>
            @else
                <a href="{{ route('login') }}">Log in</a>
                <a class="button small" href="{{ route('register') }}">Register</a>
            @endauth
        </nav>
    </header>
    @auth
    @if(auth()->user()->isAdmin())
        <div id="admin-live-alert" class="admin-live-alert" role="alert" hidden><strong>New security alert</strong><span>An IP block or access recovery request needs review.</span><a href="{{ route('admin.alerts.index') }}">Review alert</a></div>
    @endif
    @endauth
    <main class="page-shell">
        @if(session('success'))<div class="alert success">{{ session('success') }}</div>@endif
        @if($errors->any())
            <div class="alert danger"><strong>Please check the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @yield('content')
    </main>
    <footer>TicketingGuard FYP · Secure allocation, adaptive verification and cryptographic e-tickets</footer>
    <script src="{{ asset('js/device-fingerprint.js') }}?v={{ filemtime(public_path('js/device-fingerprint.js')) }}"></script>
    <script src="{{ asset('js/tg-enhancements.js') }}?v={{ filemtime(public_path('js/tg-enhancements.js')) }}"></script>
    @stack('scripts')
    @auth
    @if(auth()->user()->isAdmin())
    <script>
        document.addEventListener('click', function (event) {
            document.querySelectorAll('.admin-nav-menu[open]').forEach(function (menu) {
                if (!menu.contains(event.target)) menu.open = false;
            });
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') document.querySelectorAll('.admin-nav-menu[open]').forEach(menu => menu.open = false);
        });
        // The notification badge updates without reloading the dashboard.
        let previousAlertCount = Number(document.getElementById('admin-alert-count')?.textContent || 0);
        let alertToastTimer;
        if (!document.querySelector('[data-tg-dashboard-live]')) setInterval(async function () {
            try {
                const response = await fetch(@json(route('admin.alerts.summary')), {headers: {'Accept': 'application/json'}});
                if (!response.ok) return;
                const data = await response.json();
                const badge = document.getElementById('admin-alert-count');
                if (badge) { badge.textContent = data.unreviewed; badge.hidden = data.unreviewed === 0; }
                if (data.unreviewed > previousAlertCount) {
                    const toast = document.getElementById('admin-live-alert');
                    if (toast) {
                        toast.hidden = false;
                        clearTimeout(alertToastTimer);
                        alertToastTimer = setTimeout(() => { toast.hidden = true; }, 12000);
                    }
                }
                previousAlertCount = data.unreviewed;
            } catch (_) { /* The next poll will retry. */ }
        }, 15000);
    </script>
    @endif
    @endauth
</body>
</html>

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
    @yield('head')
</head>
<body class="@yield('body-class')">
    <header class="site-header">
        <a class="brand" href="{{ route('home') }}">
            <span class="brand-mark" aria-hidden="true">◆</span>
            <span><strong>TicketingGuard</strong><small>Secure Box Office</small></span>
        </a>
        <nav>
            @auth
                @if(auth()->user()->isAdmin())
                    <a href="{{ route('admin.dashboard') }}">Dashboard</a>
                    <a href="{{ route('admin.audit-logs') }}">Audit logs</a>
                    <a href="{{ route('admin.blacklist') }}">Blacklist</a>
                    <a href="{{ route('admin.settings') }}">Thresholds</a>
                    <a href="{{ route('admin.ticket-limits') }}">Ticket limits</a>
                    <a href="{{ route('admin.transactions') }}">Transactions</a>
                @else
                    <a href="{{ route('items.index') }}">World Tours</a>
                    <a href="{{ route('cart.index') }}">Cart <span class="nav-count">{{ auth()->user()->cartItems()->sum('quantity') }}</span></a>
                    <a href="{{ route('tickets.index') }}">My tickets</a>
                @endif
                <form action="{{ route('logout') }}" method="POST">@csrf<button class="nav-button">Log out</button></form>
            @else
                <a href="{{ route('login') }}">Log in</a>
                <a class="button small" href="{{ route('register') }}">Register</a>
            @endauth
        </nav>
    </header>
    <main class="page-shell">
        @if(session('success'))<div class="alert success">{{ session('success') }}</div>@endif
        @if($errors->any())
            <div class="alert danger"><strong>Please check the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @yield('content')
    </main>
    <footer>TicketingGuard FYP · Secure allocation, adaptive verification and cryptographic e-tickets</footer>
    @stack('scripts')
</body>
</html>

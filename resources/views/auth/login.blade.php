@extends('layouts.app')
@section('title', 'Log in')
@section('content')
<div class="auth-wrap">
    <section class="form-card">
        <p class="eyebrow">AUTHENTICATED ACCESS</p><h1>Welcome back</h1>
        <p class="muted">Each attempt is checked against the blacklist and recorded for velocity analysis.</p>
        <form method="POST" action="{{ route('login.attempt') }}" class="stack">@csrf
            <label>Email address<input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email"></label>
            <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
            <button class="button" type="submit">Authenticate securely</button>
        </form>
        <p class="form-foot">No account? <a href="{{ route('register') }}">Register here</a></p>
    </section>
    <aside class="info-card"><h3>Behind this form</h3><ol><li>IP blacklist lookup</li><li>Input validation</li><li>Bcrypt hash verification</li><li>Session ID regeneration</li><li>Forensic event recording</li></ol></aside>
</div>
@endsection

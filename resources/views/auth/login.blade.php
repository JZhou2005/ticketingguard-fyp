@extends('layouts.app')
@section('title', 'Log in')
@section('content')
<div class="auth-wrap auth-wrap-single">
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
</div>
@endsection

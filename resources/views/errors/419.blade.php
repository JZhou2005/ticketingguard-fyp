@extends('layouts.app')
@section('title', 'Session expired')
@section('body-class', 'ticketing-theme session-expired-page')
@section('content')
<section class="session-expired-card" aria-labelledby="session-expired-title">
    <div class="session-expired-icon" aria-hidden="true">419</div>
    <p class="eyebrow">SECURE SESSION ENDED</p>
    <h1 id="session-expired-title">Your session has expired</h1>
    <p class="session-expired-message">For your security, TicketingGuard signs you out after a period of inactivity. Your account remains safe, but you must enter your credentials again to continue.</p>

    <div class="session-expired-note">
        <strong>What happened?</strong>
        <span>The page was left open longer than the session lifetime, so its security token is no longer valid.</span>
    </div>

    <div class="session-expired-actions">
        <a class="button accent" href="{{ route('relogin') }}">Sign in again</a>
        <a class="button secondary" href="{{ route('home') }}">Return to homepage</a>
    </div>
    <p class="session-expired-help">You will be asked to re-enter your email address and password.</p>
</section>
@endsection

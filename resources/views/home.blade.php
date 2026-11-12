@extends('layouts.app')
@section('title', 'Secure Concert Ticketing')
@section('body-class', 'ticketing-theme home-page')
@section('content')
<section class="concert-hero home-concert-hero">
    <div class="concert-hero-content">
        <span class="hero-kicker">ZERO-TRUST ENTERPRISE TICKETING INFRASTRUCTURE</span>
        <h1>Live concerts.<br><span>Fair access for real fans.</span></h1>
        <p>Official concert allocation protected by behavioural telemetry, request-velocity controls, adaptive verification and race-condition-safe inventory.</p>
        <div class="actions">
            @auth
                <a class="button accent" href="{{ auth()->user()->isAdmin() ? route('admin.dashboard') : route('items.index') }}">{{ auth()->user()->isAdmin() ? 'Open Threat Console' : 'Explore World Tours' }}</a>
            @else
                <a class="button accent" href="{{ route('register') }}">Create test account</a>
                <a class="button secondary" href="{{ route('login') }}">Sign in</a>
            @endauth
        </div>
    </div>
</section>
<section class="guard-feature-grid">
    <article><span>01</span><h3>Silent risk evaluation</h3><p>Session, request velocity and behavioural movement signals are evaluated before allocation.</p></article>
    <article><span>02</span><h3>Adaptive human verification</h3><p>Only elevated-risk checkouts receive the server-bound movement challenge.</p></article>
    <article><span>03</span><h3>Protected ticket issuance</h3><p>Database row locks prevent overselling before signed QR e-tickets are issued.</p></article>
</section>
@endsection

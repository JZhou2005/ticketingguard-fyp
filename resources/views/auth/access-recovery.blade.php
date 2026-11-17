@extends('layouts.app')
@section('title', 'Request access review')
@section('content')
<div class="auth-wrap auth-wrap-single">
    <section class="form-card">
        <p class="eyebrow">ACCESS RECOVERY</p>
        <h1>Contact an admin</h1>
        <p class="muted">Your access is limited until {{ ($block instanceof \App\Models\SecurityBlock ? $block->blocked_until : $block->ends_at)?->format('d M Y, H:i:s') ?? 'an administrator removes the block' }}. Send a request for a review. The email you enter is not verified and does not prove account ownership.</p>
        <form method="POST" action="{{ route('access-help.store') }}" class="stack">@csrf
            <label>Your contact email<input type="email" name="contact_email" value="{{ old('contact_email') }}" maxlength="255" required autocomplete="email"></label>
            <label>What happened? (optional)<textarea name="message" maxlength="500" rows="4" placeholder="For example, I entered the wrong password while testing.">{{ old('message') }}</textarea></label>
            <div class="recovery-honeypot" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
            <button class="button" type="submit">Send review request</button>
        </form>
        <p class="form-foot">Never include your password, payment details or security answers. <a href="{{ route('login') }}">Try signing in again after access is restored</a>.</p>
    </section>
</div>
@endsection

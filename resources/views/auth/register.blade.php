@extends('layouts.app')
@section('title', 'Register')
@section('content')
<div class="auth-wrap auth-wrap-single">
    <section class="form-card">
        <p class="eyebrow">NEW USER ACCOUNT</p><h1>Create your account</h1>
        <p class="muted">Passwords are hashed before storage and are never recorded in audit logs.</p>
        <form method="POST" action="{{ route('register.store') }}" class="stack">@csrf
            <label>Full name<input type="text" name="name" value="{{ old('name') }}" required maxlength="100" autofocus></label>
            <label>Email address<input type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></label>
            <label>Password<input type="password" name="password" required autocomplete="new-password"><small>At least 8 characters with upper/lowercase letters and a number.</small></label>
            <label>Confirm password<input type="password" name="password_confirmation" required autocomplete="new-password"></label>
            <button class="button" type="submit">Create secure account</button>
        </form>
        <p class="form-foot">Already registered? <a href="{{ route('login') }}">Log in</a></p>
    </section>
</div>
@endsection

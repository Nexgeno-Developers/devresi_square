@extends('layouts.auth')

@section('title', 'Sign in · ResiSquare')
@section('brand_headline', 'Homes, rent and repairs in one workspace.')
@section('brand_copy', 'Landlords see the portfolio. Tenants and contractors see only what’s relevant to them.')

@section('content')
    {{-- adminOnly: the pre-launch administrator sign-in at /admin/login. --}}
    @php($adminOnly = $adminOnly ?? false)
    <h2>{{ $adminOnly ? 'Administrator sign in' : 'Sign in' }}</h2>
    <p class="auth-muted">{{ $adminOnly ? 'ResiSquare is not open to the public yet.' : 'Use the email linked to your ResiSquare account.' }}</p>

    @if (session('status'))
        <div class="auth-alert auth-alert-success" role="status">{{ session('status') }}</div>
    @endif

    @include('auth.partials.login-errors')

    <form method="POST" action="{{ route($adminOnly ? 'backend.login.post' : 'login.post') }}" class="auth-stack">
        @csrf
        <label class="auth-field">
            <span>Email</span>
            <input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required autofocus>
        </label>
        <label class="auth-field">
            <span>Password</span>
            <div class="pw-wrap">
                <input type="password" name="password" autocomplete="current-password" required>
                @include('auth.partials.password-eye')
            </div>
        </label>
        <label class="auth-check">
            <input type="checkbox" name="remember" value="1">
            <span>Remember me</span>
        </label>
        <button type="submit" class="auth-btn">Sign in</button>
    </form>

    @if(! $adminOnly)
    <p class="auth-muted">
        <a class="auth-link" href="{{ route('password.request') }}">Forgot password?</a>
    </p>
    <p class="auth-muted mb-0">
        Don’t have an account?
        <a class="auth-link" href="{{ route('register') }}">Sign up</a>
        ·
        <a class="auth-link" href="{{ route('register.contractor') }}">Contractor sign up</a>
    </p>
    @endif
@endsection

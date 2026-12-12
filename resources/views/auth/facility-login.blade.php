{{--
    Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
    Module: Shared (all modules)
--}}
@extends('facilities.layout')

@section('title', 'Sign in')

@section('content')
    @php
        $previousEmail = old('email');
    @endphp

    <section class="panel staff-login-card" aria-labelledby="staff-sign-in-title">
        <div class="staff-login-heading">
            <h1 id="staff-sign-in-title">Sign in</h1>
            <p>Sign in to your account to book facilities and view your bookings.</p>
        </div>

        <form method="post" action="{{ route('facility.login.store') }}" class="stack staff-login-form">
            @csrf

            <div class="field">
                <label for="sign-in-email">Email address</label>
                <input id="sign-in-email" name="email" type="email" value="{{ is_string($previousEmail) ? $previousEmail : '' }}"
                    autocomplete="username" maxlength="255" required
                    @error('email') aria-invalid="true" aria-describedby="sign-in-email-error" @enderror>
                @error('email')
                    <p class="field-error" id="sign-in-email-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="field">
                <label for="sign-in-password">Password</label>
                <input id="sign-in-password" name="password" type="password" autocomplete="current-password"
                    maxlength="255" required
                    @error('password') aria-invalid="true" aria-describedby="sign-in-password-error" @enderror>
                @error('password')
                    <p class="field-error" id="sign-in-password-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="staff-login-actions">
                <button class="button" type="submit">Sign in</button>
                <a href="{{ route('facilities.index') }}">Back to facilities</a>
            </div>
        </form>
    </section>
@endsection

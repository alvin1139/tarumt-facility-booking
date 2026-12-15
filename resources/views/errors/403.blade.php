{{--
    Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
    Module: Shared (all modules)
--}}
@extends('facilities.layout')

@section('title', 'Access denied')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/error-pages.css') }}">
@endpush

@section('content')
    @php
        $currentUser = auth()->user();
        $isFacilityStaff = $currentUser?->is_facility_staff === true;
    @endphp

    <section class="panel error-card" aria-labelledby="error-title">
        <span class="error-card-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" focusable="false"><rect x="5" y="10.5" width="14" height="9.5" rx="2"/><path d="M8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5"/><path d="M12 14.5v2"/></svg>
        </span>

        <p class="category-label">Error 403</p>

        @if ($isFacilityStaff)
            <h1 id="error-title">Access denied</h1>
            <p class="error-card-lead">Your account does not have permission to open this page.</p>
        @else
            <h1 id="error-title">Facility staff only</h1>
            <p class="error-card-lead">Only facility staff accounts can open this page.</p>
        @endif

        @if ($currentUser !== null)
            <div class="error-account">
                <span class="error-account-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false"><circle cx="12" cy="8.5" r="3.5"/><path d="M5 19.5a7 7 0 0 1 14 0"/></svg>
                </span>
                <p class="error-account-details">
                    <span class="error-account-label">Signed in as</span>
                    <strong class="error-account-name">{{ $currentUser->name }}</strong>
                    <span class="error-account-type">{{ $isFacilityStaff ? 'Facility staff account' : 'Student account' }}</span>
                </p>
            </div>
        @endif

        @unless ($isFacilityStaff)
            <p class="error-card-hint">
                @if ($currentUser !== null)
                    Sign out, then sign in with a facility staff account to continue.
                @else
                    Sign in with a facility staff account to continue.
                @endif
            </p>
        @endunless

        <div class="error-actions">
            @if ($currentUser !== null)
                <a class="button" href="{{ route('facilities.index') }}">Back to facilities</a>
                @if (Route::has('logout'))
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="button button--secondary" type="submit">Sign out</button>
                    </form>
                @endif
            @else
                @if (Route::has('login'))
                    <a class="button" href="{{ route('login') }}">Sign in</a>
                @endif
                <a class="button button--secondary" href="{{ route('facilities.index') }}">Back to facilities</a>
            @endif
        </div>
    </section>
@endsection

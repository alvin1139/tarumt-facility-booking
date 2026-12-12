{{--
    Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
    Module: Shared (all modules)
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Facilities') | TAR UMT Facility Booking</title>
    <link rel="stylesheet" href="{{ asset('css/facilities.css') }}">
    <link rel="stylesheet" href="{{ asset('css/facility-pages.css') }}">
    @stack('styles')
</head>
<body>
    <a href="#main-content" class="skip-link">Skip to content</a>
    <header class="site-header">
        <div class="shell header-inner">
            <a href="{{ route('facilities.index') }}" class="site-name">
                <span class="site-emblem" aria-hidden="true"></span>
                <span class="site-brand">
                    <strong>TAR UMT</strong>
                    <span>Facility Booking</span>
                </span>
            </a>
            <nav class="site-nav" aria-label="Main navigation">
                <a @class(['nav-link', 'nav-link--active' => request()->routeIs('facilities.*')])
                   href="{{ route('facilities.index') }}"
                   @if (request()->routeIs('facilities.index')) aria-current="page" @endif>Facilities</a>
                <a @class(['nav-link', 'nav-link--active' => request()->routeIs('bookings.*')])
                   href="{{ route('bookings.index') }}"
                   @if (request()->routeIs('bookings.index')) aria-current="page" @endif>My Bookings</a>
                @auth
                    <a @class(['nav-link', 'nav-link--active' => request()->routeIs('attendance.*')])
                       href="{{ route('attendance.index') }}"
                       @if (request()->routeIs('attendance.index')) aria-current="page" @endif>Attendance</a>
                    @can('manage-reports')
                        <a @class(['nav-link', 'nav-link--active' => request()->routeIs('reports.*')])
                           href="{{ route('reports.index') }}"
                           @if (request()->routeIs('reports.index')) aria-current="page" @endif>Reports</a>
                    @endcan
                    @if (Route::has('logout'))
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="nav-action">Sign out</button>
                        </form>
                    @endif
                @else
                    @if (Route::has('login'))
                        <a class="nav-action" href="{{ route('login') }}">Sign in</a>
                    @endif
                @endauth
            </nav>
        </div>
    </header>

    <main id="main-content" class="shell page" tabindex="-1">
        @if (session('status'))
            <p class="notice notice--success" role="status">{{ session('status') }}</p>
        @endif

        @if ($errors->any())
            <div class="notice notice--error" role="alert">
                <strong>Please review the following details.</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
    @stack('scripts')
</body>
</html>

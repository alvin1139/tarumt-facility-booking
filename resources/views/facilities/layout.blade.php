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
    <link rel="stylesheet" href="{{ asset('css/popups.css') }}">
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
                   @if (request()->routeIs('bookings.index')) aria-current="page" @endif>{{ auth()->user()?->can('view-all-bookings') ? 'Bookings' : 'My Bookings' }}</a>
                @auth
                    <a @class(['nav-link', 'nav-link--active' => request()->routeIs('attendance.*')])
                       href="{{ route('attendance.index') }}"
                       @if (request()->routeIs('attendance.index')) aria-current="page" @endif>Attendance</a>
                    @can('manage-reports')
                        <a @class(['nav-link', 'nav-link--active' => request()->routeIs('reports.*')])
                           href="{{ route('reports.index') }}"
                           @if (request()->routeIs('reports.index')) aria-current="page" @endif>Reports</a>
                    @endcan
                    <span @class(['account-badge', 'account-badge--staff' => auth()->user()->is_facility_staff])>
                        <span class="visually-hidden">Signed in as</span>
                        <span class="account-badge-name" title="{{ auth()->user()->name }}">{{ auth()->user()->name }}</span>
                        <span class="account-badge-role">{{ auth()->user()->is_facility_staff ? 'Staff' : 'Student' }}<span class="visually-hidden"> account</span></span>
                    </span>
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
            <div class="toast-region">
                <div class="toast" role="status" data-toast>
                    <span class="toast-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                    </span>
                    <p class="toast-message">{{ session('status') }}</p>
                    <button class="toast-close" type="button" aria-label="Dismiss message" data-toast-close hidden>
                        <svg viewBox="0 0 24 24" focusable="false" aria-hidden="true"><path d="M6.5 6.5l11 11M17.5 6.5l-11 11"/></svg>
                    </button>
                    <span class="toast-timer" aria-hidden="true"></span>
                </div>
            </div>
        @endif

        @if ($errors->any())
            <div class="notice notice--error notice--with-icon" role="alert">
                <span class="notice-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.25"/><path d="M12 16.5v.01"/></svg>
                </span>
                <div>
                    <strong>Please review the following details.</strong>
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        @yield('content')
    </main>

    <dialog class="confirm-dialog" data-confirm-dialog aria-labelledby="confirm-dialog-title"
            aria-describedby="confirm-dialog-message confirm-dialog-detail">
        <form method="dialog">
            <div class="confirm-dialog-content">
                <span class="confirm-dialog-icon" aria-hidden="true">
                    <svg class="confirm-dialog-icon-info" viewBox="0 0 24 24" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 11v5.5"/><path d="M12 7.75v.01"/></svg>
                    <svg class="confirm-dialog-icon-danger" viewBox="0 0 24 24" focusable="false"><path d="M10.3 4.1 2.6 17.6A2 2 0 0 0 4.3 20.6h15.4a2 2 0 0 0 1.7-3L13.7 4.1a2 2 0 0 0-3.4 0Z"/><path d="M12 9.5v4.25"/><path d="M12 17v.01"/></svg>
                </span>
                <div class="confirm-dialog-copy">
                    <h2 id="confirm-dialog-title" data-confirm-dialog-title>Are you sure?</h2>
                    <p class="confirm-dialog-message" id="confirm-dialog-message" data-confirm-dialog-message></p>
                    <p class="confirm-dialog-detail" id="confirm-dialog-detail" data-confirm-dialog-detail hidden></p>
                </div>
            </div>
            <div class="confirm-dialog-actions">
                <button class="button button--secondary" type="submit" value="cancel" data-confirm-dialog-cancel>Cancel</button>
                <button class="button" type="submit" value="confirm" data-confirm-dialog-accept>Confirm</button>
            </div>
        </form>
    </dialog>

    <script src="{{ asset('js/popups.js') }}" defer></script>
    @stack('scripts')
</body>
</html>

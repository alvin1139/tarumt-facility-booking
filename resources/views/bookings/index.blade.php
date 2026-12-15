{{--
    Author: Goh Jia Zhe
    Module: Booking Management
--}}
@extends('facilities.layout')

@section('title', $viewsAll ? 'Bookings' : 'My bookings')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/booking-pages.css') }}">
@endpush

@section('content')
    @php
        $hasFilters = $filters['search'] !== '' || $filters['facility_id'] !== '' || $filters['status'] !== '' || $filters['date'] !== '';
    @endphp

    <header class="booking-hero">
        <div>
            <h1>{{ $viewsAll ? 'Bookings' : 'My bookings' }}</h1>
            <p>{{ $viewsAll ? 'View every member’s facility bookings. Staff accounts can view bookings but cannot make or cancel them.' : 'View and manage your facility bookings.' }}</p>
        </div>
        @can('make-bookings')
            <a class="button booking-hero-action" href="{{ route('bookings.create') }}">New booking <span aria-hidden="true">+</span></a>
        @endcan
    </header>

    <form class="panel booking-filter" method="GET" action="{{ route('bookings.index') }}" aria-label="Filter bookings">
        @if ($viewsAll)
            <div class="field booking-filter-search">
                <label for="booking-search">Search</label>
                <input id="booking-search" type="search" name="search" value="{{ $filters['search'] }}" maxlength="100"
                       placeholder="Member name, email or booking code" autocomplete="off">
            </div>
        @endif
        <div class="field booking-filter-facility">
            <label for="booking-facility-filter">Facility</label>
            <select id="booking-facility-filter" name="facility_id">
                <option value="">All facilities</option>
                @foreach ($facilities as $facility)
                    <option value="{{ $facility->id }}" @selected($filters['facility_id'] === (string) $facility->id)>{{ $facility->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="booking-status-filter">Status</label>
            <select id="booking-status-filter" name="status">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="booking-date-filter">Booking date</label>
            <input id="booking-date-filter" type="date" name="date" value="{{ $filters['date'] }}">
        </div>
        <div class="actions booking-filter-actions">
            <button class="button button--secondary" type="submit">Apply filters</button>
            @if ($hasFilters)
                <a href="{{ route('bookings.index') }}">Clear</a>
            @endif
        </div>
    </form>

    <section aria-labelledby="booking-list-title">
        <div class="booking-list-heading">
            <h2 id="booking-list-title">{{ $bookings->total() }} {{ Str::plural('booking', $bookings->total()) }}</h2>
            @if ($bookings->isNotEmpty())
                <p>Times in MYT</p>
            @endif
        </div>

        @if ($bookings->isEmpty())
            <div class="panel booking-empty">
                @if ($hasFilters)
                    <p>No bookings match these filters.</p>
                    <a class="button button--secondary" href="{{ route('bookings.index') }}">Clear filters</a>
                @elseif ($viewsAll)
                    <p>No bookings have been made yet.</p>
                @else
                    <p>You have no bookings yet.</p>
                    <a class="button button--secondary" href="{{ route('facilities.index') }}">Browse facilities</a>
                @endif
            </div>
        @else
            <ul class="booking-list">
                @foreach ($bookings as $booking)
                    @php
                        $start = $booking->starts_at->setTimezone('Asia/Kuala_Lumpur');
                        $end = $booking->ends_at->setTimezone('Asia/Kuala_Lumpur');
                    @endphp
                    <li>
                        <a class="booking-list-card" href="{{ route('bookings.show', $booking) }}">
                            <div class="booking-list-name">
                                <p class="booking-reference">Code {{ $booking->booking_code }}</p>
                                <h3>{{ $booking->facility->name }}</h3>
                                @if ($viewsAll)
                                    <p class="booking-list-member">Booked by {{ $booking->user->name }}</p>
                                @endif
                                @if ($booking->cancellation_reason)
                                    <p class="booking-list-note">Cancelled by facility staff: {{ $booking->cancellation_reason }}</p>
                                @endif
                            </div>
                            <div class="booking-list-time">
                                <time datetime="{{ $start->toIso8601String() }}">{{ $start->format('D, j M Y') }}</time>
                                <p>{{ $start->format('H:i') }}–{{ $end->format('H:i') }}</p>
                            </div>
                            <span class="booking-status booking-status--{{ $booking->status->value }}">{{ $booking->status->label() }}</span>
                            <span class="booking-list-action">View details <span aria-hidden="true">&rarr;</span></span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($bookings->hasPages())
            <nav class="pagination" aria-label="Booking list pages">
                <span>Page {{ $bookings->currentPage() }} of {{ $bookings->lastPage() }}</span>
                <div class="actions">
                    @if ($bookings->previousPageUrl())
                        <a class="button button--secondary" href="{{ $bookings->previousPageUrl() }}">Previous</a>
                    @endif
                    @if ($bookings->nextPageUrl())
                        <a class="button button--secondary" href="{{ $bookings->nextPageUrl() }}">Next</a>
                    @endif
                </div>
            </nav>
        @endif
    </section>
@endsection

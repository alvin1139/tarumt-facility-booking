{{--
    Author: Chan Soon Kit
    Module: Attendance Management
--}}
@extends('facilities.layout')

@section('title', $canManage ? 'Attendance Management' : 'My attendance')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/attendance-pages.css') }}">
@endpush

@section('content')
    @php
        $archived = ($filters['archived'] ?? '') === '1';
        $hasFilters = filled($filters['q'] ?? '') || filled($filters['date'] ?? '')
            || filled($filters['facility_id'] ?? '') || filled($filters['status'] ?? '');
        $filterQuery = array_filter(
            array_intersect_key($filters, array_flip(['q', 'date', 'facility_id', 'status'])),
            fn (string $filter): bool => $filter !== '',
        );
        $oldReference = old('reference');
    @endphp

    <div class="attendance-page">
        <header class="attendance-hero">
            <h1>{{ $canManage ? 'Attendance Management' : 'My attendance' }}</h1>
            <p>{{ $canManage ? 'Verify arrivals, record departures and review facility attendance.' : 'Review your recorded check-ins, check-outs and missed bookings.' }}</p>
        </header>

        @if ($demoAvailable)
            <section @class(['panel', 'attendance-demo', 'attendance-demo--on' => $demoSession]) aria-labelledby="attendance-demo-title">
                <div>
                    <span class="attendance-demo-badge">Demo mode</span>
                    @if ($demoSession)
                        <h2 id="attendance-demo-title">Demo attendance mode is on</h2>
                        <p>Turned on by {{ $demoSession->startedBy->name }} on {{ $demoSession->started_at->format('j M Y, H:i') }} (MYT). Staff can check a booking in at any time until it ends, and a booking becomes a no-show only when it ends.</p>
                    @else
                        <h2 id="attendance-demo-title">Demo attendance mode</h2>
                        <p>For presentations: while it is on, staff can check a booking in at any time until it ends, instead of only during its check-in grace period.</p>
                    @endif
                </div>
                @if ($demoSession)
                    <form method="POST" action="{{ route('attendance.demo-mode.end') }}"
                          data-confirm-title="End demo attendance mode?"
                          data-confirm="The normal check-in grace period applies again. Bookings that are past it and not checked in are recorded as no-shows at the next check."
                          data-confirm-button="End demo mode"
                          data-confirm-cancel="Keep it on">
                        @csrf
                        @method('DELETE')
                        <button class="button button--secondary" type="submit">End demo attendance mode</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('attendance.demo-mode.start') }}"
                          data-confirm-title="Start demo attendance mode?"
                          data-confirm="Staff can then check bookings in at any time until they end. Turn it off after the presentation."
                          data-confirm-button="Start demo mode"
                          data-confirm-cancel="Not now"
                          data-confirm-tone="primary">
                        @csrf
                        <button class="button" type="submit">Start demo attendance mode</button>
                    </form>
                @endif
            </section>
        @endif

        @if ($canManage)
            <div class="attendance-desk">
                <section class="panel stack attendance-check-in" aria-labelledby="attendance-check-in-title">
                    <div>
                        <h2 id="attendance-check-in-title">Check in a booking</h2>
                        <p id="attendance-code-help">Enter the member’s 6-digit code for today’s booking (MYT).</p>
                    </div>
                    <form class="attendance-check-in-form" method="POST" action="{{ route('attendance.check-in') }}">
                        @csrf
                        <div class="field">
                            <label for="attendance-reference">Booking code</label>
                            <input id="attendance-reference" name="reference" type="text"
                                   value="{{ is_string($oldReference) ? $oldReference : '' }}" placeholder="042817" required
                                   inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off"
                                   aria-describedby="attendance-code-help @error('reference') attendance-reference-error @enderror"
                                   @error('reference') aria-invalid="true" @enderror>
                            @error('reference')
                                <p class="field-error" id="attendance-reference-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <button class="button" type="submit">Record check-in</button>
                    </form>
                </section>

                <section class="panel stack attendance-missed" aria-labelledby="attendance-missed-title">
                    <div>
                        <h2 id="attendance-missed-title">Missed bookings</h2>
                        <p>The system checks for bookings that have passed their check-in deadline without an active check-in. Staff can also run the check now.</p>
                    </div>
                    <form method="POST" action="{{ route('attendance.process-missed') }}"
                          data-confirm-title="Check for missed bookings now?"
                          data-confirm="Bookings whose check-in period has ended without a check-in are marked No-show, and their remaining time is released."
                          data-confirm-button="Process missed bookings"
                          data-confirm-cancel="Not now"
                          data-confirm-tone="primary">
                        @csrf
                        <button class="button button--secondary" type="submit">Process missed bookings</button>
                    </form>
                </section>
            </div>
        @endif

        <section aria-labelledby="attendance-records-title">
            <div class="attendance-list-heading">
                <div>
                    <h2 id="attendance-records-title">{{ $archived ? 'Archived records' : 'Attendance records' }}</h2>
                    <p>{{ $records->total() }} {{ Str::plural('record', $records->total()) }} &middot; Times in MYT</p>
                </div>
                @if ($canManage)
                    <nav class="attendance-record-switch" aria-label="Attendance record views">
                        <a href="{{ route('attendance.index', $filterQuery) }}"
                           @if (! $archived) aria-current="page" @endif>Active</a>
                        <a href="{{ route('attendance.index', ['archived' => '1'] + $filterQuery) }}"
                           @if ($archived) aria-current="page" @endif>Archived</a>
                    </nav>
                @endif
            </div>

            <form class="panel attendance-filters" method="GET" action="{{ route('attendance.index') }}" aria-label="Filter attendance records">
                @if ($archived)
                    <input type="hidden" name="archived" value="1">
                @endif
                @if ($canManage)
                    <div class="field">
                        <label for="attendance-search">Booking code</label>
                        <input id="attendance-search" name="q" type="search" value="{{ $filters['q'] }}"
                               inputmode="numeric" pattern="[0-9]{1,6}" maxlength="6" placeholder="Find a code">
                    </div>
                    <div class="field">
                        <label for="attendance-filter-facility">Facility</label>
                        <select id="attendance-filter-facility" name="facility_id">
                            <option value="">All facilities</option>
                            @foreach ($facilities as $facility)
                                <option value="{{ $facility->id }}" @selected((string) $filters['facility_id'] === (string) $facility->id)>{{ $facility->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="field">
                    <label for="attendance-filter-date">Booking date</label>
                    <input id="attendance-filter-date" name="date" type="date" value="{{ $filters['date'] }}">
                </div>
                <div class="field">
                    <label for="attendance-filter-status">Status</label>
                    <select id="attendance-filter-status" name="status">
                        <option value="">All statuses</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="attendance-filter-actions">
                    <button class="button button--secondary" type="submit">Apply filters</button>
                    @if ($hasFilters)
                        <a href="{{ route('attendance.index', $archived ? ['archived' => '1'] : []) }}">Clear filters</a>
                    @endif
                </div>
            </form>

            @if ($records->isEmpty())
                <div class="panel attendance-empty">
                    <div>
                        @if ($hasFilters)
                            <h3>No matching attendance records</h3>
                            <p>Try changing the date, status or other filters.</p>
                        @else
                            <h3>{{ $archived ? 'No archived records' : 'No attendance records yet' }}</h3>
                            @unless ($archived)
                                <p>{{ $canManage ? 'Recorded check-ins and missed bookings will appear here.' : 'Your attendance will appear after a check-in or a missed booking is recorded.' }}</p>
                            @endunless
                        @endif
                    </div>
                    @if (! $canManage && ! $hasFilters)
                        <a class="button button--secondary" href="{{ route('bookings.index') }}">My bookings</a>
                    @endif
                </div>
            @else
                <ul class="attendance-record-list">
                    @foreach ($records as $record)
                        @php
                            $bookingTime = $record->booking->starts_at->setTimezone('Asia/Kuala_Lumpur');
                            $checkedInAt = $record->checked_in_at?->setTimezone('Asia/Kuala_Lumpur');
                            $checkedOutAt = $record->checked_out_at?->setTimezone('Asia/Kuala_Lumpur');
                        @endphp
                        <li>
                            <a class="attendance-record" href="{{ route('attendance.show', $record) }}">
                                <div class="attendance-record-identity">
                                    <p class="attendance-reference">Code {{ $record->booking->booking_code }}</p>
                                    <h3>{{ $record->booking->facility->name }}</h3>
                                    <p>
                                        <time datetime="{{ $bookingTime->toDateString() }}">{{ $bookingTime->format('D, j M Y') }}</time>
                                        @if ($canManage)
                                            &middot; {{ $record->booking->user->name }}
                                        @endif
                                    </p>
                                </div>
                                <dl class="attendance-record-times">
                                    <div>
                                        <dt>Check-in</dt>
                                        <dd>{{ $checkedInAt?->format('H:i') ?? '—' }}</dd>
                                    </div>
                                    <div>
                                        <dt>Check-out</dt>
                                        <dd>{{ $checkedOutAt?->format('H:i') ?? '—' }}</dd>
                                    </div>
                                </dl>
                                @include('attendance._status', ['status' => $record->status])
                                <span class="attendance-record-action">View details <span aria-hidden="true">&rarr;</span></span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($records->hasPages())
                <nav class="pagination" aria-label="Attendance record pages">
                    <span>Page {{ $records->currentPage() }} of {{ $records->lastPage() }}</span>
                    <div class="actions">
                        @if ($records->previousPageUrl())
                            <a class="button button--secondary" href="{{ $records->previousPageUrl() }}">Previous</a>
                        @endif
                        @if ($records->nextPageUrl())
                            <a class="button button--secondary" href="{{ $records->nextPageUrl() }}">Next</a>
                        @endif
                    </div>
                </nav>
            @endif
        </section>
    </div>
@endsection

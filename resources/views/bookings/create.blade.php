{{--
    Author: Goh Jia Zhe
    Module: Booking Management
--}}
@extends('facilities.layout')

@section('title', 'New booking')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/booking-pages.css') }}">
    <link rel="stylesheet" href="{{ asset('css/booking-timeline.css') }}">
@endpush

@push('scripts')
    <script src="{{ asset('js/booking-timeline.js') }}" defer></script>
@endpush

@section('content')
    <div class="booking-form-page booking-create">
        <p class="back-link"><a href="{{ route('bookings.index') }}">Back to my bookings</a></p>

        <header class="booking-hero booking-create-hero">
            <div>
                <h1>New booking</h1>
                <p>Choose a facility and date, then select a time to book.</p>
            </div>
        </header>

        @if ($facilities->isEmpty())
            <div class="panel booking-empty">
                <p>No facilities are available for booking.</p>
                <a class="button button--secondary" href="{{ route('facilities.index') }}">Browse facilities</a>
            </div>
        @else
            @if ($demoMode)
                @php
                    $demoFacility = old('demo_facility_id', $selectedFacility?->id);
                    $demoLength = old('demo_minutes', 30);
                @endphp
                <section class="panel booking-demo" aria-labelledby="booking-demo-title">
                    <div>
                        <span class="booking-demo-badge">Demo mode</span>
                        <h2 id="booking-demo-title">Start a booking now</h2>
                        <p>For presentations: the booking starts at the current minute, so staff can check it in straight away. Every other booking rule still applies.</p>
                    </div>
                    <form class="booking-demo-form" method="POST" action="{{ route('bookings.start-now') }}"
                          data-confirm-title="Start a demo booking now?"
                          data-confirm="The booking starts at the current minute, so it cannot be cancelled. Staff can check it in straight away."
                          data-confirm-button="Start now"
                          data-confirm-cancel="Not now"
                          data-confirm-tone="primary">
                        @csrf
                        <div class="field">
                            <label for="booking-demo-facility">Facility</label>
                            <select id="booking-demo-facility" name="demo_facility_id" required
                                    @error('demo_facility_id') aria-invalid="true" aria-describedby="booking-demo-facility-error" @enderror>
                                @foreach ($facilities as $facility)
                                    <option value="{{ $facility->id }}" @selected((string) $demoFacility === (string) $facility->id)>{{ $facility->name }}</option>
                                @endforeach
                            </select>
                            @error('demo_facility_id')
                                <p class="field-error" id="booking-demo-facility-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="field">
                            <label for="booking-demo-minutes">Length</label>
                            <select id="booking-demo-minutes" name="demo_minutes" required
                                    @error('demo_minutes') aria-invalid="true" aria-describedby="booking-demo-minutes-error" @enderror>
                                @foreach ($demoMinutes as $minutes)
                                    <option value="{{ $minutes }}" @selected((string) $demoLength === (string) $minutes)>{{ $minutes }} minutes</option>
                                @endforeach
                            </select>
                            @error('demo_minutes')
                                <p class="field-error" id="booking-demo-minutes-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <button class="button" type="submit">Start now</button>
                    </form>
                    @error('demo')
                        <p class="booking-demo-error" role="alert">{{ $message }}</p>
                    @enderror
                </section>
            @endif

            <div class="panel stack booking-form" data-booking-timeline="{{ route('bookings.timeline', absolute: false) }}">
                <form class="booking-timeline-filters" method="GET" action="{{ route('bookings.create') }}" data-booking-filters>
                    <div class="field">
                        <label for="booking-facility">Facility</label>
                        <select id="booking-facility" name="facility_id" required
                                @error('facility_id') aria-invalid="true" aria-describedby="booking-facility-error" @enderror>
                            <option value="">Choose a facility</option>
                            @foreach ($facilities as $facility)
                                <option value="{{ $facility->id }}" data-facility-name="{{ $facility->name }}"
                                        @selected($selectedFacility?->id === $facility->id)>
                                    {{ $facility->name }} — {{ $facility->location }}
                                </option>
                            @endforeach
                        </select>
                        @error('facility_id')
                            <p class="field-error" id="booking-facility-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="field">
                        <label for="booking-date">Date</label>
                        <input id="booking-date" name="date" type="date" value="{{ $defaults['date'] }}"
                               min="{{ now('Asia/Kuala_Lumpur')->toDateString() }}" required
                               @error('date') aria-invalid="true" aria-describedby="booking-date-error" @enderror>
                        @error('date')
                            <p class="field-error" id="booking-date-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <noscript><button class="button button--secondary" type="submit">Show times</button></noscript>
                </form>

                <form class="stack booking-timeline-form" method="POST" action="{{ route('bookings.store') }}" data-booking-form>
                    @csrf
                    <input type="hidden" name="facility_id" value="{{ $selectedFacility?->id }}">
                    <input type="hidden" name="date" value="{{ $defaults['date'] }}">
                    <input type="hidden" name="start_time" disabled>

                    <div class="booking-timeline-layout">
                        <section class="booking-timeline-board" aria-labelledby="booking-times-title">
                            <div class="booking-timeline-heading">
                                <h2 id="booking-times-title">Time slots <span>MYT</span></h2>
                                <ul class="booking-slot-legend" aria-label="Time slot status">
                                    <li class="booking-slot--available">Available</li>
                                    <li class="booking-slot--booked">Booked</li>
                                    <li class="booking-slot--unavailable">Unavailable</li>
                                </ul>
                            </div>

                            <p class="booking-slot-message" data-booking-load-message role="status" hidden></p>
                            <button class="button button--secondary booking-slot-retry" type="button" data-booking-retry hidden>Try again</button>
                            <div class="booking-timeline-loading" data-booking-loading aria-hidden="true" hidden>
                                @for ($placeholder = 0; $placeholder < 8; $placeholder++)
                                    <span class="booking-slot-skeleton"></span>
                                @endfor
                            </div>
                            <div data-booking-slots>
                                @include('bookings._timeline')
                            </div>
                        </section>

                        <aside class="booking-selection-panel" data-booking-summary aria-labelledby="booking-summary-title">
                            <div class="booking-selection-heading">
                                <span class="booking-selection-clock" aria-hidden="true"></span>
                                <h2 id="booking-summary-title">Booking summary</h2>
                            </div>
                            <dl class="booking-selection-meta">
                                <div>
                                    <dt>Facility</dt>
                                    <dd data-booking-summary-facility>{{ $selectedFacility?->name }}</dd>
                                </div>
                                <div>
                                    <dt>Date</dt>
                                    <dd data-booking-summary-date>{{ \Carbon\CarbonImmutable::parse($defaults['date'])->format('D, j M Y') }}</dd>
                                </div>
                            </dl>
                            <p class="booking-selection-time" data-booking-selection aria-live="polite">Select an available time slot.</p>
                            <span class="booking-selection-duration" data-booking-duration hidden></span>
                            <div class="field booking-end-control" data-booking-end-control hidden>
                                <label for="booking-end">End time</label>
                                <select name="end_time" id="booking-end" disabled></select>
                            </div>
                            <button class="button" type="submit" @disabled(! collect($timeline['slots'])->contains('status', 'available'))>Book facility</button>
                        </aside>
                    </div>
                </form>
            </div>
        @endif
    </div>
@endsection

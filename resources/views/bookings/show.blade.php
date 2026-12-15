{{--
    Author: Goh Jia Zhe
    Module: Booking Management
--}}
@extends('facilities.layout')

@section('title', 'Booking details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/booking-pages.css') }}">
@endpush

@section('content')
    @php
        $start = $booking->starts_at->setTimezone('Asia/Kuala_Lumpur');
        $end = $booking->ends_at->setTimezone('Asia/Kuala_Lumpur');
        $bookingSummary = $booking->facility->name.' · '.$start->format('D, j M Y').' · '.$start->format('H:i').'–'.$end->format('H:i').' MYT';
    @endphp

    <div class="booking-form-page">
        <p class="back-link"><a href="{{ route('bookings.index') }}">{{ $viewsAll ? 'Back to bookings' : 'Back to my bookings' }}</a></p>

        <header class="booking-hero">
            <div>
                <h1>{{ $booking->facility->name }}</h1>
            </div>
            <span class="booking-status booking-status--{{ $booking->status->value }}">{{ $booking->status->label() }}</span>
        </header>

        <section class="panel booking-identity" aria-label="Member and booking code">
            <div>
                <span class="booking-identity-label">Booked by</span>
                <strong class="booking-identity-name">{{ $booking->user->name }}</strong>
                @if ($viewsAll)
                    <span class="booking-identity-note">{{ $booking->user->email }}</span>
                @endif
            </div>
            <div class="booking-identity-code">
                <span class="booking-identity-label">Booking code</span>
                <strong class="booking-identity-value">{{ $booking->booking_code }}</strong>
                @if ($awaitsCheckIn)
                    <span class="booking-identity-note">
                        {{ $viewsAll ? 'Enter this code on the Attendance page to check the member in.' : 'Show this code to facility staff when you arrive to check in.' }}
                    </span>
                @endif
            </div>
        </section>

        <section class="panel stack booking-detail" aria-labelledby="booking-summary-title">
            <h2 id="booking-summary-title">Booking details</h2>
            <dl class="booking-detail-grid">
                <div>
                    <dt>Date</dt>
                    <dd><time datetime="{{ $start->toDateString() }}">{{ $start->format('l, j M Y') }}</time></dd>
                </div>
                <div>
                    <dt>Time (MYT)</dt>
                    <dd>
                        <time datetime="{{ $start->toIso8601String() }}">{{ $start->format('H:i') }}</time>
                        to
                        <time datetime="{{ $end->toIso8601String() }}">{{ $end->format('H:i') }}</time>
                    </dd>
                </div>
                <div>
                    <dt>Location</dt>
                    <dd>{{ $booking->facility->location }}</dd>
                </div>
                <div>
                    <dt>Facility type</dt>
                    <dd>{{ $booking->facility->category->name }}</dd>
                </div>
                @if ($booking->cancelled_at)
                    <div>
                        <dt>Cancelled at (MYT)</dt>
                        <dd>{{ $booking->cancelled_at->setTimezone('Asia/Kuala_Lumpur')->format('j M Y, H:i') }}</dd>
                    </div>
                @endif
                @if ($booking->cancellation_reason)
                    <div class="booking-detail-wide">
                        <dt>Cancelled by facility staff because</dt>
                        <dd>{{ $booking->cancellation_reason }}</dd>
                    </div>
                @endif
                @if ($booking->no_show_at)
                    <div>
                        <dt>Marked as no-show (MYT)</dt>
                        <dd>{{ $booking->no_show_at->setTimezone('Asia/Kuala_Lumpur')->format('j M Y, H:i') }}</dd>
                    </div>
                @endif
                @if ($booking->completed_at)
                    <div>
                        <dt>Completed at check-out (MYT)</dt>
                        <dd>{{ $booking->completed_at->setTimezone('Asia/Kuala_Lumpur')->format('j M Y, H:i') }}</dd>
                    </div>
                @endif
                @if ($booking->attendanceRecord)
                    <div>
                        <dt>Attendance</dt>
                        <dd><a href="{{ route('attendance.show', $booking->attendanceRecord) }}">{{ $booking->attendanceRecord->status->label() }}</a></dd>
                    </div>
                @endif
            </dl>

            @if ($canCancel)
                <div class="booking-form-footer">
                    <p>Cancelling releases the reserved time.</p>
                    <form method="POST" action="{{ route('bookings.cancel', $booking) }}"
                          data-confirm-title="Cancel this booking?"
                          data-confirm="The reserved time is released so other members can book it. A cancelled booking cannot be restored."
                          data-confirm-detail="{{ $bookingSummary }}"
                          data-confirm-button="Cancel booking"
                          data-confirm-cancel="Keep booking">
                        @csrf
                        @method('PATCH')
                        <button class="button button--danger" type="submit">Cancel booking</button>
                    </form>
                </div>
            @elseif ($canRemove)
                <div class="booking-form-footer">
                    <p>Deleting hides this cancelled booking from your list.</p>
                    <form method="POST" action="{{ route('bookings.destroy', $booking) }}"
                          data-confirm-title="Delete this cancelled booking?"
                          data-confirm="It is removed from your booking list. This cannot be undone."
                          data-confirm-detail="{{ $bookingSummary }}"
                          data-confirm-button="Delete booking"
                          data-confirm-cancel="Keep it">
                        @csrf
                        @method('DELETE')
                        <button class="button button--danger" type="submit">Delete booking</button>
                    </form>
                </div>
            @endif
        </section>
    </div>
@endsection

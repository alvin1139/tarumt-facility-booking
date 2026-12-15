{{--
    Author: Wilson Tey
    Module: Booking Reports
--}}
@php
    $summary = $snapshot['summary'];
    $facilities = $snapshot['facilities'];
    $bookingStatuses = \App\Enums\BookingStatus::cases();
    // Reports saved before a status existed have no count for it, so a missing count is shown as 0.
    $statusCount = static fn (array $counts, \App\Enums\BookingStatus $status): int => $counts[$status->value] ?? 0;
    $largestStatusTotal = max([1, ...array_map(static fn ($status): int => $statusCount($summary, $status), $bookingStatuses)]);
    $tickIntervals = min(4, $largestStatusTotal);
    $tickStep = (int) ceil($largestStatusTotal / $tickIntervals);
    $axisMaximum = $tickStep * $tickIntervals;
    $largestFacilityTotal = max([1, ...array_column($facilities, 'total')]);
    $zone = 'Asia/Kuala_Lumpur';
@endphp

<section aria-labelledby="report-summary-title">
    <div class="report-section-heading">
        <h2 id="report-summary-title">Report summary</h2>
    </div>

    <dl class="report-metrics">
        <div class="report-metric report-metric--total">
            <dt>Total bookings</dt>
            <dd>{{ number_format($summary['total']) }}</dd>
        </div>
        @foreach ($bookingStatuses as $status)
            <div class="report-metric report-tone--{{ $status->value }}">
                <dt>{{ $status->label() }}</dt>
                <dd>{{ number_format($statusCount($summary, $status)) }}</dd>
            </div>
        @endforeach
        <div class="report-metric report-metric--check-ins">
            <dt>Recorded check-ins</dt>
            <dd>{{ number_format($summary['checked_in']) }}</dd>
        </div>
    </dl>
</section>

<div class="report-charts">
    <section class="panel report-chart report-chart--status" aria-labelledby="report-status-title">
        <h2 id="report-status-title">Bookings by status</h2>
        <div class="report-column-chart">
            <div class="report-column-guides" aria-hidden="true">
                @for ($tick = 0; $tick <= $tickIntervals; $tick++)
                    <div class="report-column-guide" style="--tick-position: {{ $tick / $tickIntervals * 100 }}%">
                        <span>{{ number_format($tick * $tickStep) }}</span>
                    </div>
                @endfor
            </div>
            <ul class="report-column-list" aria-label="Booking counts by status">
                @foreach ($bookingStatuses as $status)
                    @php
                        $count = $statusCount($summary, $status);
                        $barHeight = $count / $axisMaximum * 100;
                    @endphp
                    <li class="report-tone--{{ $status->value }}" style="--column-height: {{ $barHeight }}%">
                        <div class="report-column-plot">
                            <span class="report-column-fill" aria-hidden="true"></span>
                            <strong class="report-column-value">{{ number_format($count) }}</strong>
                        </div>
                        <span class="report-column-label">{{ $status->label() }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    <section class="panel report-chart report-chart--facilities" aria-labelledby="report-facilities-title">
        <h2 id="report-facilities-title">Bookings by facility</h2>
        @if ($facilities === [])
            <p class="report-muted">No matching bookings for the selected dates and filters.</p>
        @else
            <ul class="report-chart-legend" aria-label="Facility chart statuses">
                @foreach ($bookingStatuses as $status)
                    <li class="report-tone--{{ $status->value }}">{{ $status->label() }}</li>
                @endforeach
            </ul>
            <ul class="report-chart-list">
                @foreach ($facilities as $facility)
                    <li>
                        <div class="report-chart-label">
                            <span>{{ $facility['name'] }}</span>
                            <strong>{{ number_format($facility['total']) }}</strong>
                        </div>
                        <div class="report-chart-track" aria-hidden="true">
                            @foreach ($bookingStatuses as $status)
                                @php
                                    $share = $statusCount($facility, $status) / $largestFacilityTotal * 100;
                                @endphp
                                <span class="report-chart-bar report-tone--{{ $status->value }}" style="--bar-width: {{ $share }}%"></span>
                            @endforeach
                        </div>
                        <p class="report-chart-breakdown">
                            @foreach ($bookingStatuses as $status)
                                <span>{{ $status->label() }} {{ number_format($statusCount($facility, $status)) }}</span>
                            @endforeach
                        </p>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>

<section id="report-records" aria-labelledby="report-records-title">
    <div class="report-section-heading">
        <h2 id="report-records-title">Booking records</h2>
        <p>{{ number_format($rows->total()) }} {{ Str::plural('record', $rows->total()) }} &middot; Times in MYT</p>
    </div>

    @if ($rows->isEmpty())
        <div class="panel report-empty">
            <h3>{{ $rows->total() === 0 ? 'No matching bookings' : 'No bookings on this page' }}</h3>
            @if ($rows->total() === 0)
                <p>{{ $preview ? 'Choose another period or adjust the filters.' : 'Edit the report to try a different date range or filter.' }}</p>
            @endif
        </div>
    @else
        <div class="panel report-table-panel">
            <div class="report-table-scroll" tabindex="0" role="region" aria-labelledby="report-records-title">
                <table class="report-table" aria-labelledby="report-records-title">
                    <thead>
                        <tr>
                            <th scope="col">Booking code</th>
                            <th scope="col">Facility</th>
                            <th scope="col">Booked session</th>
                            <th scope="col">Booking status</th>
                            <th scope="col">Attendance</th>
                            <th scope="col">Check-in</th>
                            <th scope="col">Check-out</th>
                            <th scope="col">Usage</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php
                                $bookingStatus = \App\Enums\BookingStatus::from($row['status']);
                                $attendanceStatus = $row['attendance_status'] === null
                                    ? null
                                    : \App\Enums\AttendanceStatus::from($row['attendance_status']);
                                $startsAt = \Carbon\CarbonImmutable::parse($row['starts_at'])->setTimezone($zone);
                                $endsAt = \Carbon\CarbonImmutable::parse($row['ends_at'])->setTimezone($zone);
                                $checkInAt = $row['check_in_at'] === null
                                    ? null
                                    : \Carbon\CarbonImmutable::parse($row['check_in_at'])->setTimezone($zone);
                                $checkOutAt = $row['check_out_at'] === null
                                    ? null
                                    : \Carbon\CarbonImmutable::parse($row['check_out_at'])->setTimezone($zone);
                            @endphp
                            <tr>
                                <th scope="row" class="report-booking-code">{{ $row['booking_code'] }}</th>
                                <td class="report-table-facility">{{ $row['facility'] }}</td>
                                <td class="report-table-time">
                                    <time datetime="{{ $row['booking_date'] }}">{{ $startsAt->format('j M Y') }}</time>
                                    <span>{{ $startsAt->format('H:i') }}–{{ $endsAt->format('H:i') }}</span>
                                </td>
                                <td>
                                    <span class="report-status report-tone--{{ $bookingStatus->value }}">{{ $bookingStatus->label() }}</span>
                                </td>
                                <td>
                                    @if ($attendanceStatus)
                                        <span class="report-status report-tone--{{ $attendanceStatus->value }}">{{ $attendanceStatus->label() }}</span>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="report-table-time">
                                    @if ($checkInAt)
                                        <time datetime="{{ $checkInAt->toIso8601String() }}">{{ $checkInAt->format('j M Y') }}<span>{{ $checkInAt->format('H:i:s') }}</span></time>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="report-table-time">
                                    @if ($checkOutAt)
                                        <time datetime="{{ $checkOutAt->toIso8601String() }}">{{ $checkOutAt->format('j M Y') }}<span>{{ $checkOutAt->format('H:i:s') }}</span></time>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="report-table-time">{{ $row['usage_minutes'] === null ? '—' : $row['usage_minutes'].' min' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{ $rows->links() }}
</section>

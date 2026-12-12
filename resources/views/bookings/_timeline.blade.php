{{--
    Author: Goh Jia Zhe
    Module: Booking Management
--}}
@php
    $statusLabels = [
        'available' => 'Available',
        'booked' => 'Booked',
        'closed' => 'Closed',
        'past' => 'Past',
        'unavailable' => 'Unavailable',
    ];
@endphp

@if ($timeline['message'])
    <p class="booking-slot-message">{{ $timeline['message'] }}</p>
@endif

@if ($timeline['closures'])
    <section class="booking-closure-notices" aria-labelledby="booking-closures-title">
        <h3 id="booking-closures-title">Temporary closures</h3>
        <ul>
            @foreach ($timeline['closures'] as $closure)
                <li>
                    <span class="booking-closure-time">
                        {{ $closure['start'] === '00:00' && $closure['end'] === '24:00'
                            ? 'All day'
                            : $closure['start'].'–'.$closure['end'] }}
                    </span>
                    <span>{{ $closure['reason'] }}</span>
                </li>
            @endforeach
        </ul>
    </section>
@endif

@if ($timeline['slots'])
    @php
        $slots = $timeline['slots'];
        $slotGroups = [];
        $segments = [];
        $previousEnd = null;
        $minutesSinceMidnight = static function (string $time): int {
            [$hour, $minute] = explode(':', $time);

            return (int) $hour * 60 + (int) $minute;
        };

        foreach ($slots as $index => $slot) {
            $start = $minutesSinceMidnight($slot['start']);
            $end = $minutesSinceMidnight($slot['end']);
            $period = match (true) {
                $start < 12 * 60 => 'Morning',
                $start < 17 * 60 => 'Afternoon',
                default => 'Evening',
            };
            $slot['enter_delay'] = min($index * 14, 160);
            $slotGroups[$period][] = $slot;

            if ($previousEnd !== null && $previousEnd < $start) {
                $segments[] = ['status' => 'gap', 'minutes' => $start - $previousEnd];
            }

            $lastSegment = array_key_last($segments);
            if ($lastSegment !== null && $segments[$lastSegment]['status'] === $slot['status']) {
                $segments[$lastSegment]['minutes'] += $end - $start;
            } else {
                $segments[] = ['status' => $slot['status'], 'minutes' => $end - $start];
            }
            $previousEnd = $end;
        }

        $opensAt = $slots[0]['start'];
        $closesAt = $slots[array_key_last($slots)]['end'];
    @endphp

    <div class="booking-timeline-overview" aria-hidden="true">
        <div class="booking-timeline-track">
            @foreach ($segments as $segment)
                <span class="booking-timeline-segment booking-slot--{{ $segment['status'] }}"
                      style="--segment-minutes: {{ $segment['minutes'] }}"></span>
            @endforeach
        </div>
        <div class="booking-timeline-axis">
            <time datetime="{{ $opensAt }}">{{ $opensAt }}</time>
            <time datetime="{{ $closesAt }}">{{ $closesAt }}</time>
        </div>
    </div>

    <fieldset class="booking-slot-groups" aria-label="Time slots">
        @foreach ($slotGroups as $period => $periodSlots)
            <div class="booking-slot-section">
                <h3 class="booking-slot-section-heading">{{ $period }}</h3>
                <div class="booking-slot-grid">
                    @foreach ($periodSlots as $slot)
                        @php
                            $available = $slot['status'] === 'available';
                            $selected = $available
                                && $defaults['start_time'] === $slot['start']
                                && in_array($defaults['end_time'], $slot['end_times'], true);
                        @endphp
                        <label class="booking-slot booking-slot--{{ $slot['status'] }}" data-slot-status="{{ $slot['status'] }}"
                               style="--slot-enter-delay: {{ $slot['enter_delay'] }}ms">
                            <input type="radio" name="slot" value="{{ $slot['start'] }}/{{ $slot['end'] }}"
                                   @disabled(! $available) @checked($selected)
                                   @if ($available) required data-end-times="{{ implode(',', $slot['end_times']) }}" @endif
                                   @if ($selected) data-selected-end="{{ $defaults['end_time'] }}" @endif>
                            <span class="booking-slot-time">{{ $slot['start'] }}–{{ $slot['end'] }}</span>
                            <span class="booking-slot-status">{{ $statusLabels[$slot['status']] }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
        @endforeach
    </fieldset>
@endif

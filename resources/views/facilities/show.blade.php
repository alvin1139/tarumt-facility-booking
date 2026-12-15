{{--
    Author: Alvin Tey
    Module: Facility Management
--}}
@extends('facilities.layout')

@section('title', $facility->name)

@push('scripts')
    @can('manage-facilities')
        <script src="{{ asset('js/facility-schedule-days.js') }}" defer></script>
    @endcan
@endpush

@section('content')
    @php
        $daysOfWeek = \App\Models\OpeningSchedule::DAYS_OF_WEEK;
        $activeForm = old('_form');
        $oldValue = static function (string $field): string {
            $value = old($field);

            return is_scalar($value) ? (string) $value : '';
        };
    @endphp

    <p class="back-link facility-back-link"><a href="{{ route('facilities.index') }}">Back to facilities</a></p>

    <header class="facility-detail-hero">
        <div class="facility-detail-heading">
            <div>
                <span class="category-label">{{ $facility->category->name }}</span>
                <h1>{{ $facility->name }}</h1>
            </div>
            <div class="actions">
                @can('make-bookings')
                    <a class="button" href="{{ route('bookings.create', ['facility' => $facility->id]) }}">Book this facility</a>
                @endcan
                @can('manage-facilities')
                    <a class="button button--secondary" href="{{ route('facilities.edit', $facility) }}">Edit facility</a>
                    <form method="POST" action="{{ route('facilities.destroy', $facility) }}"
                          data-confirm-title="Delete this facility?"
                          data-confirm="Members can no longer find or book it. A facility that still has confirmed bookings cannot be deleted."
                          data-confirm-detail="{{ $facility->name }} · {{ $facility->location }}"
                          data-confirm-button="Delete facility"
                          data-confirm-cancel="Keep facility">
                        @csrf
                        @method('DELETE')
                        <button class="button button--danger" type="submit">Delete facility</button>
                    </form>
                @endcan
            </div>
        </div>

        <dl class="facility-detail-meta">
            <div>
                <dt>Location</dt>
                <dd>{{ $facility->location }}</dd>
            </div>
            <div>
                <dt>Capacity</dt>
                <dd>{{ $facility->capacity }} people</dd>
            </div>
        </dl>
    </header>

    <div class="details-grid facility-detail-panels">
        <section class="panel stack facility-detail-panel" aria-labelledby="hours-title">
            <div class="facility-section-heading">
                <h2 id="hours-title">Opening hours</h2>
                <p>Weekly opening times in MYT.</p>
            </div>

            @forelse ($facility->openingSchedules as $schedule)
                <div class="record facility-detail-record">
                    <div class="facility-record-summary">
                        <p class="record-title">{{ $daysOfWeek[$schedule->day_of_week] }}</p>
                        <p>{{ substr((string) $schedule->opens_at, 0, 5) }} to {{ substr((string) $schedule->closes_at, 0, 5) }}</p>
                    </div>

                    @can('manage-facilities')
                        <details class="record-editor" @if ($activeForm === 'schedule-'.$schedule->id) open @endif>
                            <summary>Edit opening hours</summary>
                            <form class="stack" method="POST" action="{{ route('openingSchedules.update', [$facility, $schedule]) }}">
                                @csrf
                                @method('PATCH')
                                @include('facilities._schedule-fields', ['schedule' => $schedule])
                                <div class="actions">
                                    <button class="button" type="submit">Save changes</button>
                                </div>
                            </form>
                            <form method="POST" action="{{ route('openingSchedules.destroy', [$facility, $schedule]) }}"
                                  data-confirm-title="Delete these opening hours?"
                                  data-confirm="Members can no longer book the facility during these hours. The change is refused if it affects confirmed bookings."
                                  data-confirm-detail="{{ $daysOfWeek[$schedule->day_of_week] }} · {{ substr((string) $schedule->opens_at, 0, 5) }} to {{ substr((string) $schedule->closes_at, 0, 5) }}"
                                  data-confirm-button="Delete opening hours"
                                  data-confirm-cancel="Keep opening hours">
                                @csrf
                                @method('DELETE')
                                <button class="button button--danger" type="submit">Delete opening hours</button>
                            </form>
                        </details>
                    @endcan
                </div>
            @empty
                <p class="empty-state facility-detail-empty">No opening hours have been set.</p>
            @endforelse

            @can('manage-facilities')
                <details class="record-editor facility-record-add" @if ($activeForm === 'schedule-new') open @endif>
                    <summary>Add opening hours</summary>
                    <form class="stack" method="POST" action="{{ route('openingSchedules.store', $facility) }}">
                        @csrf
                        @include('facilities._schedule-fields', ['schedule' => null])
                        <div class="actions">
                            <button class="button" type="submit">Add opening hours</button>
                        </div>
                    </form>
                </details>
            @endcan
        </section>

        <section class="panel stack facility-detail-panel" aria-labelledby="closures-title">
            <div class="facility-section-heading">
                <h2 id="closures-title">Temporary closures</h2>
                <p>Periods when the facility cannot be used.</p>
            </div>

            @forelse ($facility->unavailablePeriods as $period)
                <div class="record facility-detail-record">
                    <div class="facility-record-summary">
                        <p class="record-title">{{ $period->reason }}</p>
                        <p>
                            {{ $period->starts_at->copy()->setTimezone('Asia/Kuala_Lumpur')->format('j M Y, H:i') }}
                            to
                            {{ $period->ends_at->copy()->setTimezone('Asia/Kuala_Lumpur')->format('j M Y, H:i') }}
                        </p>
                    </div>

                    @can('manage-facilities')
                        <details class="record-editor" @if ($activeForm === 'closure-'.$period->id) open @endif>
                            <summary>Edit closure</summary>
                            <form class="stack" method="POST" action="{{ route('unavailablePeriods.update', [$facility, $period]) }}">
                                @csrf
                                @method('PATCH')
                                @include('facilities._closure-fields', ['period' => $period])
                                <div class="actions">
                                    <button class="button" type="submit">Save changes</button>
                                </div>
                            </form>
                            <form method="POST" action="{{ route('unavailablePeriods.destroy', [$facility, $period]) }}"
                                  data-confirm-title="Delete this closure?"
                                  data-confirm="Members can book this period again, within opening hours. Bookings that were cancelled for this closure stay cancelled."
                                  data-confirm-detail="{{ $period->reason }} · {{ $period->starts_at->copy()->setTimezone('Asia/Kuala_Lumpur')->format('j M Y, H:i') }} to {{ $period->ends_at->copy()->setTimezone('Asia/Kuala_Lumpur')->format('j M Y, H:i') }}"
                                  data-confirm-button="Delete closure"
                                  data-confirm-cancel="Keep closure">
                                @csrf
                                @method('DELETE')
                                <button class="button button--danger" type="submit">Delete closure</button>
                            </form>
                        </details>
                    @endcan
                </div>
            @empty
                <p class="empty-state facility-detail-empty">No temporary closures have been recorded.</p>
            @endforelse

            @can('manage-facilities')
                <details class="record-editor facility-record-add" @if ($activeForm === 'closure-new') open @endif>
                    <summary>Add closure</summary>
                    <form class="stack" method="POST" action="{{ route('unavailablePeriods.store', $facility) }}">
                        @csrf
                        @include('facilities._closure-fields', ['period' => null])
                        <div class="actions">
                            <button class="button" type="submit">Add closure</button>
                        </div>
                    </form>
                </details>
            @endcan
        </section>
    </div>
@endsection

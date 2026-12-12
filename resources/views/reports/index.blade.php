{{--
    Author: Wilson Tey
    Module: Booking Reports
--}}
@extends('facilities.layout')

@section('title', 'Booking Reports')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/report-pages.css') }}">
    <link rel="stylesheet" href="{{ asset('css/report-charts.css') }}">
    <link rel="stylesheet" href="{{ asset('css/report-dashboard.css') }}">
@endpush

@section('content')
    @php
        $previewStart = $preview->starts_on;
        $previewEnd = $preview->ends_on;
        $selectedFacility = $facilities->firstWhere('id', $preview->facility_id);
        $selectedStatus = $preview->booking_status;
        $filters = array_filter([
            'facility_id' => $preview->facility_id,
            'booking_status' => $selectedStatus?->value,
        ]);
        $hasPreview = $previewError === null && $preview->results !== null && $rows !== null;
    @endphp

    <div class="reports-page report-dashboard">
        <header class="report-hero">
            <h1>Booking Reports</h1>
            <a class="button report-hero-button" href="#saved-reports">Saved reports</a>
        </header>

        <div class="panel report-dashboard-controls">
            <div class="report-dashboard-actions">
                <div class="report-range">
                    <nav class="report-periods" aria-label="Booking date range">
                        @foreach ($periods as $key => $preset)
                            <a href="{{ route('reports.index', ['period' => $key] + $filters) }}"
                               @if ($period === $key) aria-current="true" @endif>{{ $preset['label'] }}</a>
                        @endforeach
                    </nav>
                    <p class="report-active-scope">
                        @if (! $previewStart->isSameDay($previewEnd))
                            <time datetime="{{ $previewStart->toDateString() }}">{{ $previewStart->format($previewStart->year === $previewEnd->year ? 'j M' : 'j M Y') }}</time>
                            –
                        @endif
                        <time datetime="{{ $previewEnd->toDateString() }}">{{ $previewEnd->format('j M Y') }}</time>
                        <span>&middot; MYT</span>
                        @if ($selectedFacility)
                            <span>&middot; {{ $selectedFacility->name }}</span>
                        @endif
                        @if ($selectedStatus)
                            <span>&middot; {{ $selectedStatus->label() }}</span>
                        @endif
                    </p>
                </div>

                @if ($hasPreview)
                    <form method="POST" action="{{ route('reports.store') }}" class="report-quick-save">
                        @csrf
                        <input type="hidden" name="starts_on" value="{{ $previewStart->toDateString() }}">
                        <input type="hidden" name="ends_on" value="{{ $previewEnd->toDateString() }}">
                        @foreach ($filters as $name => $value)
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                        @endforeach
                        <button class="button" type="submit">Save report</button>
                    </form>
                @endif
            </div>

            <details class="report-custom-filters" @if ($period === 'custom' || $previewError !== null) open @endif>
                <summary>Custom filters</summary>
                <form method="GET" action="{{ route('reports.index') }}" class="report-dashboard-filter-form">
                    <input type="hidden" name="period" value="custom">
                    <div class="report-dashboard-filter-grid">
                        <div class="field">
                            <label for="preview-starts-on">From</label>
                            <input id="preview-starts-on" name="starts_on" type="date" required value="{{ $filterValues['starts_on'] }}">
                        </div>
                        <div class="field">
                            <label for="preview-ends-on">To</label>
                            <input id="preview-ends-on" name="ends_on" type="date" required value="{{ $filterValues['ends_on'] }}">
                        </div>
                        <div class="field">
                            <label for="preview-facility">Facility</label>
                            <select id="preview-facility" name="facility_id">
                                <option value="">All facilities</option>
                                @foreach ($facilities as $facility)
                                    <option value="{{ $facility->id }}" @selected($filterValues['facility_id'] === (string) $facility->id)>
                                        {{ $facility->name }}{{ $facility->trashed() ? ' (archived)' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label for="preview-status">Booking status</label>
                            <select id="preview-status" name="booking_status">
                                <option value="">All statuses</option>
                                @foreach ($statuses as $status)
                                    <option value="{{ $status->value }}" @selected($filterValues['booking_status'] === $status->value)>{{ $status->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="report-filter-actions">
                        <a href="{{ route('reports.index') }}">Reset</a>
                        <button class="button button--secondary" type="submit">Apply filters</button>
                    </div>
                </form>
            </details>
        </div>

        @if ($previewError !== null)
            <p class="notice notice--error" role="alert">{{ $previewError }}</p>
        @elseif ($hasPreview)
            @include('reports._results', ['snapshot' => $preview->results, 'rows' => $rows, 'preview' => true])
        @endif

        <section id="saved-reports" aria-labelledby="saved-reports-title">
            <div class="report-section-heading">
                <h2 id="saved-reports-title">Saved reports</h2>
                <p>{{ number_format($reports->total()) }} {{ Str::plural('report', $reports->total()) }}</p>
            </div>

            @if ($reports->isEmpty())
                <div class="panel report-empty">
                    <h3>No saved reports</h3>
                    <p>Use Save report to keep the current results.</p>
                </div>
            @else
                <ul class="report-list">
                    @foreach ($reports as $report)
                        @php
                            $startsOn = $report->starts_on->format('j M Y');
                            $endsOn = $report->ends_on->format('j M Y');
                            $generatedAt = $report->generated_at->setTimezone('Asia/Kuala_Lumpur');
                            $bookingCount = $report->results['summary']['total'];
                        @endphp

                        <li>
                            <a class="report-list-item" href="{{ route('reports.show', $report) }}">
                                <div class="report-list-title">
                                    <h3>{{ $report->name }}</h3>
                                    <p>
                                        {{ $startsOn }}@if ($startsOn !== $endsOn) – {{ $endsOn }}@endif
                                        &middot; {{ $report->facility?->name ?? 'All facilities' }}
                                        @if ($report->booking_status)
                                            &middot; {{ $report->booking_status->label() }}
                                        @endif
                                    </p>
                                </div>
                                <div class="report-list-count">
                                    <strong>{{ number_format($bookingCount) }}</strong>
                                    <span>{{ Str::plural('booking', $bookingCount) }}</span>
                                </div>
                                <div class="report-list-meta">
                                    <span>Generated <time datetime="{{ $generatedAt->toIso8601String() }}">{{ $generatedAt->format('j M Y, H:i') }} MYT</time></span>
                                    <span>Created by {{ $report->creator->name }}</span>
                                </div>
                                <span class="report-list-arrow" aria-hidden="true">&rarr;</span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                {{ $reports->links() }}
            @endif
        </section>
    </div>
@endsection

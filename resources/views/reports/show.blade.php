{{--
    Author: Wilson Tey
    Module: Booking Reports
--}}
@extends('facilities.layout')

@section('title', $report->name)

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/report-pages.css') }}">
    <link rel="stylesheet" href="{{ asset('css/report-charts.css') }}">
@endpush

@section('content')
    @php
        $zone = 'Asia/Kuala_Lumpur';
        $generatedAt = $report->generated_at->setTimezone($zone);
        $startsOn = $report->starts_on->format('j M Y');
        $endsOn = $report->ends_on->format('j M Y');
    @endphp

    <div class="reports-page">
        <p class="back-link"><a href="{{ route('reports.index') }}">Back to reports</a></p>

        <header class="report-hero">
            <div>
                <h1>{{ $report->name }}</h1>
                <p>
                    {{ $startsOn }}@if ($startsOn !== $endsOn) – {{ $endsOn }}@endif
                    &middot; {{ $report->facility?->name ?? 'All facilities' }}
                    &middot; {{ $report->booking_status?->label() ?? 'All statuses' }}
                </p>
            </div>
            <a class="button report-hero-button" href="{{ route('reports.export', $report) }}">Download CSV</a>
        </header>

        <div class="report-toolbar">
            <p>
                Generated <time datetime="{{ $generatedAt->toIso8601String() }}">{{ $generatedAt->format('j M Y, H:i') }} MYT</time>
                &middot; Created by {{ $report->creator->name }}
            </p>
            <div class="actions">
                <a class="button button--secondary" href="{{ route('reports.edit', $report) }}">Edit report</a>
                <form method="POST" action="{{ route('reports.regenerate', $report) }}"
                      data-confirm-title="Refresh this report?"
                      data-confirm="The results are rebuilt from the latest booking and attendance records and replace the figures saved now."
                      data-confirm-detail="{{ $report->name }}"
                      data-confirm-button="Refresh data"
                      data-confirm-cancel="Not now"
                      data-confirm-tone="primary">
                    @csrf
                    @method('PATCH')
                    <button class="button button--secondary" type="submit">Refresh data</button>
                </form>
                <form method="POST" action="{{ route('reports.destroy', $report) }}"
                      data-confirm-title="Delete this report?"
                      data-confirm="The saved report and its results are deleted permanently. The bookings themselves are not affected."
                      data-confirm-detail="{{ $report->name }}"
                      data-confirm-button="Delete report"
                      data-confirm-cancel="Keep report">
                    @csrf
                    @method('DELETE')
                    <button class="button button--danger" type="submit">Delete report</button>
                </form>
            </div>
        </div>

        @include('reports._results', ['snapshot' => $report->results, 'rows' => $rows, 'preview' => false])
    </div>
@endsection

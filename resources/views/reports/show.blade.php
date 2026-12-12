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
                <form method="POST" action="{{ route('reports.regenerate', $report) }}">
                    @csrf
                    @method('PATCH')
                    <button class="button button--secondary" type="submit">Refresh data</button>
                </form>
            </div>
        </div>

        @include('reports._results', ['snapshot' => $report->results, 'rows' => $rows, 'preview' => false])

        <details class="panel report-delete">
            <summary>Delete report</summary>
            <form method="POST" action="{{ route('reports.destroy', $report) }}">
                @csrf
                @method('DELETE')
                <p>Delete this saved report and its generated results?</p>
                <button class="button button--danger" type="submit">Confirm deletion</button>
            </form>
        </details>
    </div>
@endsection

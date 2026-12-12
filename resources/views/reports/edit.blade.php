{{--
    Author: Wilson Tey
    Module: Booking Reports
--}}
@extends('facilities.layout')

@section('title', 'Edit booking report')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/report-pages.css') }}">
@endpush

@section('content')
    <div class="reports-page report-form-page">
        <p class="back-link"><a href="{{ route('reports.show', $report) }}">Back to report</a></p>

        <header class="report-hero">
            <div>
                <h1>Edit booking report</h1>
                <p>{{ $report->name }}</p>
            </div>
        </header>

        <form class="panel stack report-form" method="POST" action="{{ route('reports.update', $report) }}">
            @csrf
            @method('PATCH')
            @include('reports._form')

            <p class="report-muted">Changing the date range or filters recalculates the report.</p>

            <div class="actions report-form-actions">
                <a class="button button--secondary" href="{{ route('reports.show', $report) }}">Cancel</a>
                <button class="button" type="submit">Save changes</button>
            </div>
        </form>
    </div>
@endsection

{{--
    Author: Wilson Tey
    Module: Booking Reports
--}}
@extends('facilities.layout')

@section('title', 'Create booking report')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/report-pages.css') }}">
@endpush

@section('content')
    <div class="reports-page report-form-page">
        <p class="back-link"><a href="{{ route('reports.index') }}">Back to reports</a></p>

        <header class="report-hero">
            <div>
                <h1>Create booking report</h1>
                <p>Choose which bookings to include in the saved report.</p>
            </div>
        </header>

        <form class="panel stack report-form" method="POST" action="{{ route('reports.store') }}">
            @csrf
            @include('reports._form')

            <div class="actions report-form-actions">
                <a class="button button--secondary" href="{{ route('reports.index') }}">Cancel</a>
                <button class="button" type="submit">Generate report</button>
            </div>
        </form>
    </div>
@endsection

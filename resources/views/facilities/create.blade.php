{{--
    Author: Alvin Tey
    Module: Facility Management
--}}
@extends('facilities.layout')

@section('title', 'Add facility')

@section('content')
    <div class="facility-form-page">
        <p class="back-link facility-back-link"><a href="{{ route('facilities.index') }}">Back to facilities</a></p>

        <header class="facility-form-heading">
            <h1>Add facility</h1>
            <p>Create a facility for students and staff to find in the directory.</p>
        </header>

        <form class="panel stack form-panel facility-edit-card" method="POST" action="{{ route('facilities.store') }}">
            @csrf
            @include('facilities._form', ['facility' => null])

            <div class="actions facility-form-actions">
                <a class="button button--secondary" href="{{ route('facilities.index') }}">Cancel</a>
                <button class="button" type="submit" @disabled($categories->isEmpty())>Add facility</button>
            </div>
        </form>
    </div>
@endsection

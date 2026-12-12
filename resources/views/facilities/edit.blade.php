{{--
    Author: Alvin Tey
    Module: Facility Management
--}}
@extends('facilities.layout')

@section('title', 'Edit facility')

@section('content')
    <div class="facility-form-page">
        <p class="back-link facility-back-link"><a href="{{ route('facilities.show', $facility) }}">Back to facility</a></p>

        <header class="facility-form-heading">
            <h1>Edit {{ $facility->name }}</h1>
            <p>Update the details shown in the facility directory.</p>
        </header>

        <form class="panel stack form-panel facility-edit-card" method="POST" action="{{ route('facilities.update', $facility) }}">
            @csrf
            @method('PUT')
            @include('facilities._form')

            <div class="actions facility-form-actions">
                <a class="button button--secondary" href="{{ route('facilities.show', $facility) }}">Cancel</a>
                <button class="button" type="submit" @disabled($categories->isEmpty())>Save changes</button>
            </div>
        </form>
    </div>
@endsection

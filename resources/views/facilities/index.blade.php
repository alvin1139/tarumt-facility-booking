{{--
    Author: Alvin Tey
    Module: Facility Management
--}}
@extends('facilities.layout')

@section('title', 'Facilities')

@section('content')
    @php
        $searchValue = request()->query('q');
        $categoryFilter = request()->query('category');
        $selectedCategory = is_scalar($categoryFilter) ? (string) $categoryFilter : '';
        $filtersApplied = (is_string($searchValue) && trim($searchValue) !== '') || $selectedCategory !== '';
    @endphp

    <header class="catalog-hero">
        <div class="catalog-hero-copy">
            <h1>Campus facilities</h1>
            <p>Browse courts and rooms, then check when your facility is open.</p>
        </div>
        <div class="catalog-hero-visual" aria-hidden="true"></div>
    </header>

    <form class="panel filter-bar" method="GET" action="{{ route('facilities.index') }}">
        <div class="field">
            <label for="facility-search">Facility name</label>
            <input id="facility-search" name="q" type="search" maxlength="100"
                   value="{{ is_string($searchValue) ? $searchValue : '' }}" placeholder="e.g. Badminton Court">
        </div>
        <div class="field">
            <label for="category-filter">Category</label>
            <select id="category-filter" name="category">
                <option value="">All categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected($selectedCategory === (string) $category->id)>
                        {{ $category->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="actions">
            <button class="button" type="submit">Search</button>
            @if ($filtersApplied)
                <a class="button button--secondary" href="{{ route('facilities.index') }}">Clear</a>
            @endif
        </div>
    </form>

    <section class="catalog-results" aria-labelledby="facility-list-title">
        <div class="catalog-heading">
            <div>
                <h2 id="facility-list-title">Facility directory</h2>
                <p>{{ $facilities->total() }} {{ Str::plural('facility', $facilities->total()) }} {{ $filtersApplied ? 'found' : 'listed' }}</p>
            </div>
            @can('manage-facilities')
                <a class="button" href="{{ route('facilities.create') }}"><span aria-hidden="true">+</span> Add facility</a>
            @endcan
        </div>

        @if ($facilities->isEmpty())
            <div class="panel catalog-empty">
                <p>{{ $filtersApplied ? 'No facilities match your search.' : 'No facilities have been added yet.' }}</p>
                @if ($filtersApplied)
                    <a class="button button--secondary" href="{{ route('facilities.index') }}">Clear filters</a>
                @endif
            </div>
        @else
            <ul class="catalog-list">
                @foreach ($facilities as $facility)
                    <li>
                        <a class="catalog-card" href="{{ route('facilities.show', $facility) }}"
                           aria-labelledby="facility-name-{{ $facility->id }} facility-action-{{ $facility->id }}">
                            <div class="catalog-card-title">
                                <span class="category-label">{{ $facility->category->name }}</span>
                                <h3 id="facility-name-{{ $facility->id }}">{{ $facility->name }}</h3>
                            </div>
                            <dl class="catalog-card-facts">
                                <div>
                                    <dt>Location</dt>
                                    <dd>{{ $facility->location }}</dd>
                                </div>
                                <div>
                                    <dt>Capacity</dt>
                                    <dd>{{ $facility->capacity }} {{ Str::plural('person', $facility->capacity) }}</dd>
                                </div>
                            </dl>
                            <span class="catalog-card-action" id="facility-action-{{ $facility->id }}">
                                View details <span aria-hidden="true">&rarr;</span>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($facilities->hasPages())
            <nav class="pagination" aria-label="Facility list pages">
                <span>Page {{ $facilities->currentPage() }} of {{ $facilities->lastPage() }}</span>
                <div class="actions">
                    @if ($facilities->previousPageUrl())
                        <a class="button button--secondary" href="{{ $facilities->previousPageUrl() }}">Previous</a>
                    @endif
                    @if ($facilities->nextPageUrl())
                        <a class="button button--secondary" href="{{ $facilities->nextPageUrl() }}">Next</a>
                    @endif
                </div>
            </nav>
        @endif
    </section>
@endsection

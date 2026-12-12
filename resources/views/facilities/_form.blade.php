{{--
    Author: Alvin Tey
    Module: Facility Management
--}}
@php
    $inputValue = static function (string $field, mixed $fallback = null): string {
        $value = old($field, $fallback);

        return is_scalar($value) ? (string) $value : '';
    };
    $selectedLocation = $inputValue('location', $facility?->location);
@endphp

<div class="form-grid">
    <div class="field">
        <label for="name">Name</label>
        <input id="name" name="name" type="text" maxlength="255" required
               value="{{ $inputValue('name', $facility?->name) }}"
               @error('name') aria-invalid="true" aria-describedby="facility-name-error" @enderror>
        @error('name')
            <p class="field-error" id="facility-name-error">{{ $message }}</p>
        @enderror
    </div>

    <div class="field">
        <label for="facility_category_id">Category</label>
        <select id="facility_category_id" name="facility_category_id" required
                @error('facility_category_id') aria-invalid="true" aria-describedby="facility-category-error" @enderror>
            <option value="">Select a category</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}"
                        @selected($inputValue('facility_category_id', $facility?->facility_category_id) === (string) $category->id)>
                    {{ $category->name }}
                </option>
            @endforeach
        </select>
        @error('facility_category_id')
            <p class="field-error" id="facility-category-error">{{ $message }}</p>
        @enderror
    </div>

    <div class="field">
        <label for="location">Location</label>
        <select id="location" name="location" required
                @error('location') aria-invalid="true" aria-describedby="facility-location-error" @enderror>
            <option value="" disabled @selected(! in_array($selectedLocation, $locations, true))>Select a location</option>
            @foreach ($locations as $location)
                <option value="{{ $location }}" @selected($selectedLocation === $location)>{{ $location }}</option>
            @endforeach
        </select>
        @error('location')
            <p class="field-error" id="facility-location-error">{{ $message }}</p>
        @enderror
    </div>

    <div class="field">
        <label for="capacity">Capacity</label>
        <input id="capacity" name="capacity" type="number" min="1" step="1" required
               value="{{ $inputValue('capacity', $facility?->capacity) }}"
               aria-describedby="facility-capacity-unit @error('capacity') facility-capacity-error @enderror"
               @error('capacity') aria-invalid="true" @enderror>
        <p class="facility-field-help" id="facility-capacity-unit">Maximum number of people.</p>
        @error('capacity')
            <p class="field-error" id="facility-capacity-error">{{ $message }}</p>
        @enderror
    </div>
</div>

@if ($categories->isEmpty())
    <p class="notice">A facility category is required before you can save a facility.</p>
@endif

{{--
    Author: Wilson Tey
    Module: Booking Reports
--}}
@php
    $inputValue = static function (string $field, mixed $fallback = null): string {
        $value = old($field, $fallback);

        return is_scalar($value) ? (string) $value : '';
    };
@endphp

<div class="field">
    <label for="report-name">Report name</label>
    <input id="report-name" name="name" type="text" maxlength="120" required
           value="{{ $inputValue('name', $report->name) }}"
           @error('name') aria-invalid="true" aria-describedby="report-name-error" @enderror>
    @error('name')
        <p class="field-error" id="report-name-error">{{ $message }}</p>
    @enderror
</div>

<fieldset class="report-form-group">
    <legend>Booking dates</legend>
    <div class="report-form-grid">
        <div class="field">
            <label for="report-starts-on">From</label>
            <input id="report-starts-on" name="starts_on" type="date" required
                   value="{{ $inputValue('starts_on', $report->starts_on?->toDateString()) }}"
                   @error('starts_on') aria-invalid="true" aria-describedby="report-starts-on-error" @enderror>
            @error('starts_on')
                <p class="field-error" id="report-starts-on-error">{{ $message }}</p>
            @enderror
        </div>

        <div class="field">
            <label for="report-ends-on">To</label>
            <input id="report-ends-on" name="ends_on" type="date" required
                   value="{{ $inputValue('ends_on', $report->ends_on?->toDateString()) }}"
                   @error('ends_on') aria-invalid="true" aria-describedby="report-ends-on-error" @enderror>
            @error('ends_on')
                <p class="field-error" id="report-ends-on-error">{{ $message }}</p>
            @enderror
        </div>
    </div>
</fieldset>

<div class="report-form-grid">
    <div class="field">
        <label for="report-facility">Facility</label>
        <select id="report-facility" name="facility_id"
                @error('facility_id') aria-invalid="true" aria-describedby="report-facility-error" @enderror>
            <option value="">All facilities</option>
            @foreach ($facilities as $facility)
                <option value="{{ $facility->id }}" @selected($inputValue('facility_id', $report->facility_id) === (string) $facility->id)>
                    {{ $facility->name }}{{ $facility->trashed() ? ' (archived)' : '' }}
                </option>
            @endforeach
        </select>
        @error('facility_id')
            <p class="field-error" id="report-facility-error">{{ $message }}</p>
        @enderror
    </div>

    <div class="field">
        <label for="report-status">Booking status</label>
        <select id="report-status" name="booking_status"
                @error('booking_status') aria-invalid="true" aria-describedby="report-status-error" @enderror>
            <option value="">All statuses</option>
            @foreach ($statuses as $status)
                <option value="{{ $status->value }}" @selected($inputValue('booking_status', $report->booking_status?->value) === $status->value)>
                    {{ $status->label() }}
                </option>
            @endforeach
        </select>
        @error('booking_status')
            <p class="field-error" id="report-status-error">{{ $message }}</p>
        @enderror
    </div>
</div>

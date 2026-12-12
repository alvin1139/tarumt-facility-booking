{{--
    Author: Alvin Tey
    Module: Facility Management
--}}
@php
    $scheduleForm = $schedule ? 'schedule-'.$schedule->id : 'schedule-new';
    $isScheduleFormActive = old('_form') === $scheduleForm;
    $selectedDay = $isScheduleFormActive ? $oldValue('day_of_week') : $schedule?->day_of_week;
    $selectedDays = $isScheduleFormActive ? old('days_of_week', []) : [];
    $selectedDays = is_array($selectedDays) ? $selectedDays : [];
    $daysError = $isScheduleFormActive ? ($errors->first('days_of_week') ?: $errors->first('days_of_week.*')) : '';
    $openingTime = $isScheduleFormActive ? $oldValue('opens_at') : substr((string) $schedule?->opens_at, 0, 5);
    $closingTime = $isScheduleFormActive ? $oldValue('closes_at') : substr((string) $schedule?->closes_at, 0, 5);
@endphp

<input type="hidden" name="_form" value="{{ $scheduleForm }}">

@if ($schedule)
    <div class="field">
        <label for="{{ $scheduleForm }}-day">Day of week</label>
        <select id="{{ $scheduleForm }}-day" name="day_of_week" required>
            <option value="">Select a day</option>
            @foreach ($daysOfWeek as $dayNumber => $dayName)
                <option value="{{ $dayNumber }}" @selected((string) $selectedDay === (string) $dayNumber)>
                    {{ $dayName }}
                </option>
            @endforeach
        </select>
    </div>
@else
    <fieldset class="opening-days" aria-describedby="opening-days-help{{ $daysError ? ' opening-days-error' : '' }}" data-opening-days>
        <legend>Days of week</legend>
        <p class="facility-field-help" id="opening-days-help">Choose the days that share the same hours.</p>
        <div class="opening-day-presets" data-opening-day-presets hidden>
            <button class="button button--secondary" type="button" data-opening-day-count="5">Mon–Fri</button>
            <button class="button button--secondary" type="button" data-opening-day-count="7">All days</button>
        </div>
        <div class="opening-day-options">
            @foreach ($daysOfWeek as $dayNumber => $dayName)
                <label class="opening-day-option">
                    <input type="checkbox" name="days_of_week[]" value="{{ $dayNumber }}"
                           @checked(in_array($dayNumber, $selectedDays, true) || in_array((string) $dayNumber, $selectedDays, true))>
                    {{ $dayName }}
                </label>
            @endforeach
        </div>
        @if ($daysError)
            <p class="field-error" id="opening-days-error">{{ $daysError }}</p>
        @endif
    </fieldset>
@endif

<div class="form-grid">
    <div class="field">
        <label for="{{ $scheduleForm }}-opening">Opening time</label>
        <input id="{{ $scheduleForm }}-opening" type="time" name="opens_at" value="{{ $openingTime }}" required>
    </div>
    <div class="field">
        <label for="{{ $scheduleForm }}-closing">Closing time</label>
        <input id="{{ $scheduleForm }}-closing" type="time" name="closes_at" value="{{ $closingTime }}" required>
    </div>
</div>

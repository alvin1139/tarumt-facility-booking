{{--
    Author: Alvin Tey
    Module: Facility Management
--}}
@php
    $closureForm = $period ? 'closure-'.$period->id : 'closure-new';
    $isClosureFormActive = old('_form') === $closureForm;
    $startsAt = $isClosureFormActive
        ? $oldValue('starts_at')
        : $period?->starts_at->copy()->setTimezone('Asia/Kuala_Lumpur')->format('Y-m-d\TH:i');
    $endsAt = $isClosureFormActive
        ? $oldValue('ends_at')
        : $period?->ends_at->copy()->setTimezone('Asia/Kuala_Lumpur')->format('Y-m-d\TH:i');
@endphp

<input type="hidden" name="_form" value="{{ $closureForm }}">

<div class="field">
    <label for="{{ $closureForm }}-reason">Reason</label>
    <input id="{{ $closureForm }}-reason" type="text" name="reason" maxlength="255" required
           aria-describedby="{{ $closureForm }}-reason-help"
           value="{{ $isClosureFormActive ? $oldValue('reason') : $period?->reason }}">
    <p class="facility-field-help" id="{{ $closureForm }}-reason-help">The reason appears on the booking page.</p>
</div>

<div class="form-grid">
    <div class="field">
        <label for="{{ $closureForm }}-start">Start (MYT)</label>
        <input id="{{ $closureForm }}-start" type="datetime-local" name="starts_at" value="{{ $startsAt }}" required>
    </div>
    <div class="field">
        <label for="{{ $closureForm }}-end">End (MYT)</label>
        <input id="{{ $closureForm }}-end" type="datetime-local" name="ends_at" value="{{ $endsAt }}" required>
    </div>
</div>

@if (! $period)
    <div class="field closure-cancel-option">
        <label>
            <input type="checkbox" name="cancel_affected_bookings" value="1"
                   aria-describedby="{{ $closureForm }}-cancel-help"
                   @checked($isClosureFormActive && $oldValue('cancel_affected_bookings') === '1')>
            Emergency closure: cancel the bookings during this period
        </label>
        <p class="facility-field-help" id="{{ $closureForm }}-cancel-help">
            Members see the reason on their booking. A booking that has already started cannot be cancelled: check it out first.
            Leave this unticked to keep the closure from being added while bookings exist.
        </p>
    </div>
@endif

{{--
    Author: Chan Soon Kit
    Module: Attendance Management
--}}
<div class="field">
    <label for="{{ $reasonId }}">{{ $reasonLabel }}</label>
    <textarea id="{{ $reasonId }}" name="reason" rows="3" maxlength="255" required>{{ $reasonValue }}</textarea>
</div>

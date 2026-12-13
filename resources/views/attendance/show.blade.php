{{--
    Author: Chan Soon Kit
    Module: Attendance Management
--}}
@extends('facilities.layout')

@section('title', 'Attendance details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/attendance-pages.css') }}">
@endpush

@section('content')
    @php
        $booking = $record->booking;
        $startsAt = $booking->starts_at->setTimezone('Asia/Kuala_Lumpur');
        $endsAt = $booking->ends_at->setTimezone('Asia/Kuala_Lumpur');
        $checkedInAt = $record->checked_in_at?->setTimezone('Asia/Kuala_Lumpur');
        $checkedOutAt = $record->checked_out_at?->setTimezone('Asia/Kuala_Lumpur');
        $missedAt = $record->missed_at?->setTimezone('Asia/Kuala_Lumpur');
        $isArchived = $record->trashed();
        $usageMinutes = $record->usageMinutes();
        $previousAction = old('_attendance_form');
        $oldReason = old('reason');
        $reasonFor = fn (string $action): string => $previousAction === $action && is_string($oldReason) ? $oldReason : '';
        $oldTime = function (string $field, string $default) use ($previousAction): string {
            $value = $previousAction === 'correct' ? old($field, '') : $default;

            return is_string($value) ? $value : '';
        };
    @endphp

    <div class="attendance-page">
        <p class="back-link">
            <a href="{{ route('attendance.index', $isArchived ? ['archived' => '1'] : []) }}">Back to attendance records</a>
        </p>

        <header class="attendance-hero attendance-hero--detail">
            <div>
                <h1>{{ $booking->facility->name }}</h1>
                <p class="attendance-reference">Booking code <strong>{{ $booking->booking_code }}</strong></p>
            </div>
            <div class="attendance-detail-status">
                @include('attendance._status', ['status' => $record->status])
                @if ($isArchived)
                    <span class="attendance-status attendance-status--archived">Archived</span>
                @endif
            </div>
        </header>

        <div @class(['attendance-detail-layout', 'attendance-detail-layout--staff' => $canManage])>
            <div class="stack">
                <section class="panel stack" aria-labelledby="attendance-details-title">
                    <div class="attendance-detail-heading">
                        <div>
                            <h2 id="attendance-details-title">Attendance details</h2>
                            <p>Times in MYT</p>
                        </div>
                        @if (auth()->id() === $booking->user_id && ! $booking->trashed())
                            <a class="button button--secondary" href="{{ route('bookings.show', $booking) }}">View booking</a>
                        @endif
                    </div>

                    <dl class="attendance-facts">
                        @if ($canManage)
                            <div>
                                <dt>Member</dt>
                                <dd>{{ $booking->user->name }}</dd>
                                <dd class="attendance-fact-note">{{ $booking->user->email }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt>Booked session</dt>
                            <dd><time datetime="{{ $startsAt->toDateString() }}">{{ $startsAt->format('D, j M Y') }}</time></dd>
                            <dd class="attendance-fact-note">{{ $startsAt->format('H:i') }}–{{ $endsAt->format('H:i') }}</dd>
                        </div>
                        <div>
                            <dt>Check-in</dt>
                            <dd>{{ $checkedInAt?->format('D, j M Y, H:i:s') ?? 'Not recorded' }}</dd>
                            @if ($canManage && $record->checkedInBy)
                                <dd class="attendance-fact-note">Recorded by {{ $record->checkedInBy->name }}</dd>
                            @endif
                        </div>
                        <div>
                            <dt>Check-out</dt>
                            <dd>{{ $checkedOutAt?->format('D, j M Y, H:i:s') ?? 'Not recorded' }}</dd>
                            @if ($canManage && $record->checkedOutBy)
                                <dd class="attendance-fact-note">Recorded by {{ $record->checkedOutBy->name }}</dd>
                            @elseif ($canManage && $checkedOutAt)
                                <dd class="attendance-fact-note">Recorded automatically when the booking ended</dd>
                            @endif
                        </div>
                        <div>
                            <dt>Recorded usage</dt>
                            <dd>{{ $usageMinutes === null ? '—' : $usageMinutes.' min' }}</dd>
                        </div>
                        @if ($missedAt)
                            <div>
                                <dt>Marked as no-show</dt>
                                <dd><time datetime="{{ $missedAt->toIso8601String() }}">{{ $missedAt->format('D, j M Y, H:i') }}</time></dd>
                            </div>
                        @endif
                    </dl>
                </section>

                @if ($canManage)
                    <section class="panel stack" aria-labelledby="attendance-history-title">
                        <h2 id="attendance-history-title">Change history</h2>
                        <ol class="attendance-history">
                            @forelse ($record->changes as $change)
                                @php
                                    $action = match ($change->action) {
                                        'corrected' => 'Attendance corrected',
                                        'deleted' => 'Record archived',
                                        'restored' => 'Record restored',
                                        'checked_in' => 'Check-in recorded',
                                        'checked_out' => 'Check-out recorded',
                                        default => Str::headline($change->action),
                                    };
                                    $changedAt = $change->created_at->setTimezone('Asia/Kuala_Lumpur');
                                @endphp
                                <li>
                                    <p class="attendance-history-action">{{ $action }}</p>
                                    <p class="attendance-history-meta">
                                        {{ $change->staff?->name ?? 'System' }}
                                        &middot;
                                        <time datetime="{{ $changedAt->toIso8601String() }}">{{ $changedAt->format('j M Y, H:i') }}</time>
                                    </p>
                                    @if ($change->reason)
                                        <p class="attendance-history-reason">{{ $change->reason }}</p>
                                    @endif
                                </li>
                            @empty
                                <li class="attendance-empty-history">No corrections or archive changes recorded.</li>
                            @endforelse
                        </ol>
                    </section>
                @endif
            </div>

            @if ($canManage)
                <aside class="panel stack attendance-actions" aria-labelledby="attendance-actions-title">
                    <h2 id="attendance-actions-title">Attendance actions</h2>
                    @if ($isArchived && $restoreBlockedReason !== null)
                        <p>{{ $restoreBlockedReason }}</p>
                    @elseif ($isArchived)
                        <p>Restore this record to return it to attendance views.</p>
                        <form class="stack" method="POST" action="{{ route('attendance.restore', $record) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="_attendance_form" value="restore">
                            @include('attendance._reason', [
                                'reasonId' => 'attendance-restore-reason',
                                'reasonLabel' => 'Restore reason',
                                'reasonValue' => $reasonFor('restore'),
                            ])
                            <button class="button" type="submit">Restore record</button>
                        </form>
                    @else
                        @if ($record->status === \App\Enums\AttendanceStatus::CheckedIn)
                            <form class="stack" method="POST" action="{{ route('attendance.check-out', $record) }}">
                                @csrf
                                @method('PATCH')
                                <p>Record the current time when the member returns the facility.</p>
                                <button class="button" type="submit">Record check-out</button>
                            </form>
                        @endif
                        @if ($checkedInAt)
                            <details class="attendance-action-editor" @if ($previousAction === 'correct') open @endif>
                                <summary>Correct attendance</summary>
                                <form class="stack" method="POST" action="{{ route('attendance.correct', $record) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="_attendance_form" value="correct">
                                    <div class="field">
                                        <label for="attendance-edit-in">Check-in (MYT)</label>
                                        <input id="attendance-edit-in" type="datetime-local" name="checked_in_at" step="1"
                                               value="{{ $oldTime('checked_in_at', $checkedInAt->format('Y-m-d\TH:i:s')) }}" required>
                                    </div>
                                    <div class="field">
                                        <label for="attendance-edit-out">Check-out (MYT)</label>
                                        <input id="attendance-edit-out" type="datetime-local" name="checked_out_at" step="1"
                                               value="{{ $oldTime('checked_out_at', $checkedOutAt?->format('Y-m-d\TH:i:s') ?? '') }}">
                                    </div>
                                    @include('attendance._reason', [
                                        'reasonId' => 'attendance-correction-reason',
                                        'reasonLabel' => 'Correction reason',
                                        'reasonValue' => $reasonFor('correct'),
                                    ])
                                    <button class="button" type="submit">Save correction</button>
                                </form>
                            </details>
                        @endif
                        <details class="attendance-action-editor" @if ($previousAction === 'archive') open @endif>
                            <summary>Archive invalid record</summary>
                            <form class="stack" method="POST" action="{{ route('attendance.destroy', $record) }}">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="_attendance_form" value="archive">
                                <p>Archived records stay in the archive for review.</p>
                                @if ($record->status !== \App\Enums\AttendanceStatus::NoShow)
                                    <p>If this booking has no valid check-in when the check-in period ends, it will be marked No-show and the remaining time will be released.</p>
                                @endif
                                @include('attendance._reason', [
                                    'reasonId' => 'attendance-archive-reason',
                                    'reasonLabel' => 'Archive reason',
                                    'reasonValue' => $reasonFor('archive'),
                                ])
                                <button class="button button--danger" type="submit">Archive record</button>
                            </form>
                        </details>
                    @endif
                </aside>
            @endif
        </div>
    </div>
@endsection

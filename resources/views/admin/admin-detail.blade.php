@extends('layouts.admin-app')

@section('css')
    @vite('resources/css/admin/admin-detail.css')
@endsection

@section('content')
    @php
        $breaks = $attendanceRecord['breaks'] ?? [];
        $newBreakIndex = count($breaks);
    @endphp

    <div class="detail__content">
        <div class="detail__header">
            <h1 class="content__header--item">勤怠詳細</h1>
        </div>

        <form class="form" action="{{ route('admin.attendance.update', ['id' => $attendanceRecord['id']]) }}" method="post">
            @csrf

            <div class="form__content">
                <div class="form__group">
                    <label class="form__header" for="name">名前</label>
                    <div class="form__input-group">
                        <input class="form__input form__input--name" id="name" type="text"
                            value="{{ $user->name }}" readonly>
                    </div>
                </div>

                <div class="form__group">
                    <label class="form__header">日付</label>
                    <div class="form__input-group">
                        <input class="form__input form__input--date" type="text"
                            value="{{ $attendanceRecord['year'] }}" readonly>
                        <input class="form__input form__input--date" type="text"
                            value="{{ $attendanceRecord['date'] }}" readonly>
                    </div>
                </div>

                <div class="form__group">
                    <label class="form__header" for="new_clock_in">出勤・退勤</label>
                    <div class="form__input-group">
                        <input class="form__input" id="new_clock_in" type="text" name="new_clock_in"
                            value="{{ $hasPendingCorrection ? $attendanceRecord['clock_in'] : old('new_clock_in', $attendanceRecord['clock_in']) }}"
                            @readonly($hasPendingCorrection)>
                        <p>〜</p>
                        <input class="form__input" type="text" name="new_clock_out"
                            value="{{ $hasPendingCorrection ? $attendanceRecord['clock_out'] : old('new_clock_out', $attendanceRecord['clock_out']) }}"
                            @readonly($hasPendingCorrection)>
                    </div>
                </div>

                <div class="error-message">
                    <div></div>
                    <div class="error-message__item">
                        @error('new_clock_in') <p>{{ $message }}</p> @enderror
                        @error('new_clock_out') <p>{{ $message }}</p> @enderror
                    </div>
                </div>

                @foreach ($breaks as $index => $break)
                    <div class="form__group">
                        <label class="form__header">{{ $index === 0 ? '休憩' : '休憩' . ($index + 1) }}</label>
                        <div class="form__input-group">
                            <input class="form__input" type="text" name="new_break_in[{{ $index }}]"
                                value="{{ $hasPendingCorrection ? $break['break_in'] : old('new_break_in.' . $index, $break['break_in']) }}"
                                @readonly($hasPendingCorrection)>
                            <p>〜</p>
                            <input class="form__input" type="text" name="new_break_out[{{ $index }}]"
                                value="{{ $hasPendingCorrection ? $break['break_out'] : old('new_break_out.' . $index, $break['break_out']) }}"
                                @readonly($hasPendingCorrection)>
                        </div>
                    </div>

                    <div class="error-message">
                        <div></div>
                        <div class="error-message__item">
                            @error('new_break_in.' . $index) <p>{{ $message }}</p> @enderror
                            @error('new_break_out.' . $index) <p>{{ $message }}</p> @enderror
                        </div>
                    </div>
                @endforeach

                @unless ($hasPendingCorrection)
                    <div class="form__group">
                        <label class="form__header">
                            {{ $newBreakIndex === 0 ? '休憩' : '休憩' . ($newBreakIndex + 1) }}
                        </label>
                        <div class="form__input-group">
                            <input class="form__input" type="text" name="new_break_in[{{ $newBreakIndex }}]"
                                value="{{ old('new_break_in.' . $newBreakIndex, '') }}">
                            <p>〜</p>
                            <input class="form__input" type="text" name="new_break_out[{{ $newBreakIndex }}]"
                                value="{{ old('new_break_out.' . $newBreakIndex, '') }}">
                        </div>
                    </div>

                    <div class="error-message">
                        <div></div>
                        <div class="error-message__item">
                            @error('new_break_in.' . $newBreakIndex) <p>{{ $message }}</p> @enderror
                            @error('new_break_out.' . $newBreakIndex) <p>{{ $message }}</p> @enderror
                        </div>
                    </div>
                @endunless

                <div class="form__group">
                    <label class="form__header" for="comment">備考</label>
                    <div class="form__input-group">
                        <textarea class="form__textarea" name="comment" id="comment"
                            @readonly($hasPendingCorrection)>{{ $hasPendingCorrection ? $attendanceRecord['comment'] : old('comment', $attendanceRecord['comment']) }}</textarea>
                    </div>
                </div>

                <div class="error-message">
                    <div></div>
                    <div class="error-message__item">
                        @error('comment') <p>{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>

            <div class="form__button">
                @if ($hasPendingCorrection)
                    <p class="readonly-message">承認待ちのため修正はできません。</p>
                @else
                    <button class="form__button--submit" type="submit">修正</button>
                @endif
            </div>
        </form>
    </div>
@endsection
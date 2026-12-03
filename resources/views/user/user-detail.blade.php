@extends('layouts.app')

@section('css')
    @vite('resources/css/user/user-detail.css')
@endsection

@section('content')
    <div class="detail__content">
        <div class="detail__header">
            <h1 class="content__header--item">勤怠詳細</h1>
        </div>

        <form class="form" action="{{ url('/attendance/detail/' . $data['id']) }}" method="post">
            @csrf

            @if (is_null($data['application']))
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
                                value="{{ $data['year'] }}" readonly>
                            <input class="form__input form__input--date" type="text"
                                value="{{ $data['date'] }}" readonly>
                        </div>
                    </div>

                    <div class="form__group">
                        <label class="form__header" for="new_clock_in">出勤・退勤</label>
                        <div class="form__input-group">
                            <input class="form__input" id="new_clock_in" type="text" name="new_clock_in"
                                value="{{ old('new_clock_in', $data['clock_in']) }}">
                            <p>〜</p>
                            <input class="form__input" type="text" name="new_clock_out"
                                value="{{ old('new_clock_out', $data['clock_out']) }}">
                        </div>
                    </div>

                    <div class="error-message">
                        <div></div>
                        <div class="error-message__item">
                            @error('new_clock_in') <p>{{ $message }}</p> @enderror
                            @error('new_clock_out') <p>{{ $message }}</p> @enderror
                        </div>
                    </div>

                    @foreach ($data['breaks'] as $index => $break)
                        <div class="form__group">
                            <label class="form__header">{{ $index === 0 ? '休憩' : '休憩' . ($index + 1) }}</label>
                            <div class="form__input-group">
                                <input class="form__input" type="text" name="new_break_in[{{ $index }}]"
                                    value="{{ old('new_break_in.' . $index, $break['break_in']) }}">
                                <p>〜</p>
                                <input class="form__input" type="text" name="new_break_out[{{ $index }}]"
                                    value="{{ old('new_break_out.' . $index, $break['break_out']) }}">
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

                    {{-- 追加の休憩を記入するための空欄を1行表示する --}}
                    @php $newBreakIndex = count($data['breaks']); @endphp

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

                    <div class="form__group">
                        <label class="form__header" for="comment">備考</label>
                        <div class="form__input-group">
                            <input class="form__textarea" id="comment" name="comment"
                                value="{{ old('comment', $data['comment']) }}">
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
                    <button class="form__button--submit" type="submit">修正</button>
                </div>
            @else
                <div class="form__content">
                    <div class="form__group">
                        <label class="form__header">名前</label>
                        <div class="form__input-group">
                            <input class="form__input form__input--name readonly" type="text"
                                value="{{ $user->name }}" readonly>
                        </div>
                    </div>

                    <div class="form__group">
                        <label class="form__header">日付</label>
                        <div class="form__input-group">
                            <input class="form__input readonly" type="text"
                                value="{{ $data['year'] }}" readonly>
                            <input class="form__input readonly" type="text"
                                value="{{ $data['date'] }}" readonly>
                        </div>
                    </div>

                    <div class="form__group">
                        <label class="form__header">出勤・退勤</label>
                        <div class="form__input-group">
                            <input class="form__input readonly" type="text"
                                value="{{ $data['clock_in'] }}" readonly>
                            <p>〜</p>
                            <input class="form__input readonly" type="text"
                                value="{{ $data['clock_out'] }}" readonly>
                        </div>
                    </div>

                    @foreach ($data['breaks'] as $index => $break)
                        <div class="form__group">
                            <label class="form__header">{{ $index === 0 ? '休憩' : '休憩' . ($index + 1) }}</label>
                            <div class="form__input-group">
                                <input class="form__input readonly" type="text"
                                    value="{{ $break['break_in'] }}" readonly>
                                <p>〜</p>
                                <input class="form__input readonly" type="text"
                                    value="{{ $break['break_out'] }}" readonly>
                            </div>
                        </div>
                    @endforeach

                    <div class="form__group">
                        <label class="form__header">備考</label>
                        <div class="form__input-group">
                            <input class="form__textarea readonly" type="text"
                                value="{{ $data['comment'] }}" readonly>
                        </div>
                    </div>
                </div>

                <div class="form__button">
                    <p class="readonly-message">承認待ちのため修正はできません。</p>
                </div>
            @endif
        </form>
    </div>
@endsection
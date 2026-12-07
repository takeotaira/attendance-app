@extends('layouts.admin-app')

@section('css')
    @vite('resources/css/admin/admin-application-detail.css')
@endsection

@section('content')
    <div class="detail__content">
        <div class="detail__header">
            <h1 class="content__header--item">勤怠詳細</h1>
        </div>

        <form class="applied-form"
            action="{{ route('correction-applications.approve', ['attendance_correct_request_id' => $application['id']]) }}"
            method="post">
            @csrf

            <div class="applied-form__content">
                <div class="applied-form__group">
                    <label class="applied-form__header">名前</label>
                    <div class="applied-form__input-group">
                        <input class="applied-form__input" type="text" value="{{ $user->name }}" readonly>
                    </div>
                </div>

                <div class="applied-form__group">
                    <label class="applied-form__header">日付</label>
                    <div class="applied-form__input-group">
                        <input class="applied-form__input" type="text" value="{{ $application['year'] }}" readonly>
                        <input class="applied-form__input" type="text" value="{{ $application['date'] }}" readonly>
                    </div>
                </div>

                <div class="applied-form__group">
                    <label class="applied-form__header">出勤・退勤</label>
                    <div class="applied-form__input-group">
                        <input class="applied-form__input" type="text" value="{{ $application['clock_in'] }}" readonly>
                        <p class="wavy-line">〜</p>
                        <input class="applied-form__input" type="text" value="{{ $application['clock_out'] }}" readonly>
                    </div>
                </div>

                @foreach ($application['breaks'] as $break)
                    <div class="applied-form__group">
                        <label class="applied-form__header">{{ $loop->first ? '休憩' : '休憩' . $loop->iteration }}</label>
                        <div class="applied-form__input-group">
                            <input class="applied-form__input readonly" type="text" value="{{ $break['break_in'] }}" readonly>
                            <p>〜</p>
                            <input class="applied-form__input readonly" type="text" value="{{ $break['break_out'] }}" readonly>
                        </div>
                    </div>
                @endforeach

                @php $breakCount = count($application['breaks']); @endphp
                <div class="applied-form__group">
                    <label class="applied-form__header">{{ $breakCount === 0 ? '休憩' : '休憩' . ($breakCount + 1) }}</label>
                    <div class="applied-form__input-group">
                        <input class="applied-form__input readonly" type="text" value="" readonly>
                        <p>〜</p>
                        <input class="applied-form__input readonly" type="text" value="" readonly>
                    </div>
                </div>

                <div class="applied-form__group">
                    <label class="applied-form__header" for="comment">備考</label>
                    <div class="applied-form__input-group">
                        <textarea class="applied-form__textarea" id="comment" readonly>{{ $application['comment'] }}</textarea>
                    </div>
                </div>
            </div>

            <div class="applied-form__button">
                @if ($application['approved'])
                    <p class="applied-form__item">承認済み</p>
                @else
                    <button class="applied-form__button--submit" type="submit">承認</button>
                @endif
            </div>
        </form>
    </div>
@endsection
@extends('layouts.admin-app')

@section('css')
    @vite('resources/css/admin/admin-application-list.css')
@endsection

@section('content')
    <div class="application-list__content">
        <div class="content__header">
            <h1 class="content__header--item">申請一覧</h1>
        </div>

        <div class="application__tab">
            <input class="application__tab--input" id="tab1" type="radio" name="tab_item" checked>
            <label class="application__tab--label" for="tab1">承認待ち</label>

            <input class="application__tab--input" id="tab2" type="radio" name="tab_item">
            <label class="application__tab--label" for="tab2">承認済み</label>

            @foreach (['content1' => '承認待ち', 'content2' => '承認済み'] as $contentId => $status)
                <div class="tab__content" id="{{ $contentId }}">
                    <table class="table">
                        <tr class="table__row">
                            @foreach (['状態', '名前', '対象日時', '申請理由', '申請日時', '詳細'] as $heading)
                                <th class="table__header">
                                    <p class="table__header--item">{{ $heading }}</p>
                                </th>
                            @endforeach
                        </tr>

                        @foreach ($formattedApplications->where('approval_status', $status) as $application)
                            <tr class="table__row">
                                <td class="table__description">
                                    <p class="table__description--item">{{ $application['approval_status'] }}</p>
                                </td>
                                <td class="table__description">
                                    <p class="table__description--item">{{ $application['staff_name'] }}</p>
                                </td>
                                <td class="table__description">
                                    <p class="table__description--item">{{ $application['date'] }}</p>
                                </td>
                                <td class="table__description">
                                    <p class="table__description--item">{{ $application['comment'] }}</p>
                                </td>
                                <td class="table__description">
                                    <p class="table__description--item">{{ $application['application_date'] }}</p>
                                </td>
                                <td class="table__description">
                                    <a class="table__item--detail-link"
                                        href="{{ url('/stamp_correction_request/approve/' . $application['id']) }}">詳細</a>
                                </td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            @endforeach
        </div>
    </div>
@endsection
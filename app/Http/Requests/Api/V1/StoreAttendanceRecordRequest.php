<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAttendanceRecordRequest extends FormRequest
{
    public const DUPLICATE_DATE = 'この日付の勤怠は既に登録されています。';
    public const CLOCK_ORDER = '退勤時刻は出勤時刻より後の時刻を指定してください。';

    public function authorize(): bool
    {
        return true;
    }

    /** 登録する勤務日と打刻時刻を検証する。 */
    public function rules(): array
    {
        return [
            'date' => [
                'bail',
                'required',
                'date_format:Y-m-d',
                Rule::unique('attendance_records', 'work_date')
                    ->where('user_id', $this->user()->getKey()),
            ],
            'clock_in' => ['bail', 'required', 'date_format:H:i:s'],
            'clock_out' => ['bail', 'nullable', 'date_format:H:i:s', 'after:clock_in'],
            'comment' => ['bail', 'nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.required' => '勤怠日は必須です。',
            'date.date_format' => '勤怠日は YYYY-MM-DD 形式で指定してください。',
            'date.unique' => self::DUPLICATE_DATE,
            'clock_in.required' => '出勤時刻は必須です。',
            'clock_in.date_format' => '出勤時刻は HH:MM:SS 形式で指定してください。',
            'clock_out.date_format' => '退勤時刻は HH:MM:SS 形式で指定してください。',
            'clock_out.after' => self::CLOCK_ORDER,
            'comment.string' => '備考は文字列で入力してください。',
            'comment.max' => '備考は 255 文字以内で入力してください。',
        ];
    }
}

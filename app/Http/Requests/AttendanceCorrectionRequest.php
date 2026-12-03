<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AttendanceCorrectionRequest extends FormRequest
{
    private const CLOCK_ERROR = '出勤時間もしくは退勤時間が不適切な値です';
    private const BREAK_START_ERROR = '休憩時間が不適切な値です';
    private const BREAK_END_ERROR = '休憩時間もしくは退勤時間が不適切な値です';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'new_clock_in' => ['required', 'date_format:H:i'],
            'new_clock_out' => ['required', 'date_format:H:i'],
            'new_break_in' => ['sometimes', 'array'],
            'new_break_in.*' => ['nullable', 'date_format:H:i'],
            'new_break_out' => ['sometimes', 'array'],
            'new_break_out.*' => ['nullable', 'date_format:H:i'],
            'comment' => ['required', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'new_clock_in.required' => self::CLOCK_ERROR,
            'new_clock_in.date_format' => self::CLOCK_ERROR,
            'new_clock_out.required' => self::CLOCK_ERROR,
            'new_clock_out.date_format' => self::CLOCK_ERROR,
            'new_break_in.*.date_format' => self::BREAK_START_ERROR,
            'new_break_out.*.date_format' => self::BREAK_END_ERROR,
            'comment.required' => '備考を記入してください',
            'comment.max' => '備考は1000文字以内で記入してください',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->any()) {
                return;
            }

            $clockIn = $this->input('new_clock_in');
            $clockOut = $this->input('new_clock_out');

            if ($clockIn > $clockOut) {
                $validator->errors()->add('new_clock_out', self::CLOCK_ERROR);

                return;
            }

            $starts = $this->input('new_break_in', []);
            $ends = $this->input('new_break_out', []);

            foreach (array_keys($starts + $ends) as $index) {
                $start = $starts[$index] ?? null;
                $end = $ends[$index] ?? null;

                if ($start === null && $end === null) {
                    continue;
                }

                if ($start === null || $start < $clockIn || $start > $clockOut) {
                    $validator->errors()->add("new_break_in.$index", self::BREAK_START_ERROR);
                }

                if ($end === null || $end > $clockOut || ($start !== null && $end < $start)) {
                    $validator->errors()->add("new_break_out.$index", self::BREAK_END_ERROR);
                }
            }
        });
    }
}
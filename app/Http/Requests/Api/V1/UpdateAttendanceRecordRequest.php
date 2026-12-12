<?php

namespace App\Http\Requests\Api\V1;

use App\Models\AttendanceRecord;
use Illuminate\Validation\Rule;

class UpdateAttendanceRecordRequest extends StoreAttendanceRecordRequest
{
    public function authorize(): bool
    {
        /** @var AttendanceRecord $record */
        $record = $this->route('attendanceRecord');

        return $this->user()->can('update', $record);
    }

    /** 部分更新で送られた項目を検証する。 */
    public function rules(): array
    {
        /** @var AttendanceRecord $record */
        $record = $this->route('attendanceRecord');

        return [
            'date' => [
                'bail',
                'sometimes',
                'required',
                'date_format:Y-m-d',
                Rule::unique('attendance_records', 'work_date')
                    ->where('user_id', $record->user_id)
                    ->ignore($record),
            ],
            'clock_in' => ['bail', 'sometimes', 'required', 'date_format:H:i:s'],
            'clock_out' => ['bail', 'sometimes', 'nullable', 'date_format:H:i:s'],
            'comment' => ['bail', 'sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}

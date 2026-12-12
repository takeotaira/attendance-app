<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexAttendanceRecordRequest;
use App\Http\Requests\Api\V1\StoreAttendanceRecordRequest;
use App\Http\Requests\Api\V1\UpdateAttendanceRecordRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceRecordController extends Controller
{
    /** 指定されたユーザー・日付・年月で勤怠を絞り込み、ページ単位で返す。 */
    public function index(IndexAttendanceRecordRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = AttendanceRecord::query()->with(['user:id,name', 'breaks']);

        if (isset($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (isset($filters['date'])) {
            $query->where('work_date', $filters['date']);
        }

        if (isset($filters['month'])) {
            $month = CarbonImmutable::parse($filters['month'] . '-01');
            $query->where('work_date', '>=', $month->toDateString())
                ->where('work_date', '<', $month->addMonth()->toDateString());
        }

        $records = $query->latest('work_date')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1))
            ->appends($filters);

        return AttendanceRecordResource::collection($records);
    }

    /** 指定の勤怠をユーザー、休憩、修正申請とともに返す。 */
    public function show(AttendanceRecord $attendanceRecord): AttendanceRecordResource
    {
        return new AttendanceRecordResource(
            $attendanceRecord->load(['user:id,name', 'breaks', 'applications'])
        );
    }

    /** トークンで認証された本人の勤怠を登録する。 */
    public function store(StoreAttendanceRecordRequest $request): JsonResponse
    {
        $data = $request->validated();
        $date = $data['date'];
        $clockOut = $data['clock_out'] ?? null;
        $record = new AttendanceRecord();

        try {
            $record->forceFill([
                'user_id' => $request->user()->getKey(),
                'work_date' => $date,
                'clock_in_at' => $date . ' ' . $data['clock_in'],
                'clock_out_at' => $clockOut === null ? null : $date . ' ' . $clockOut,
                'comment' => $data['comment'] ?? null,
            ])->save();
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages([
                'date' => StoreAttendanceRecordRequest::DUPLICATE_DATE,
            ]);
        }

        return (new AttendanceRecordResource($record->load(['user:id,name', 'breaks'])))
            ->response()
            ->setStatusCode(201);
    }

    /** 送信された項目のみ更新し、保存済みの時刻も含めて整合性を確認する。 */
    public function update(
        UpdateAttendanceRecordRequest $request,
        AttendanceRecord $attendanceRecord
    ): AttendanceRecordResource {
        $data = $request->validated();

        try {
            $record = DB::transaction(function () use ($attendanceRecord, $data): AttendanceRecord {
                $record = AttendanceRecord::query()->lockForUpdate()->findOrFail($attendanceRecord->getKey());

                $date = $data['date'] ?? CarbonImmutable::parse($record->work_date)->toDateString();
                $clockIn = $data['clock_in'] ?? CarbonImmutable::parse($record->clock_in_at)->format('H:i:s');
                $clockOut = $record->clock_out_at === null
                    ? null
                    : CarbonImmutable::parse($record->clock_out_at)->format('H:i:s');

                if (array_key_exists('clock_out', $data)) {
                    $clockOut = $data['clock_out'];
                }

                if (
                    (array_key_exists('clock_in', $data) || array_key_exists('clock_out', $data))
                    && $clockOut !== null
                    && $clockOut <= $clockIn
                ) {
                    throw ValidationException::withMessages([
                        'clock_out' => StoreAttendanceRecordRequest::CLOCK_ORDER,
                    ]);
                }

                if (array_key_exists('date', $data)) {
                    $record->work_date = $date;
                }

                if (array_key_exists('date', $data) || array_key_exists('clock_in', $data)) {
                    $record->clock_in_at = $date . ' ' . $clockIn;
                }

                if (array_key_exists('date', $data) || array_key_exists('clock_out', $data)) {
                    $record->clock_out_at = $clockOut === null ? null : $date . ' ' . $clockOut;
                }

                if (array_key_exists('comment', $data)) {
                    $record->comment = $data['comment'];
                }

                if ($record->isDirty()) {
                    $record->save();
                }

                return $record;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages([
                'date' => StoreAttendanceRecordRequest::DUPLICATE_DATE,
            ]);
        }

        return new AttendanceRecordResource($record->load(['user:id,name', 'breaks']));
    }

    /** 本人または管理者の操作で勤怠を削除する。 */
    public function destroy(AttendanceRecord $attendanceRecord): Response
    {
        $this->authorize('delete', $attendanceRecord);
        $attendanceRecord->delete();

        return response()->noContent();
    }
}

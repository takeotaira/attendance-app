<?php

namespace App\Services;

use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use Carbon\CarbonImmutable;

class AttendanceRecordData
{
    private const TIMEZONE = 'Asia/Tokyo';

    /** 指定勤怠の承認待ちの申請を取得する。 */
    public function pendingCorrection(AttendanceRecord $attendance): ?AttendanceCorrectionRequest
    {
        return AttendanceCorrectionRequest::query()
            ->where('attendance_record_id', $attendance->id)
            ->whereNull('approved_at')
            ->latest('id')
            ->first();
    }

    /** 一覧に表示する勤怠時刻と合計時間を整形する。 */
    public function formatListRecord(?AttendanceRecord $record): array
    {
        if ($record === null) {
            return [
                'id' => null,
                'clock_in' => '',
                'clock_out' => '',
                'total_break_time' => '',
                'total_time' => '',
            ];
        }

        $clockIn = CarbonImmutable::parse($record->clock_in_at, self::TIMEZONE);
        $clockOut = $record->clock_out_at === null
            ? null
            : CarbonImmutable::parse($record->clock_out_at, self::TIMEZONE);

        $completedBreaks = $record->breaks->whereNotNull('break_out_at');
        $breakSeconds = $completedBreaks->sum(function (BreakTime $break): int {
            $start = CarbonImmutable::parse($break->break_in_at, self::TIMEZONE);
            $end = CarbonImmutable::parse($break->break_out_at, self::TIMEZONE);

            return max(0, $end->timestamp - $start->timestamp);
        });

        return [
            'id' => $record->id,
            'clock_in' => $clockIn->format('H:i'),
            'clock_out' => $clockOut?->format('H:i') ?? '',
            'total_break_time' => $completedBreaks->isEmpty()
                ? ''
                : $this->formatDuration($breakSeconds),
            'total_time' => $clockOut === null
                ? ''
                : $this->formatDuration(max(0, $clockOut->timestamp - $clockIn->timestamp - $breakSeconds)),
        ];
    }

    /** 勤怠詳細に表示する時刻・休憩・備考を整形する。 */
    public function formatDetailRecord(
        AttendanceRecord $attendance,
        ?AttendanceCorrectionRequest $application = null,
    ): array {
        $date = CarbonImmutable::parse($attendance->work_date, self::TIMEZONE);

        $breaks = $application?->breaks
            ?? $attendance->breaks->map(fn (BreakTime $break): array => [
                'break_in' => $break->break_in_at,
                'break_out' => $break->break_out_at,
            ])->values()->all();

        return [
            'id' => $attendance->id,
            'year' => $date->format('Y年'),
            'date' => $date->format('n月j日'),
            'clock_in' => $this->formatDetailTime($application?->clock_in_at ?? $attendance->clock_in_at),
            'clock_out' => $this->formatDetailTime($application?->clock_out_at ?? $attendance->clock_out_at),
            'breaks' => array_map(fn (array $break): array => [
                'break_in' => $this->formatDetailTime($break['break_in']),
                'break_out' => $this->formatDetailTime($break['break_out']),
            ], $breaks),
            'comment' => $application?->comment ?? $attendance->comment ?? '',
        ];
    }

    /** 入力された休憩時刻を勤務日と組み合わせる。 */
    public function formatSubmittedBreaks(string $date, array $validated): array
    {
        $breaks = [];

        foreach ($validated['new_break_in'] ?? [] as $index => $start) {
            if ($start === null) {
                continue;
            }

            $end = $validated['new_break_out'][$index];
            $breaks[] = [
                'break_in' => "$date $start:00",
                'break_out' => "$date $end:00",
            ];
        }

        return $breaks;
    }

    private function formatDuration(int $seconds): string
    {
        return sprintf('%d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }

    private function formatDetailTime(?string $value): string
    {
        return $value === null
            ? ''
            : CarbonImmutable::parse($value, self::TIMEZONE)->format('H:i');
    }
}

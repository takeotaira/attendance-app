<?php

namespace App\Http\Resources;

use App\Models\AttendanceCorrectionRequest;
use App\Models\BreakTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceRecordResource extends JsonResource
{
    /**
     * 一覧・詳細で共用する勤怠JSONを組み立てる。
     */
    public function toArray($request): array
    {
        $detail = $this->resource->relationLoaded('applications');

        $breakSeconds = $this->breaks->sum(
            fn (BreakTime $break): int => $this->duration($break->break_in_at, $break->break_out_at)
        );
        $workSeconds = $this->duration($this->clock_in_at, $this->clock_out_at);

        return [
            'id' => $this->id,
            'user_id' => $this->when(! $detail, $this->user_id),
            'user_name' => $this->when(! $detail, fn (): ?string => $this->user?->name),
            'user' => $this->when($detail, fn (): ?array => $this->user?->only(['id', 'name'])),
            'date' => CarbonImmutable::parse($this->work_date)->toDateString(),
            'clock_in' => $this->formatTime($this->clock_in_at),
            'clock_out' => $this->formatTime($this->clock_out_at),
            'total_time' => $this->when(! $detail, $this->clock_out_at === null
                ? null
                : $this->formatDuration(max(0, $workSeconds - $breakSeconds))),
            'total_break_time' => $this->when(! $detail, $this->formatDuration($breakSeconds)),
            'breaks' => $this->when($detail, fn () => $this->breaks->map(
                fn (BreakTime $break): array => [
                    'id' => $break->id,
                    'break_in' => $this->formatTime($break->break_in_at),
                    'break_out' => $this->formatTime($break->break_out_at),
                ]
            )->values()),
            'applications' => $this->whenLoaded('applications', fn () => $this->applications->map(
                fn (AttendanceCorrectionRequest $application): array => [
                    'id' => $application->id,
                    'clock_in' => $this->formatTime($application->clock_in_at),
                    'clock_out' => $this->formatTime($application->clock_out_at),
                    'breaks' => $application->breaks,
                    'comment' => $application->comment,
                    'approved_at' => $application->approved_at,
                ]
            )->values()),
            'comment' => $this->comment,
        ];
    }

    private function duration(?string $start, ?string $end): int
    {
        if ($start === null || $end === null) {
            return 0;
        }

        return max(0, CarbonImmutable::parse($end)->getTimestamp() - CarbonImmutable::parse($start)->getTimestamp());
    }

    private function formatTime(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value)->format('H:i:s');
    }

    private function formatDuration(int $seconds): string
    {
        return sprintf('%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }
}

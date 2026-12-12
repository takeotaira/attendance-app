<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceReportController extends Controller
{
    private const TIMEZONE = 'Asia/Tokyo';
    private const DAILY_STANDARD_SECONDS = 8 * 60 * 60;
    private const LONG_WORK_SECONDS = 10 * 60 * 60;

    /**
     * ログイン中の一般ユーザー本人の勤怠を当月と過去5か月分集計する。
     *
     * @param Request $request ログイン中のユーザーを取得するリクエスト
     * @return View 基本サマリー、月次推移、当月の異常検知を表示する画面
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_if((bool) $user->admin_status, 403);

        $currentMonth = CarbonImmutable::now(self::TIMEZONE)->startOfMonth();
        $firstMonth = $currentMonth->subMonthsNoOverflow(5);

        $days = AttendanceRecord::query()
            ->where('user_id', $user->getKey())
            ->where('work_date', '>=', $firstMonth->toDateString())
            ->where('work_date', '<', $currentMonth->addMonth()->toDateString())
            ->with('breaks')
            ->get()
            ->map(function (AttendanceRecord $record): array {
                $clockIn = CarbonImmutable::parse($record->clock_in_at, self::TIMEZONE);
                $clockOut = $record->clock_out_at === null
                    ? null
                    : CarbonImmutable::parse($record->clock_out_at, self::TIMEZONE);
                $workSeconds = $clockOut === null
                    ? 0
                    : $this->workSeconds($record, $clockIn, $clockOut);

                return [
                    'month' => CarbonImmutable::parse($record->work_date)->format('Y-m'),
                    'completed' => $clockOut !== null,
                    'work_seconds' => $workSeconds,
                    'overtime_seconds' => max(0, $workSeconds - self::DAILY_STANDARD_SECONDS),
                    'late' => $clockIn->format('H:i:s') > '09:00:00',
                    'early' => $clockOut !== null && $clockOut->format('H:i:s') < '18:00:00',
                    'long' => $workSeconds > self::LONG_WORK_SECONDS,
                ];
            });

        $daysByMonth = $days->groupBy('month');
        $monthlyTrend = collect(range(0, 5))->map(
            function (int $offset) use ($firstMonth, $daysByMonth): array {
                $month = $firstMonth->addMonthsNoOverflow($offset)->format('Y-m');
                $records = $daysByMonth->get($month, collect());

                return [
                    'month' => $month,
                    'work_seconds' => $records->sum('work_seconds'),
                    'overtime_seconds' => $records->sum('overtime_seconds'),
                ];
            }
        );

        $totalWork = $days->sum('work_seconds');
        $completedDays = $days->where('completed', true)->count();
        $thisMonth = $daysByMonth->get($currentMonth->format('Y-m'), collect());

        return view('reports.index', [
            'summary' => [
                'total_work_minutes' => intdiv($totalWork, 60),
                'total_overtime_minutes' => intdiv($days->sum('overtime_seconds'), 60),
                'avg_work_minutes' => $completedDays > 0
                    ? intdiv($totalWork, $completedDays * 60)
                    : 0,
            ],
            'monthlyTrend' => $monthlyTrend->map(static fn (array $row): array => [
                'month' => $row['month'],
                'work_minutes' => intdiv($row['work_seconds'], 60),
                'overtime_minutes' => intdiv($row['overtime_seconds'], 60),
            ]),
            'anomalies' => [
                'late_count' => $thisMonth->where('late', true)->count(),
                'early_leave_count' => $thisMonth->where('early', true)->count(),
                'long_work_count' => $thisMonth->where('long', true)->count(),
            ],
        ]);
    }

    /**
     * 退勤済みの勤怠について、完了した休憩を差し引いた実働秒数を返す。
     */
    private function workSeconds(
        AttendanceRecord $record,
        CarbonImmutable $clockIn,
        CarbonImmutable $clockOut
    ): int {
        $breakSeconds = $record->breaks
            ->filter(fn (BreakTime $break): bool => $break->break_out_at !== null)
            ->sum(function (BreakTime $break): int {
                $start = CarbonImmutable::parse($break->break_in_at, self::TIMEZONE);
                $end = CarbonImmutable::parse($break->break_out_at, self::TIMEZONE);

                return max(0, $end->getTimestamp() - $start->getTimestamp());
            });

        return max(0, $clockOut->getTimestamp() - $clockIn->getTimestamp() - $breakSeconds);
    }
}

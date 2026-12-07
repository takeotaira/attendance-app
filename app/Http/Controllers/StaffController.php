<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StaffController extends Controller
{
    private const TIMEZONE = 'Asia/Tokyo';

    public function index(): View
    {
        $users = User::query()
            ->where('admin_status', false)
            ->orderBy('id')
            ->get(['id', 'name', 'email']);

        return view('admin.staff-list', [
            'users' => $users,
        ]);
    }

    public function attendance(Request $request, string $id): View
    {
        $validated = $request->validate([
            'date' => ['sometimes', 'required', 'date_format:Y-m'],
        ]);

        $staff = $this->findStaff($id);
        $date = $this->resolveMonth($validated['date'] ?? null);

        return view('admin.staff-attendance-list', [
            'user' => $staff,
            'date' => $date,
            'previousMonth' => $date->subMonth()->format('Y-m'),
            'nextMonth' => $date->addMonth()->format('Y-m'),
            'formattedAttendanceRecords' => $this->monthlyRows($staff, $date),
        ]);
    }

    public function exportAttendance(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'min:1'],
            'year_month' => ['required', 'date_format:Y-m'],
        ]);

        $staff = $this->findStaff($validated['user_id']);
        $date = $this->resolveMonth($validated['year_month']);
        $rows = $this->monthlyRows($staff, $date);
        $filename = sprintf('attendance-%d-%s.csv', $staff->id, $date->format('Y-m'));

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'w');

            // Excelで日本語の見出しを開けるようUTF-8 BOMを付ける。
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['日付', '出勤', '退勤', '休憩', '合計'], ',', '"', '');

            foreach ($rows as $row) {
                fputcsv($output, [
                    $row['date'],
                    $row['clock_in'],
                    $row['clock_out'],
                    $row['total_break_time'],
                    $row['total_time'],
                ], ',', '"', '');
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function findStaff(string|int $id): User
    {
        return User::query()
            ->where('admin_status', false)
            ->findOrFail($id);
    }

    private function resolveMonth(?string $month): CarbonImmutable
    {
        $date = $month === null
            ? CarbonImmutable::now(self::TIMEZONE)->startOfMonth()
            : CarbonImmutable::createFromFormat('!Y-m', $month, self::TIMEZONE);

        return $date->locale('ja');
    }

    private function monthlyRows(User $staff, CarbonImmutable $month): array
    {
        $endOfMonth = $month->endOfMonth();

        $records = AttendanceRecord::query()
            ->with('breaks')
            ->where('user_id', $staff->id)
            ->whereBetween('work_date', [$month->toDateString(), $endOfMonth->toDateString()])
            ->get()
            ->keyBy('work_date');

        $rows = [];

        for ($day = $month; $day <= $endOfMonth; $day = $day->addDay()) {
            $record = $records->get($day->toDateString());

            $rows[] = [
                'date' => $day->isoFormat('MM/DD(ddd)'),
                ...$this->formatRecord($record),
            ];
        }

        return $rows;
    }

    private function formatRecord(?AttendanceRecord $record): array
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

    private function formatDuration(int $seconds): string
    {
        return sprintf('%d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }
}
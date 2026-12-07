<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttendanceCorrectionRequest as CorrectionRequest;
use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    private const TIMEZONE = 'Asia/Tokyo';

    public function index(Request $request): View
    {
        $user = $request->user();
        $now = now(self::TIMEZONE)->locale('ja');
        $attendance = $this->findAttendance($user->id, $now->toDateString());

        $user->attendance_status = match (true) {
            $attendance === null => '勤務外',
            $attendance->clock_out_at !== null => '退勤済',
            $this->findOpenBreak($attendance) !== null => '休憩中',
            default => '出勤中',
        };

        return view('user.attendance-register', [
            'user' => $user,
            'formattedDate' => $now->isoFormat('YYYY年M月D日(ddd)'),
            'formattedTime' => $now->format('H:i'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:clock_in,clock_out,break_in,break_out'],
        ]);

        $user = $request->user();
        $now = now(self::TIMEZONE);
        $workDate = $now->toDateString();
        $stampTime = $now->toDateTimeString();
        $action = $validated['action'];

        DB::transaction(function () use ($user, $workDate, $stampTime, $action): void {
            User::query()->lockForUpdate()->findOrFail($user->id);

            if ($action === 'clock_in') {
                AttendanceRecord::firstOrCreate([
                    'user_id' => $user->id,
                    'work_date' => $workDate,
                ], [
                    'clock_in_at' => $stampTime,
                ]);

                return;
            }

            $attendance = $this->findAttendance($user->id, $workDate);
            abort_if($attendance === null || $attendance->clock_out_at !== null, 409);

            $openBreak = $this->findOpenBreak($attendance);

            if ($action === 'break_out') {
                abort_if($openBreak === null, 409);

                $openBreak->break_out_at = $stampTime;
                $openBreak->save();

                return;
            }

            abort_if($openBreak !== null, 409);

            if ($action === 'break_in') {
                $break = new BreakTime();
                $break->break_in_at = $stampTime;
                $attendance->breaks()->save($break);

                return;
            }

            $attendance->clock_out_at = $stampTime;
            $attendance->save();
        });

        return redirect('/attendance');
    }

    public function monthlyList(Request $request): View
    {
        $validated = $request->validate([
            'date' => ['sometimes', 'required', 'date_format:Y-m'],
        ]);

        $date = isset($validated['date'])
            ? CarbonImmutable::createFromFormat('!Y-m', $validated['date'], self::TIMEZONE)
            : CarbonImmutable::now(self::TIMEZONE)->startOfMonth();

        $date = $date->locale('ja');

        $records = AttendanceRecord::query()
            ->with('breaks')
            ->where('user_id', $request->user()->id)
            ->whereBetween('work_date', [
                $date->toDateString(),
                $date->endOfMonth()->toDateString(),
            ])
            ->get()
            ->keyBy('work_date');

        $formattedAttendanceRecords = [];

        for ($day = $date; $day->month === $date->month; $day = $day->addDay()) {
            $formattedAttendanceRecords[] = [
                'date' => $day->isoFormat('MM/DD(ddd)'),
                ...$this->formatListRecord($records->get($day->toDateString())),
            ];
        }

        return view('user.user-attendance-list', [
            'date' => $date,
            'previousMonth' => $date->subMonth()->format('Y-m'),
            'nextMonth' => $date->addMonth()->format('Y-m'),
            'formattedAttendanceRecords' => $formattedAttendanceRecords,
        ]);
    }

    public function show(Request $request, string $id): View
    {
        $user = $request->user();

        $attendance = AttendanceRecord::query()
            ->where('user_id', $user->id)
            ->with(['breaks' => fn ($query) => $query->orderBy('break_in_at')->orderBy('id')])
            ->findOrFail($id);

        $application = $this->pendingCorrection($attendance);

        return view('user.user-detail', [
            'user' => $user,
            'data' => $this->formatDetailRecord($attendance, $application) + [
                'application' => $application,
            ],
        ]);
    }

    public function submitCorrection(CorrectionRequest $request, string $id): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($request, $id, $validated): void {
            $attendance = AttendanceRecord::query()
                ->where('user_id', $request->user()->id)
                ->lockForUpdate()
                ->findOrFail($id);

            abort_if($this->pendingCorrection($attendance) !== null, 409);

            $date = $attendance->work_date;

            $correction = new AttendanceCorrectionRequest();
            $correction->attendance_record_id = $attendance->id;
            $correction->clock_in_at = $date . ' ' . $validated['new_clock_in'] . ':00';
            $correction->clock_out_at = $date . ' ' . $validated['new_clock_out'] . ':00';
            $correction->breaks = $this->formatSubmittedBreaks($date, $validated);
            $correction->comment = $validated['comment'];
            $correction->save();
        });

        return redirect('/attendance/detail/' . $id);
    }

    public function applicationList(Request $request): View
    {
        $user = $request->user();

        $formattedApplications = AttendanceCorrectionRequest::query()
            ->join(
                'attendance_records',
                'attendance_records.id',
                '=',
                'attendance_correction_requests.attendance_record_id',
            )
            ->where('attendance_records.user_id', $user->id)
            ->select([
                'attendance_correction_requests.*',
                'attendance_records.work_date',
            ])
            ->orderByDesc('attendance_correction_requests.id')
            ->get()
            ->map(fn (AttendanceCorrectionRequest $application) => [
                'approval_status' => $application->approved_at === null ? '承認待ち' : '承認済み',
                'date' => CarbonImmutable::parse($application->work_date)->format('Y/m/d'),
                'comment' => $application->comment,
                'application_date' => $application->created_at?->format('Y/m/d') ?? '',
                'attendance_record_id' => $application->attendance_record_id,
            ]);

        return view('user.user-application-list', [
            'user' => $user,
            'formattedApplications' => $formattedApplications,
        ]);
    }

    public function dailyList(Request $request): View
    {
        $validated = $request->validate([
            'date' => ['sometimes', 'required', 'date_format:Y-m-d'],
        ]);

        $date = isset($validated['date'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $validated['date'], self::TIMEZONE)
            : CarbonImmutable::today(self::TIMEZONE);

        $attendanceRecords = AttendanceRecord::query()
            ->with('breaks')
            ->where('work_date', $date->toDateString())
            ->get()
            ->keyBy('user_id')
            ->map(fn (AttendanceRecord $record) => [
                'user_id' => $record->user_id,
                ...$this->formatListRecord($record),
            ]);

        return view('admin.admin-attendance-list', [
            'date' => $date,
            'previousDay' => $date->subDay()->toDateString(),
            'nextDay' => $date->addDay()->toDateString(),
            'users' => User::query()->whereKey($attendanceRecords->keys()->all())->orderBy('id')->get(),
            'attendanceRecords' => $attendanceRecords,
        ]);
    }

    public function adminShow(string $id): View
    {
        $attendance = AttendanceRecord::query()
            ->with(['breaks' => fn ($query) => $query->orderBy('break_in_at')->orderBy('id')])
            ->findOrFail($id);

        return view('admin.admin-detail', [
            'user' => User::findOrFail($attendance->user_id),
            'hasPendingCorrection' => $this->pendingCorrection($attendance) !== null,
            'attendanceRecord' => $this->formatDetailRecord($attendance),
        ]);
    }

    public function adminUpdate(CorrectionRequest $request, string $id): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($id, $validated): void {
            $ownerId = AttendanceRecord::findOrFail($id)->user_id;
            User::query()->lockForUpdate()->findOrFail($ownerId);

            $attendance = AttendanceRecord::query()->lockForUpdate()->findOrFail($id);
            abort_if($this->pendingCorrection($attendance) !== null, 409);

            $date = $attendance->work_date;
            $attendance->clock_in_at = $date . ' ' . $validated['new_clock_in'] . ':00';
            $attendance->clock_out_at = $date . ' ' . $validated['new_clock_out'] . ':00';
            $attendance->comment = $validated['comment'];
            $attendance->save();

            $attendance->breaks()->delete();

            foreach ($this->formatSubmittedBreaks($date, $validated) as $times) {
                $break = new BreakTime();
                $break->break_in_at = $times['break_in'];
                $break->break_out_at = $times['break_out'];
                $attendance->breaks()->save($break);
            }
        });

        return redirect()->route('admin.attendance.show', ['id' => $id]);
    }

    private function findAttendance(int $userId, string $workDate): ?AttendanceRecord
    {
        return AttendanceRecord::query()
            ->where('user_id', $userId)
            ->where('work_date', $workDate)
            ->first();
    }

    private function findOpenBreak(AttendanceRecord $attendance): ?BreakTime
    {
        return $attendance->breaks()->whereNull('break_out_at')->first();
    }

    private function pendingCorrection(AttendanceRecord $attendance): ?AttendanceCorrectionRequest
    {
        return AttendanceCorrectionRequest::query()
            ->where('attendance_record_id', $attendance->id)
            ->whereNull('approved_at')
            ->latest('id')
            ->first();
    }

    private function formatListRecord(?AttendanceRecord $record): array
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

    private function formatDetailRecord(
        AttendanceRecord $attendance,
        ?AttendanceCorrectionRequest $application = null,
    ): array {
        $date = CarbonImmutable::parse($attendance->work_date, self::TIMEZONE);

        $breaks = $application?->breaks
            ?? $attendance->breaks->map(fn (BreakTime $break) => [
                'break_in' => $break->break_in_at,
                'break_out' => $break->break_out_at,
            ])->values()->all();

        return [
            'id' => $attendance->id,
            'year' => $date->format('Y年'),
            'date' => $date->format('n月j日'),
            'clock_in' => $this->formatDetailTime($application?->clock_in_at ?? $attendance->clock_in_at),
            'clock_out' => $this->formatDetailTime($application?->clock_out_at ?? $attendance->clock_out_at),
            'breaks' => array_map(fn (array $break) => [
                'break_in' => $this->formatDetailTime($break['break_in']),
                'break_out' => $this->formatDetailTime($break['break_out']),
            ], $breaks),
            'comment' => $application?->comment ?? $attendance->comment ?? '',
        ];
    }

    private function formatSubmittedBreaks(string $date, array $validated): array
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
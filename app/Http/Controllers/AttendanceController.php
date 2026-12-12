<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttendanceCorrectionRequest as CorrectionRequest;
use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceRecord;
use App\Services\AttendanceRecordData;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    private const TIMEZONE = 'Asia/Tokyo';

    public function __construct(private AttendanceRecordData $recordData)
    {
    }

    /** ログイン中のユーザーの月次勤怠一覧を表示する。 */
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
                ...$this->recordData->formatListRecord($records->get($day->toDateString())),
            ];
        }

        return view('user.user-attendance-list', [
            'date' => $date,
            'previousMonth' => $date->subMonth()->format('Y-m'),
            'nextMonth' => $date->addMonth()->format('Y-m'),
            'formattedAttendanceRecords' => $formattedAttendanceRecords,
        ]);
    }

    /** 本人の勤怠詳細と承認待ちの申請内容を表示する。 */
    public function show(Request $request, string $id): View
    {
        $user = $request->user();

        $attendance = AttendanceRecord::query()
            ->where('user_id', $user->id)
            ->with(['breaks' => static function (HasMany $query): void {
                $query->orderBy('break_in_at')->orderBy('id');
            }])
            ->findOrFail($id);

        $application = $this->recordData->pendingCorrection($attendance);

        return view('user.user-detail', [
            'user' => $user,
            'data' => $this->recordData->formatDetailRecord($attendance, $application) + [
                'application' => $application,
            ],
        ]);
    }

    /** 本人の勤怠に対する修正申請を登録する。 */
    public function submitCorrection(CorrectionRequest $request, string $id): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($request, $id, $validated): void {
            $attendance = AttendanceRecord::query()
                ->where('user_id', $request->user()->id)
                ->lockForUpdate()
                ->findOrFail($id);

            abort_if($this->recordData->pendingCorrection($attendance) !== null, 409);

            $date = $attendance->work_date;

            $correction = new AttendanceCorrectionRequest();
            $correction->attendance_record_id = $attendance->id;
            $correction->clock_in_at = $date . ' ' . $validated['new_clock_in'] . ':00';
            $correction->clock_out_at = $date . ' ' . $validated['new_clock_out'] . ':00';
            $correction->breaks = $this->recordData->formatSubmittedBreaks($date, $validated);
            $correction->comment = $validated['comment'];
            $correction->save();
        });

        return redirect('/attendance/detail/' . $id);
    }
}

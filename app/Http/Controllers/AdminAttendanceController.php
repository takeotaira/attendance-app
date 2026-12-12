<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttendanceCorrectionRequest as CorrectionRequest;
use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use App\Models\User;
use App\Services\AttendanceRecordData;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminAttendanceController extends Controller
{
    private const TIMEZONE = 'Asia/Tokyo';

    public function __construct(private AttendanceRecordData $recordData)
    {
    }

    /** 指定日の日次勤怠一覧を表示する。 */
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
            ->map(fn (AttendanceRecord $record): array => [
                'user_id' => $record->user_id,
                ...$this->recordData->formatListRecord($record),
            ]);

        return view('admin.admin-attendance-list', [
            'date' => $date,
            'previousDay' => $date->subDay()->toDateString(),
            'nextDay' => $date->addDay()->toDateString(),
            'users' => User::query()->whereKey($attendanceRecords->keys()->all())->orderBy('id')->get(),
            'attendanceRecords' => $attendanceRecords,
        ]);
    }

    /** 指定されたスタッフの勤怠詳細を表示する。 */
    public function adminShow(string $id): View
    {
        $attendance = AttendanceRecord::query()
            ->with(['breaks' => static function (HasMany $query): void {
                $query->orderBy('break_in_at')->orderBy('id');
            }])
            ->findOrFail($id);

        return view('admin.admin-detail', [
            'user' => User::findOrFail($attendance->user_id),
            'hasPendingCorrection' => $this->recordData->pendingCorrection($attendance) !== null,
            'attendanceRecord' => $this->recordData->formatDetailRecord($attendance),
        ]);
    }

    /** 承認待ちの申請がない勤怠を管理者が更新する。 */
    public function adminUpdate(CorrectionRequest $request, string $id): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($id, $validated): void {
            $ownerId = AttendanceRecord::findOrFail($id)->user_id;
            User::query()->lockForUpdate()->findOrFail($ownerId);

            $attendance = AttendanceRecord::query()->lockForUpdate()->findOrFail($id);
            abort_if($this->recordData->pendingCorrection($attendance) !== null, 409);

            $date = $attendance->work_date;
            $attendance->clock_in_at = $date . ' ' . $validated['new_clock_in'] . ':00';
            $attendance->clock_out_at = $date . ' ' . $validated['new_clock_out'] . ':00';
            $attendance->comment = $validated['comment'];
            $attendance->save();

            $attendance->breaks()->delete();

            foreach ($this->recordData->formatSubmittedBreaks($date, $validated) as $times) {
                $break = new BreakTime();
                $break->break_in_at = $times['break_in'];
                $break->break_out_at = $times['break_out'];
                $attendance->breaks()->save($break);
            }
        });

        return redirect()->route('admin.attendance.show', ['id' => $id]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AttendanceStampController extends Controller
{
    private const TIMEZONE = 'Asia/Tokyo';

    /** 当日の勤務状態と日時を表示する。 */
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

    /** 出退勤または休憩の打刻を記録する。 */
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
}

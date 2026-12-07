<?php

namespace App\Http\Controllers;

use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CorrectionApplicationController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $isAdmin = $user->can('access-admin');

        $query = AttendanceCorrectionRequest::query()
            ->join(
                'attendance_records',
                'attendance_records.id',
                '=',
                'attendance_correction_requests.attendance_record_id',
            )
            ->join('users', 'users.id', '=', 'attendance_records.user_id')
            ->select([
                'attendance_correction_requests.id',
                'attendance_correction_requests.attendance_record_id',
                'attendance_correction_requests.comment',
                'attendance_correction_requests.approved_at',
                'attendance_correction_requests.created_at',
                'attendance_records.work_date',
                'users.name as staff_name',
            ])
            ->orderByDesc('attendance_correction_requests.id');

        if (! $isAdmin) {
            $query->where('attendance_records.user_id', $user->id);
        }

        $formattedApplications = $query->get()
            ->map(fn (AttendanceCorrectionRequest $application): array => [
                'id' => $application->id,
                'attendance_record_id' => $application->attendance_record_id,
                'approval_status' => $application->approved_at === null ? '承認待ち' : '承認済み',
                'staff_name' => $application->staff_name,
                'date' => CarbonImmutable::parse($application->work_date)->format('Y/m/d'),
                'comment' => $application->comment,
                'application_date' => $application->created_at?->format('Y/m/d') ?? '',
            ]);

        return view(
            $isAdmin ? 'admin.admin-application-list' : 'user.user-application-list',
            [
                'user' => $user,
                'formattedApplications' => $formattedApplications,
            ],
        );
    }

    public function show(string $attendance_correct_request_id): View
    {
        $application = AttendanceCorrectionRequest::findOrFail($attendance_correct_request_id);
        $attendance = AttendanceRecord::findOrFail($application->attendance_record_id);
        $staff = User::findOrFail($attendance->user_id);
        $date = CarbonImmutable::parse($attendance->work_date, 'Asia/Tokyo');

        return view('admin.admin-application-detail', [
            'user' => $staff,
            'application' => [
                'id' => $application->id,
                'year' => $date->format('Y年'),
                'date' => $date->format('n月j日'),
                'clock_in' => $this->formatTime($application->clock_in_at),
                'clock_out' => $this->formatTime($application->clock_out_at),
                'breaks' => array_map(fn (array $break): array => [
                    'break_in' => $this->formatTime($break['break_in']),
                    'break_out' => $this->formatTime($break['break_out']),
                ], $application->breaks),
                'comment' => $application->comment,
                'approved' => $application->approved_at !== null,
            ],
        ]);
    }

    public function approve(string $attendance_correct_request_id): RedirectResponse
    {
        $application = AttendanceCorrectionRequest::findOrFail($attendance_correct_request_id);
        $attendance = AttendanceRecord::findOrFail($application->attendance_record_id);

        DB::transaction(function () use ($application, $attendance): void {
            User::query()->lockForUpdate()->findOrFail($attendance->user_id);

            $lockedAttendance = AttendanceRecord::query()
                ->lockForUpdate()
                ->findOrFail($attendance->id);

            $lockedApplication = AttendanceCorrectionRequest::query()
                ->lockForUpdate()
                ->findOrFail($application->id);

            if ($lockedApplication->approved_at !== null) {
                return;
            }

            $lockedAttendance->clock_in_at = $lockedApplication->clock_in_at;
            $lockedAttendance->clock_out_at = $lockedApplication->clock_out_at;
            $lockedAttendance->comment = $lockedApplication->comment;
            $lockedAttendance->save();

            $lockedAttendance->breaks()->delete();

            foreach ($lockedApplication->breaks as $times) {
                $break = new BreakTime();
                $break->break_in_at = $times['break_in'];
                $break->break_out_at = $times['break_out'];
                $lockedAttendance->breaks()->save($break);
            }

            $lockedApplication->approved_at = now('Asia/Tokyo')->toDateTimeString();
            $lockedApplication->save();
        });

        return redirect()->route('correction-applications.show', [
            'attendance_correct_request_id' => $application->id,
        ]);
    }

    private function formatTime(?string $value): string
    {
        return $value === null
            ? ''
            : CarbonImmutable::parse($value, 'Asia/Tokyo')->format('H:i');
    }
}
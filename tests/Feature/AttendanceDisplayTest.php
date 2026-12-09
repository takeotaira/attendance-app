<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class AttendanceDisplayTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshVerifiedTestingDatabase;
    }

    public function refreshDatabase(): void
    {
        if (DB::connection()->getDatabaseName() !== 'testing') {
            throw new RuntimeException('テスト用DB testing を指定してください。');
        }

        $this->refreshVerifiedTestingDatabase();
    }

    public function test_attendance_page_displays_the_current_date_and_time(): void
    {
        $this->withoutVite();
        $user = User::factory()->create();

        $this->travelTo(Carbon::parse('2026-12-09 14:30:00', 'Asia/Tokyo'), function () use ($user): void {
            $this->actingAs($user)
                ->get('/attendance')
                ->assertOk()
                ->assertSee('2026年12月9日(水)')
                ->assertSee('value="14:30"', false);
        });
    }

    /**
     * @dataProvider attendanceStatuses
     */
    public function test_attendance_page_displays_the_correct_status(
        bool $hasAttendance,
        ?string $clockOut,
        bool $hasOpenBreak,
        string $expectedStatus,
    ): void {
        $this->withoutVite();
        $user = User::factory()->create();

        $this->travelTo(Carbon::parse('2026-12-09 18:30:00', 'Asia/Tokyo'), function () use (
            $user,
            $hasAttendance,
            $clockOut,
            $hasOpenBreak,
            $expectedStatus,
        ): void {
            if ($hasAttendance) {
                $attendanceId = DB::table('attendance_records')->insertGetId([
                    'user_id' => $user->id,
                    'work_date' => '2026-12-09',
                    'clock_in_at' => '2026-12-09 09:00:00',
                    'clock_out_at' => $clockOut,
                ]);

                if ($hasOpenBreak) {
                    DB::table('breaks')->insert([
                        'attendance_record_id' => $attendanceId,
                        'break_in_at' => '2026-12-09 18:00:00',
                        'break_out_at' => null,
                    ]);
                }
            }

            $this->actingAs($user)
                ->get('/attendance')
                ->assertOk()
                ->assertSeeText($expectedStatus);
        });
    }

    public static function attendanceStatuses(): array
    {
        return [
            '勤務外' => [false, null, false, '勤務外'],
            '出勤中' => [true, null, false, '出勤中'],
            '休憩中' => [true, null, true, '休憩中'],
            '退勤済' => [true, '2026-12-09 18:00:00', false, '退勤済'],
        ];
    }
}

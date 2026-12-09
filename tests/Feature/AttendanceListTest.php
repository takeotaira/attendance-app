<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class AttendanceListTest extends TestCase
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

    public function test_monthly_list_shows_only_the_signed_in_users_attendance(): void
    {
        $this->withoutVite();
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->createAttendance($user, '2026-12-09');
        $this->createAttendance($otherUser, '2026-12-10', '07:13:00');

        $this->actingAs($user)
            ->get('/attendance/list?date=2026-12')
            ->assertOk()
            ->assertSeeText('09:00')
            ->assertSeeText('18:00')
            ->assertSeeText('1:00')
            ->assertSeeText('8:00')
            ->assertDontSeeText('07:13');
    }

    public function test_monthly_list_defaults_to_the_current_month_and_can_change_months(): void
    {
        $this->withoutVite();
        $user = User::factory()->create();

        $this->createAttendance($user, '2026-11-09', '08:15:00');
        $this->createAttendance($user, '2026-12-09');
        $this->createAttendance($user, '2027-01-09', '10:15:00');

        $this->actingAs($user);
        $this->travelTo(Carbon::parse('2026-12-09 14:30:00', 'Asia/Tokyo'), function (): void {
            $this->get('/attendance/list')
                ->assertOk()
                ->assertSeeText('2026/12')
                ->assertSee('href="?date=2026-11"', false)
                ->assertSee('href="?date=2027-01"', false)
                ->assertSeeText('09:00')
                ->assertDontSeeText('08:15')
                ->assertDontSeeText('10:15');

            $this->get('/attendance/list?date=2026-11')
                ->assertOk()
                ->assertSeeText('2026/11')
                ->assertSeeText('08:15')
                ->assertDontSeeText('10:15');

            $this->get('/attendance/list?date=2027-01')
                ->assertOk()
                ->assertSeeText('2027/01')
                ->assertSeeText('10:15')
                ->assertDontSeeText('08:15');
        });
    }

    public function test_monthly_list_links_to_the_selected_attendance_detail(): void
    {
        $this->withoutVite();
        $user = User::factory()->create(['name' => '勤怠テスト担当者']);
        $attendanceId = $this->createAttendance($user, '2026-12-09');
        $detailPath = "/attendance/detail/$attendanceId";

        $this->actingAs($user)
            ->get('/attendance/list?date=2026-12')
            ->assertOk()
            ->assertSee('href="' . url($detailPath) . '"', false);

        $this->get($detailPath)
            ->assertOk()
            ->assertSeeText('勤怠詳細')
            ->assertSee('value="勤怠テスト担当者"', false)
            ->assertSee('value="09:00"', false)
            ->assertSee('value="18:00"', false)
            ->assertSee('value="12:00"', false)
            ->assertSee('value="13:00"', false);
    }

    public function test_admin_daily_list_shows_the_selected_days_attendance(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['admin_status' => true]);
        $staff = User::factory()->create(['name' => '当日のスタッフ']);
        $otherStaff = User::factory()->create(['name' => '別日のスタッフ']);

        $attendanceId = $this->createAttendance($staff, '2026-12-09');
        $this->createAttendance($otherStaff, '2026-12-08');

        $this->actingAs($admin)
            ->get('/admin/attendance/list?date=2026-12-09')
            ->assertOk()
            ->assertSeeText('当日のスタッフ')
            ->assertDontSeeText('別日のスタッフ')
            ->assertSeeText('09:00')
            ->assertSeeText('18:00')
            ->assertSeeText('1:00')
            ->assertSeeText('8:00')
            ->assertSee('href="' . url("/admin/attendance/$attendanceId") . '"', false);
    }

    private function createAttendance(
        User $user,
        string $date,
        string $clockIn = '09:00:00',
    ): int {
        $attendanceId = DB::table('attendance_records')->insertGetId([
            'user_id' => $user->id,
            'work_date' => $date,
            'clock_in_at' => "$date $clockIn",
            'clock_out_at' => "$date 18:00:00",
        ]);

        DB::table('breaks')->insert([
            'attendance_record_id' => $attendanceId,
            'break_in_at' => "$date 12:00:00",
            'break_out_at' => "$date 13:00:00",
        ]);

        return $attendanceId;
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class StaffAttendanceTest extends TestCase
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

    public function test_admin_can_view_staff_names_emails_and_monthly_links(): void
    {
        $this->withoutVite();

        $admin = User::factory()->create([
            'email' => 'admin-list-test@example.com',
            'admin_status' => true,
        ]);
        $staff = User::factory()->create([
            'name' => '一覧テスト担当者',
            'email' => 'staff-list-test@example.com',
        ]);

        $this->actingAs($admin)
            ->get('/admin/staff/list')
            ->assertOk()
            ->assertSeeText($staff->name)
            ->assertSeeText($staff->email)
            ->assertDontSeeText($admin->email)
            ->assertSee('href="' . url("/admin/attendance/staff/{$staff->id}") . '"', false);
    }

    public function test_staff_monthly_list_shows_the_selected_staff_and_month(): void
    {
        $this->withoutVite();

        $admin = User::factory()->create(['admin_status' => true]);
        $staff = User::factory()->create(['name' => '月次テスト担当者']);
        $otherStaff = User::factory()->create();
        $path = "/admin/attendance/staff/{$staff->id}";

        $attendanceId = $this->createAttendance($staff, '2026-12-09', '09:00:00');
        $this->createAttendance($staff, '2026-11-09', '08:15:00');
        $this->createAttendance($staff, '2027-01-09', '10:15:00');
        $this->createAttendance($otherStaff, '2026-12-09', '07:13:00');

        $this->actingAs($admin)
            ->get("$path?date=2026-12")
            ->assertOk()
            ->assertSeeText('月次テスト担当者さんの勤怠')
            ->assertSeeText('2026/12')
            ->assertSeeText('09:00')
            ->assertDontSeeText('07:13')
            ->assertSee('href="?date=2026-11"', false)
            ->assertSee('href="?date=2027-01"', false)
            ->assertSee('href="' . url("/admin/attendance/$attendanceId") . '"', false);

        $this->get("$path?date=2026-11")
            ->assertOk()
            ->assertSeeText('08:15');

        $this->get("$path?date=2027-01")
            ->assertOk()
            ->assertSeeText('10:15');

        $this->get("/admin/attendance/$attendanceId")
            ->assertOk()
            ->assertSee('value="月次テスト担当者"', false);
    }

    public function test_csv_contains_only_the_selected_staff_and_month(): void
    {
        $admin = User::factory()->create(['admin_status' => true]);
        $staff = User::factory()->create();
        $otherStaff = User::factory()->create();

        $attendanceId = $this->createAttendance($staff, '2026-12-09', '09:00:00');
        $this->createAttendance($staff, '2026-11-09', '08:15:00');
        $this->createAttendance($otherStaff, '2026-12-09', '07:13:00');

        DB::table('breaks')->insert([
            'attendance_record_id' => $attendanceId,
            'break_in_at' => '2026-12-09 12:00:00',
            'break_out_at' => '2026-12-09 13:00:00',
        ]);

        $response = $this->actingAs($admin)->post('/export', [
            'user_id' => $staff->id,
            'year_month' => '2026-12',
        ]);

        $response->assertOk()
            ->assertDownload("attendance-{$staff->id}-2026-12.csv");

        $csv = $response->streamedContent();

        $this->assertStringContainsString('日付,出勤,退勤,休憩,合計', $csv);
        $this->assertStringContainsString('12/09(水),09:00,18:00,1:00,8:00', $csv);
        $this->assertStringNotContainsString('08:15', $csv);
        $this->assertStringNotContainsString('07:13', $csv);
    }

    private function createAttendance(User $staff, string $date, string $clockIn): int
    {
        return DB::table('attendance_records')->insertGetId([
            'user_id' => $staff->id,
            'work_date' => $date,
            'clock_in_at' => "$date $clockIn",
            'clock_out_at' => "$date 18:00:00",
        ]);
    }
}

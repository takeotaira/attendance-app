<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class AdminAttendanceUpdateTest extends TestCase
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

    public function test_admin_can_update_attendance_and_the_staff_member_sees_the_changes(): void
    {
        $this->withoutVite();

        $admin = User::factory()->create(['admin_status' => true]);
        $staff = User::factory()->create();
        $attendanceId = $this->createAttendance($staff);
        $path = "/admin/attendance/$attendanceId";
        $input = $this->correctionInput();

        $this->actingAs($admin)
            ->from($path)
            ->post($path, array_replace($input, ['comment' => '']))
            ->assertRedirect($path)
            ->assertSessionHasErrors(['comment' => '備考を記入してください']);

        $this->post($path, $input)
            ->assertSessionHasNoErrors()
            ->assertRedirect($path);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceId,
            'clock_in_at' => '2026-12-09 09:30:00',
            'clock_out_at' => '2026-12-09 18:00:00',
            'comment' => '管理者の直接修正',
        ]);

        $this->assertDatabaseHas('breaks', [
            'attendance_record_id' => $attendanceId,
            'break_in_at' => '2026-12-09 12:00:00',
            'break_out_at' => '2026-12-09 13:00:00',
        ]);

        $this->actingAs($staff)
            ->get("/attendance/detail/$attendanceId")
            ->assertOk()
            ->assertSee('value="18:00"', false)
            ->assertSee('value="管理者の直接修正"', false);
    }

    public function test_pending_correction_blocks_a_direct_admin_update(): void
    {
        $this->withoutVite();

        $admin = User::factory()->create(['admin_status' => true]);
        $staff = User::factory()->create();
        $attendanceId = $this->createAttendance($staff);
        $path = "/admin/attendance/$attendanceId";

        DB::table('attendance_correction_requests')->insert([
            'attendance_record_id' => $attendanceId,
            'clock_in_at' => '2026-12-09 09:15:00',
            'clock_out_at' => '2026-12-09 17:30:00',
            'breaks' => '[]',
            'comment' => '承認待ちの申請',
            'approved_at' => null,
        ]);

        $this->actingAs($admin)
            ->get($path)
            ->assertOk()
            ->assertSeeText('承認待ちのため修正はできません。')
            ->assertDontSee('class="form__button--submit"', false);

        $this->post($path, $this->correctionInput())->assertStatus(409);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceId,
            'clock_in_at' => '2026-12-09 09:00:00',
            'clock_out_at' => '2026-12-09 17:00:00',
            'comment' => null,
        ]);
    }

    private function createAttendance(User $staff): int
    {
        return DB::table('attendance_records')->insertGetId([
            'user_id' => $staff->id,
            'work_date' => '2026-12-09',
            'clock_in_at' => '2026-12-09 09:00:00',
            'clock_out_at' => '2026-12-09 17:00:00',
        ]);
    }

    private function correctionInput(): array
    {
        return [
            'new_clock_in' => '09:30',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00'],
            'new_break_out' => ['13:00'],
            'comment' => '管理者の直接修正',
        ];
    }
}

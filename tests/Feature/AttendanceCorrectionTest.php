<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class AttendanceCorrectionTest extends TestCase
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

    /**
     * @dataProvider invalidCorrections
     */
    public function test_invalid_correction_displays_the_required_error(
        array $overrides,
        string $field,
        string $message,
    ): void {
        $staff = User::factory()->create();
        $attendanceId = $this->createAttendance($staff);
        $detailPath = "/attendance/detail/$attendanceId";

        $this->actingAs($staff)
            ->from($detailPath)
            ->post($detailPath, array_replace($this->validCorrection(), $overrides))
            ->assertRedirect($detailPath)
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('attendance_correction_requests', 0);
    }

    public static function invalidCorrections(): array
    {
        return [
            '出勤が退勤より後' => [
                ['new_clock_in' => '19:00'],
                'new_clock_out',
                '出勤時間もしくは退勤時間が不適切な値です',
            ],
            '休憩開始が出勤より前' => [
                ['new_break_in' => ['08:00']],
                'new_break_in.0',
                '休憩時間が不適切な値です',
            ],
            '休憩終了が退勤より後' => [
                ['new_break_out' => ['19:00']],
                'new_break_out.0',
                '休憩時間もしくは退勤時間が不適切な値です',
            ],
            '備考が未入力' => [
                ['comment' => ''],
                'comment',
                '備考を記入してください',
            ],
        ];
    }

    public function test_staff_can_submit_a_correction_and_an_admin_can_approve_it(): void
    {
        $this->withoutVite();

        $staff = User::factory()->create(['name' => '申請テスト担当者']);
        $admin = User::factory()->create(['admin_status' => true]);
        $attendanceId = $this->createAttendance($staff);
        $detailPath = "/attendance/detail/$attendanceId";
        $listPath = '/stamp_correction_request/list';

        $this->actingAs($staff)
            ->post($detailPath, $this->validCorrection())
            ->assertRedirect($detailPath);

        $applicationId = DB::table('attendance_correction_requests')
            ->where('attendance_record_id', $attendanceId)
            ->value('id');

        $this->assertNotNull($applicationId);
        $this->assertDatabaseHas('attendance_correction_requests', [
            'id' => $applicationId,
            'comment' => '打刻修正テスト',
            'approved_at' => null,
        ]);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceId,
            'clock_in_at' => '2026-12-09 09:00:00',
            'clock_out_at' => '2026-12-09 17:00:00',
        ]);

        $this->get($listPath)
            ->assertOk()
            ->assertViewIs('user.user-application-list')
            ->assertViewHas('formattedApplications', fn ($rows) =>
                $rows->firstWhere('id', $applicationId)['approval_status'] === '承認待ち'
            );

        $this->get($detailPath)
            ->assertOk()
            ->assertSeeText('承認待ちのため修正はできません。')
            ->assertSee('value="18:00"', false);

        $approvalPath = "/stamp_correction_request/approve/$applicationId";

        $this->actingAs($admin)
            ->get($listPath)
            ->assertOk()
            ->assertViewIs('admin.admin-application-list')
            ->assertSeeText('申請テスト担当者')
            ->assertSee('href="' . url($approvalPath) . '"', false);

        $this->get($approvalPath)
            ->assertOk()
            ->assertSeeText('打刻修正テスト');

        $this->post($approvalPath)->assertRedirect($approvalPath);
        $this->get($approvalPath)->assertOk()->assertSeeText('承認済み');

        $this->assertDatabaseHas('attendance_records', [
            'id' => $attendanceId,
            'clock_in_at' => '2026-12-09 09:30:00',
            'clock_out_at' => '2026-12-09 18:00:00',
            'comment' => '打刻修正テスト',
        ]);

        $this->assertDatabaseCount('breaks', 1);
        $this->assertDatabaseHas('breaks', [
            'attendance_record_id' => $attendanceId,
            'break_in_at' => '2026-12-09 12:15:00',
            'break_out_at' => '2026-12-09 13:00:00',
        ]);

        $this->actingAs($staff)
            ->get($listPath)
            ->assertOk()
            ->assertViewHas('formattedApplications', fn ($rows) =>
                $rows->firstWhere('id', $applicationId)['approval_status'] === '承認済み'
            );

        $this->get($detailPath)
            ->assertOk()
            ->assertSee('value="18:00"', false)
            ->assertSee('value="打刻修正テスト"', false)
            ->assertDontSeeText('承認待ちのため修正はできません。');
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

    private function validCorrection(): array
    {
        return [
            'new_clock_in' => '09:30',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:15', ''],
            'new_break_out' => ['13:00', ''],
            'comment' => '打刻修正テスト',
        ];
    }
}

<?php

namespace Tests\Feature;

use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class AttendanceRecordWriteApiTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshTestingDatabase;
    }

    private const ENDPOINT = '/api/v1/attendance-records';

    public function refreshDatabase(): void
    {
        if (DB::connection()->getDatabaseName() !== 'testing') {
            throw new RuntimeException('テスト用DB testing を指定してください。');
        }

        $this->refreshTestingDatabase();
    }

    public function test_guest_cannot_write_attendance(): void
    {
        $record = $this->createAttendance(User::factory()->create());

        $this->postJson(self::ENDPOINT, [])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);

        $this->putJson(self::ENDPOINT . '/' . $record->id, ['comment' => '変更'])
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);

        $this->deleteJson(self::ENDPOINT . '/' . $record->id)
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_authenticated_user_can_create_own_attendance(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        $response = $this->postJson(self::ENDPOINT, [
            'user_id' => $otherUser->id,
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '登録テスト',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.date', '2026-12-01');

        $this->assertDatabaseHas('attendance_records', [
            'id' => $response->json('data.id'),
            'user_id' => $user->id,
            'work_date' => '2026-12-01',
            'clock_in_at' => '2026-12-01 09:00:00',
            'clock_out_at' => '2026-12-01 18:00:00',
            'comment' => '登録テスト',
        ]);
    }

    public function test_invalid_create_returns_japanese_validation_errors(): void
    {
        $user = User::factory()->create();
        $this->createAttendance($user);
        Sanctum::actingAs($user, ['*']);

        $this->postJson(self::ENDPOINT, [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.date.0', '勤怠日は必須です。')
            ->assertJsonPath('errors.clock_in.0', '出勤時刻は必須です。');

        $this->postJson(self::ENDPOINT, [
            'date' => '2026-12-01',
            'clock_in' => '09:00:00',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.date.0', 'この日付の勤怠は既に登録されています。');

        $this->assertDatabaseCount('attendance_records', 1);
    }

    public function test_owner_can_update_only_the_sent_fields(): void
    {
        $user = User::factory()->create();
        $record = $this->createAttendance($user);
        Sanctum::actingAs($user, ['*']);

        $this->putJson(self::ENDPOINT . '/' . $record->id, [
            'date' => '2026-12-01',
            'clock_out' => '19:00:00',
        ])->assertOk()->assertJsonPath('data.clock_out', '19:00:00');

        $this->patchJson(self::ENDPOINT . '/' . $record->id, [
            'comment' => '部分更新',
        ])->assertOk()->assertJsonPath('data.comment', '部分更新');

        $this->patchJson(self::ENDPOINT . '/' . $record->id, [
            'clock_in' => '20:00:00',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.clock_out.0', '退勤時刻は出勤時刻より後の時刻を指定してください。');

        $this->assertDatabaseHas('attendance_records', [
            'id' => $record->id,
            'work_date' => '2026-12-01',
            'clock_in_at' => '2026-12-01 09:00:00',
            'clock_out_at' => '2026-12-01 19:00:00',
            'comment' => '部分更新',
        ]);
    }

    public function test_other_user_cannot_update_or_delete_attendance(): void
    {
        $record = $this->createAttendance(User::factory()->create());
        Sanctum::actingAs(User::factory()->create(), ['*']);

        $this->putJson(self::ENDPOINT . '/' . $record->id, ['comment' => '変更'])
            ->assertForbidden()
            ->assertExactJson(['error' => 'この操作を実行する権限がありません。']);

        $this->deleteJson(self::ENDPOINT . '/' . $record->id)
            ->assertForbidden()
            ->assertExactJson(['error' => 'この操作を実行する権限がありません。']);

        $this->assertDatabaseHas('attendance_records', [
            'id' => $record->id,
            'comment' => null,
        ]);
    }

    public function test_owner_can_delete_attendance_and_its_related_records(): void
    {
        $user = User::factory()->create();
        $record = $this->createAttendance($user);

        $break = new BreakTime();
        $break->break_in_at = '2026-12-01 12:00:00';
        $break->break_out_at = '2026-12-01 13:00:00';
        $record->breaks()->save($break);

        $application = new AttendanceCorrectionRequest();
        $application->clock_in_at = '2026-12-01 09:00:00';
        $application->clock_out_at = '2026-12-01 19:00:00';
        $application->breaks = [];
        $application->comment = '退勤時刻の修正';
        $record->applications()->save($application);

        Sanctum::actingAs($user, ['*']);

        $this->deleteJson(self::ENDPOINT . '/' . $record->id)->assertNoContent();
        $this->assertDatabaseMissing('attendance_records', ['id' => $record->id]);
        $this->assertDatabaseMissing('breaks', ['id' => $break->id]);
        $this->assertDatabaseMissing('attendance_correction_requests', ['id' => $application->id]);
    }

    public function test_admin_can_update_and_delete_another_users_attendance(): void
    {
        $record = $this->createAttendance(User::factory()->create());
        Sanctum::actingAs(User::factory()->create(['admin_status' => true]), ['*']);

        $this->patchJson(self::ENDPOINT . '/' . $record->id, ['comment' => '管理者更新'])
            ->assertOk()
            ->assertJsonPath('data.comment', '管理者更新');

        $this->deleteJson(self::ENDPOINT . '/' . $record->id)->assertNoContent();
        $this->assertDatabaseMissing('attendance_records', ['id' => $record->id]);
    }

    public function test_writes_to_a_missing_attendance_return_json_404(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);
        $url = self::ENDPOINT . '/999999999';
        $error = ['error' => '勤怠情報が見つかりませんでした。'];

        $this->putJson($url, ['comment' => '変更'])
            ->assertNotFound()
            ->assertExactJson($error);

        $this->deleteJson($url)
            ->assertNotFound()
            ->assertExactJson($error);
    }

    private function createAttendance(User $user): AttendanceRecord
    {
        return AttendanceRecord::query()->create([
            'user_id' => $user->id,
            'work_date' => '2026-12-01',
            'clock_in_at' => '2026-12-01 09:00:00',
            'clock_out_at' => '2026-12-01 18:00:00',
        ]);
    }
}

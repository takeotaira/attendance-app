<?php

namespace Tests\Feature;

use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class AttendanceRecordReadApiTest extends TestCase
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

    public function test_guest_can_filter_and_paginate_attendance_records(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $first = $this->createAttendance($user, '2026-12-02');
        $this->createAttendance($user, '2026-12-01');
        $this->createAttendance($user, '2026-11-30');
        $this->createAttendance($otherUser, '2026-12-03');

        $query = http_build_query([
            'user_id' => $user->id,
            'month' => '2026-12',
            'per_page' => 1,
        ]);

        $this->getJson(self::ENDPOINT . '?' . $query)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.0.user_name', $user->name)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.total', 2);
    }

    public function test_guest_can_read_attendance_details_with_related_data(): void
    {
        $user = User::factory()->create();
        $attendance = $this->createAttendance($user, '2026-12-02');

        $break = new BreakTime();
        $break->break_in_at = '2026-12-02 12:00:00';
        $break->break_out_at = '2026-12-02 13:00:00';
        $attendance->breaks()->save($break);

        $application = new AttendanceCorrectionRequest();
        $application->clock_in_at = '2026-12-02 09:00:00';
        $application->clock_out_at = '2026-12-02 19:00:00';
        $application->breaks = [];
        $application->comment = '退勤時刻の修正';
        $attendance->applications()->save($application);

        $this->getJson(self::ENDPOINT . '/' . $attendance->id)
            ->assertOk()
            ->assertJsonPath('data.id', $attendance->id)
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.name', $user->name)
            ->assertJsonPath('data.breaks.0.id', $break->id)
            ->assertJsonPath('data.breaks.0.break_in', '12:00:00')
            ->assertJsonPath('data.breaks.0.break_out', '13:00:00')
            ->assertJsonPath('data.applications.0.id', $application->id)
            ->assertJsonPath('data.applications.0.comment', '退勤時刻の修正');
    }

    public function test_nonexistent_attendance_returns_the_specified_json_error(): void
    {
        $this->getJson(self::ENDPOINT . '/999999999')
            ->assertNotFound()
            ->assertExactJson(['error' => '勤怠情報が見つかりませんでした。']);
    }

    private function createAttendance(User $user, string $date): AttendanceRecord
    {
        return AttendanceRecord::query()->create([
            'user_id' => $user->id,
            'work_date' => $date,
            'clock_in_at' => "$date 09:00:00",
            'clock_out_at' => "$date 18:00:00",
        ]);
    }
}

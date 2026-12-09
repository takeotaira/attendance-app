<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class AttendanceStampTest extends TestCase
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

    public function test_clock_in_saves_the_time_and_only_creates_one_record_per_day(): void
    {
        $this->withoutVite();
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->get('/attendance')->assertOk()->assertSee('value="clock_in"', false);

        $this->stampAt('09:00', 'clock_in');
        $this->stampAt('09:05', 'clock_in');

        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $user->id,
            'work_date' => '2026-12-09',
            'clock_in_at' => '2026-12-09 09:00:00',
        ]);

        $this->get('/attendance')
            ->assertOk()
            ->assertSeeText('出勤中')
            ->assertDontSee('value="clock_in"', false);
    }

    public function test_staff_can_start_and_end_multiple_breaks(): void
    {
        $this->withoutVite();
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->stampAt('09:00', 'clock_in');
        $this->get('/attendance')->assertOk()->assertSee('value="break_in"', false);

        $this->stampAt('12:00', 'break_in');
        $this->get('/attendance')
            ->assertOk()
            ->assertSeeText('休憩中')
            ->assertSee('value="break_out"', false);

        $this->stampAt('13:00', 'break_out');
        $this->get('/attendance')->assertOk()->assertSeeText('出勤中');

        $this->stampAt('15:00', 'break_in');
        $this->stampAt('15:15', 'break_out');

        $attendanceId = DB::table('attendance_records')
            ->where('user_id', $user->id)
            ->value('id');

        $this->assertDatabaseCount('breaks', 2);
        $this->assertDatabaseHas('breaks', [
            'attendance_record_id' => $attendanceId,
            'break_in_at' => '2026-12-09 12:00:00',
            'break_out_at' => '2026-12-09 13:00:00',
        ]);
        $this->assertDatabaseHas('breaks', [
            'attendance_record_id' => $attendanceId,
            'break_in_at' => '2026-12-09 15:00:00',
            'break_out_at' => '2026-12-09 15:15:00',
        ]);
    }

    public function test_clock_out_saves_the_time_and_prevents_a_second_clock_out(): void
    {
        $this->withoutVite();
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->stampAt('09:00', 'clock_in');
        $this->get('/attendance')->assertOk()->assertSee('value="clock_out"', false);

        $this->stampAt('18:00', 'clock_out');
        $this->get('/attendance')
            ->assertOk()
            ->assertSeeText('退勤済')
            ->assertSeeText('お疲れ様でした。')
            ->assertDontSee('value="clock_out"', false);

        $this->stampAt('18:05', 'clock_out', 409);

        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $user->id,
            'work_date' => '2026-12-09',
            'clock_out_at' => '2026-12-09 18:00:00',
        ]);
    }

    private function stampAt(string $time, string $action, int $expectedStatus = 302): void
    {
        $this->travelTo(Carbon::parse("2026-12-09 $time", 'Asia/Tokyo'));

        $response = $this->post('/attendance', ['action' => $action]);
        $response->assertStatus($expectedStatus);

        if ($expectedStatus === 302) {
            $response->assertRedirect('/attendance');
        }
    }
}

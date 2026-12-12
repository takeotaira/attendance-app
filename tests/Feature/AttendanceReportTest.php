<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class AttendanceReportTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as private refreshTestingDatabase;
    }

    public function refreshDatabase(): void
    {
        if (DB::connection()->getDatabaseName() !== 'testing') {
            throw new RuntimeException('テスト用DB testing を指定してください。');
        }

        $this->refreshTestingDatabase();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/attendance/report')
            ->assertRedirect('/login');
    }

    public function test_report_aggregates_only_the_signed_in_users_attendance(): void
    {
        // 当月の開始日や曜日に依存せず、月次集計の期待値を固定する。
        $this->travelTo(now('Asia/Tokyo')->setDate(2026, 12, 11)->setTime(12, 0));

        // user1に加え、他のユーザーの勤怠も登録される。
        $this->seed(DatabaseSeeder::class);
        $user = User::query()->where('email', 'user1@example.com')->firstOrFail();

        $response = $this->actingAs($user)->get('/attendance/report');

        $response->assertOk()
            ->assertViewIs('reports.index')
            ->assertViewHas('summary', [
                'total_work_minutes' => 44640,
                'total_overtime_minutes' => 600,
                'avg_work_minutes' => 485,
            ])
            ->assertViewHas('anomalies', [
                'late_count' => 2,
                'early_leave_count' => 1,
                'long_work_count' => 1,
            ])
            ->assertSeeText('744h 0m')
            ->assertSeeText('10h 0m')
            ->assertSeeText('8h 5m');

        $trend = $response->viewData('monthlyTrend');

        $this->assertSame(
            ['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'],
            $trend->pluck('month')->all(),
        );
        $this->assertSame(
            [7200, 7200, 7200, 7200, 7200, 8640],
            $trend->pluck('work_minutes')->all(),
        );
        $this->assertSame(
            [0, 0, 0, 0, 0, 600],
            $trend->pluck('overtime_minutes')->all(),
        );
    }

    public function test_report_displays_zeroes_when_the_user_has_no_attendance(): void
    {
        $user = User::factory()->create([
            'admin_status' => false,
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($user)->get('/attendance/report');

        $response->assertOk()
            ->assertViewHas('summary', [
                'total_work_minutes' => 0,
                'total_overtime_minutes' => 0,
                'avg_work_minutes' => 0,
            ])
            ->assertViewHas('anomalies', [
                'late_count' => 0,
                'early_leave_count' => 0,
                'long_work_count' => 0,
            ]);

        $trend = $response->viewData('monthlyTrend');

        $this->assertCount(6, $trend);
        $this->assertSame(array_fill(0, 6, 0), $trend->pluck('work_minutes')->all());
        $this->assertSame(array_fill(0, 6, 0), $trend->pluck('overtime_minutes')->all());
    }
}

<?php

namespace Database\Seeders;

use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    private const REPORT_USER = 'user1@example.com';
    private const NORMAL_SHIFT = ['09:00:00', '18:00:00'];

    /**
     * デモユーザーと、勤怠一覧・レポートの確認用データを登録する。
     */
    public function run(): void
    {
        $accounts = [
            ['山田太郎', self::REPORT_USER, false],
            ['佐藤花子', 'user2@example.com', false],
            ['管理者', 'user3@example.com', true],
        ];

        $today = CarbonImmutable::today('Asia/Tokyo');
        $password = Hash::make('password');

        DB::transaction(function () use ($accounts, $today, $password): void {
            foreach ($accounts as [$name, $email, $isAdmin]) {
                $user = User::query()->firstOrNew(['email' => $email]);

                if (! $user->exists) {
                    $user->forceFill([
                        'name' => $name,
                        'password' => $password,
                        'admin_status' => $isAdmin,
                        'email_verified_at' => now(),
                    ])->save();
                }

                if ($email === self::REPORT_USER) {
                    $this->seedReportAttendance($user, $today->startOfMonth());
                    continue;
                }

                for ($day = $today->subWeeks(2); $day->lt($today); $day = $day->addDay()) {
                    if ($day->isWeekday()) {
                        $this->seedAttendance($user, $day, ...self::NORMAL_SHIFT);
                    }
                }
            }
        });
    }

    /**
     * 過去5か月の通常勤務と、当月の異常検知用の勤務を登録する。
     */
    private function seedReportAttendance(User $user, CarbonImmutable $currentMonth): void
    {
        $normalShifts = array_fill(0, 15, self::NORMAL_SHIFT);

        for ($monthsAgo = 5; $monthsAgo >= 1; $monthsAgo--) {
            $this->seedMonth($user, $currentMonth->subMonthsNoOverflow($monthsAgo), $normalShifts);
        }

        $this->seedMonth($user, $currentMonth, [
            ...array_fill(0, 10, self::NORMAL_SHIFT),
            ...array_fill(0, 3, ['09:00:00', '20:00:00']),
            ...array_fill(0, 2, ['09:30:00', '18:00:00']),
            ['09:00:00', '17:00:00'],
            ['08:00:00', '21:00:00'],
        ]);
    }

    /**
     * @param array<int, array{0: string, 1: string}> $shifts 平日に順に割り当てる出退勤時刻
     */
    private function seedMonth(User $user, CarbonImmutable $month, array $shifts): void
    {
        $day = $month->startOfMonth();

        foreach ($shifts as [$clockIn, $clockOut]) {
            while ($day->isWeekend()) {
                $day = $day->addDay();
            }

            $this->seedAttendance($user, $day, $clockIn, $clockOut);
            $day = $day->addDay();
        }
    }

    /**
     * 勤怠と固定休憩を登録する。同じユーザー・勤務日の既存勤怠は保持する。
     */
    private function seedAttendance(
        User $user,
        CarbonImmutable $day,
        string $clockIn,
        string $clockOut
    ): void {
        $date = $day->toDateString();
        $attendance = AttendanceRecord::query()->firstOrCreate(
            ['user_id' => $user->id, 'work_date' => $date],
            [
                'clock_in_at' => "$date $clockIn",
                'clock_out_at' => "$date $clockOut",
            ],
        );

        if ($attendance->wasRecentlyCreated) {
            $break = new BreakTime();
            $break->break_in_at = "$date 12:00:00";
            $break->break_out_at = "$date 13:00:00";
            $attendance->breaks()->save($break);
        }
    }
}

<?php

namespace App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;

class AttendanceRecordPolicy
{
    /** 本人または管理者に勤怠の更新を許可する。 */
    public function update(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return (bool) $user->admin_status
            || (int) $user->getKey() === (int) $attendanceRecord->user_id;
    }

    /** 更新と同じ条件で勤怠の削除を許可する。 */
    public function delete(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return $this->update($user, $attendanceRecord);
    }
}

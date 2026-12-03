<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceRecord extends Model
{
    use HasFactory;
        protected $fillable = [
        'user_id',
        'work_date',
        'clock_in_at',
        'clock_out_at',
        ];
    public function breaks(): HasMany
    {
        return $this->hasMany(BreakTime::class, 'attendance_record_id');
    }
}
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AttendanceSetting extends Model
{
    use HasFactory;

    /**
     * The name of the "created at" column (absent on this table).
     */
    public const CREATED_AT = null;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'attendance_settings';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'check_in_start',
        'late_threshold_time',
        'auto_alpa_time',
        'is_school_day',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_school_day' => 'boolean',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Build the standardized school_schedule payload shared by API v1 responses.
     *
     * @return array{check_in_start: string, late_threshold_time: string, auto_alpa_time: string, is_school_day: bool, timezone: string}
     */
    public static function schedulePayload(): array
    {
        $setting = static::query()->orderBy('id')->first();

        return [
            'check_in_start' => $setting?->check_in_start ?? '06:00:00',
            'late_threshold_time' => $setting?->late_threshold_time ?? '07:00:00',
            'auto_alpa_time' => $setting?->auto_alpa_time ?? '14:00:00',
            'is_school_day' => $setting?->is_school_day ?? true,
            'timezone' => (string) config('app.timezone', 'Asia/Jakarta'),
        ];
    }
}

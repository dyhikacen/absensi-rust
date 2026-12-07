<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'class_id',
        'nis',
        'qr_token',
        'full_name',
        'student_type',
        'is_suspended',
        'suspension_reason',
        'is_active',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_suspended' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Automatically generate a secure random qr_token when creating a student if empty.
     */
    protected static function booted(): void
    {
        static::creating(function (Student $student): void {
            if (blank($student->qr_token)) {
                $student->qr_token = bin2hex(random_bytes(16));
            }
        });
    }

    /**
     * Regenerate and persist a fresh random QR token when a student's card is lost or compromised.
     */
    public function regenerateQrToken(): string
    {
        $this->qr_token = bin2hex(random_bytes(16));
        $this->save();

        return $this->qr_token;
    }

    /**
     * Class assigned to this student.
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /**
     * Attendance records for this student.
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class, 'student_id');
    }

    /**
     * Pondok permission records for this student.
     */
    public function pondokPermissions(): HasMany
    {
        return $this->hasMany(PondokPermission::class, 'student_id');
    }

    public function isPondok(): bool
    {
        return $this->student_type === 'pondok';
    }
}

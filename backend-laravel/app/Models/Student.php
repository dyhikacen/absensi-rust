<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;

class Student extends Model implements AuthenticatableContract
{
    use Authenticatable;
    use HasApiTokens;
    use HasFactory;

    protected $table = 'students';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'class_id',
        'nis',
        'qr_token',
        'parent_pin',
        'full_name',
        'birth_date',
        'student_type',
        'is_suspended',
        'suspension_reason',
        'is_active',
    ];

    /**
     * Attributes hidden from generic model serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'parent_pin',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'is_suspended' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Automatically generate secure random qr_token when creating a student if empty.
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
     * Compute the effective 6-digit parent login PIN:
     * uses explicit admin override `parent_pin` when set, otherwise falls back to birth_date in `DDMMYY`.
     */
    public function getEffectiveParentPinAttribute(): ?string
    {
        if (filled($this->parent_pin)) {
            return (string) $this->parent_pin;
        }

        if ($this->birth_date === null) {
            return null;
        }

        return Carbon::parse($this->birth_date)->format('dmy');
    }

    public function hasCustomParentPinOverride(): bool
    {
        return filled($this->parent_pin);
    }

    /**
     * Generate a cryptographically random 6-digit numeric parent portal override PIN.
     */
    public static function generateParentPin(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Clear any custom parent PIN override (reverting back to birth_date DDMMYY) and revoke active parent tokens.
     */
    public function clearParentPinOverride(): void
    {
        $this->parent_pin = null;
        $this->save();

        $this->tokens()->delete();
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
     * Regenerate the student's 6-digit parent PIN and revoke any previously issued parent tokens.
     */
    public function regenerateParentPin(): string
    {
        $this->parent_pin = self::generateParentPin();
        $this->save();

        $this->tokens()->delete();

        return $this->parent_pin;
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

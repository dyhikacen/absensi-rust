<?php

namespace Tests\Unit;

use App\Models\Student;
use App\Services\StudentImportService;
use InvalidArgumentException;
use Tests\TestCase;

class StudentParentPinAndImportTest extends TestCase
{
    public function test_effective_parent_pin_computes_ddmmyy_or_custom_override(): void
    {
        $withoutBirthDate = new Student(['nis' => '2026001']);
        $this->assertNull($withoutBirthDate->effective_parent_pin);
        $this->assertFalse($withoutBirthDate->hasCustomParentPinOverride());

        $withBirthDate = new Student([
            'nis' => '2026001',
            'birth_date' => '2007-08-17',
            'parent_pin' => null,
        ]);
        $this->assertSame('170807', $withBirthDate->effective_parent_pin);
        $this->assertFalse($withBirthDate->hasCustomParentPinOverride());

        $withOverride = new Student([
            'nis' => '2026001',
            'birth_date' => '2007-08-17',
            'parent_pin' => '048291',
        ]);
        $this->assertSame('048291', $withOverride->effective_parent_pin);
        $this->assertTrue($withOverride->hasCustomParentPinOverride());
    }

    public function test_birth_date_normalizer_handles_iso_slash_dash_and_excel_serial(): void
    {
        $this->assertNull(StudentImportService::normalizeBirthDate(null));
        $this->assertNull(StudentImportService::normalizeBirthDate(''));
        $this->assertNull(StudentImportService::normalizeBirthDate(' - '));

        $this->assertSame('2007-08-17', StudentImportService::normalizeBirthDate('2007-08-17'));
        $this->assertSame('2007-08-17', StudentImportService::normalizeBirthDate('2007/08/17'));
        $this->assertSame('2007-08-17', StudentImportService::normalizeBirthDate('17/08/2007'));
        $this->assertSame('2007-08-07', StudentImportService::normalizeBirthDate('7/8/2007'));
        $this->assertSame('2007-08-17', StudentImportService::normalizeBirthDate('17-08-2007'));
        $this->assertSame('2007-08-17', StudentImportService::normalizeBirthDate(39311));
        $this->assertSame('2007-08-17', StudentImportService::normalizeBirthDate('39311.25'));

        $this->expectException(InvalidArgumentException::class);
        StudentImportService::normalizeBirthDate('31/02/2007');
    }
}

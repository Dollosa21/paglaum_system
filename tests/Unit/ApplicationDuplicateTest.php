<?php

namespace Tests\Unit;

use App\Support\ApplicationDuplicate;
use PHPUnit\Framework\TestCase;

class ApplicationDuplicateTest extends TestCase
{
    public function test_period_uses_assistance_period_then_student_school_year_then_default(): void
    {
        $this->assertSame('2026-2027', ApplicationDuplicate::period('student', [
            'Assistance period' => '2026-2027',
            'School year' => '2025-2026',
        ]));
        $this->assertSame('2025-2026', ApplicationDuplicate::period('student', ['School year' => '2025-2026']));
        $this->assertSame('Not specified', ApplicationDuplicate::period('beneficiary', []));
    }
}

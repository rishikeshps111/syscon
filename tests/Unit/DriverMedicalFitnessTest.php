<?php

namespace Tests\Unit;

use App\Support\DriverMedicalFitness;
use PHPUnit\Framework\TestCase;

class DriverMedicalFitnessTest extends TestCase
{
    public function test_expiry_uses_age_on_fitness_date(): void
    {
        $this->assertSame('2029-06-14', DriverMedicalFitness::expiry('1981-06-15', '2026-06-14'));
        $this->assertSame('2027-06-15', DriverMedicalFitness::expiry('1981-06-15', '2026-06-15'));
    }
}

<?php

namespace App\Support;

use Carbon\Carbon;

class DriverMedicalFitness
{
    public static function expiry(string $birthDate, string $fitnessDate): string
    {
        $birth = Carbon::parse($birthDate)->startOfDay();
        $fitness = Carbon::parse($fitnessDate)->startOfDay();
        $years = $birth->diffInYears($fitness);

        return $fitness->copy()->addYears($years < 45 ? 3 : 1)->toDateString();
    }
}

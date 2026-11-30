<?php

namespace Database\Seeders;

use App\Models\IssueCategory;
use App\Models\IssueSubcategory;
use Illuminate\Database\Seeder;

class IssueMasterSeeder extends Seeder
{
    public function run(): void
    {
        $groups = [
            'Driver Behaviour' => ['Misconduct', 'Arguments with passengers or staff', 'Indiscipline', 'Negligence'],
            'Accidents & Safety' => ['Accident', 'Reversing incident', 'Vehicle damage', 'Rash driving'],
            'Operational Issues' => ['Failure to report for duty', 'Unauthorised absenteeism', 'Refusal of duty', 'Schedule non-compliance'],
            'Other Remarks' => ['Additional observation'],
        ];
        foreach ($groups as $name => $subcategories) {
            $category = IssueCategory::firstOrCreate(['name' => $name], ['is_active' => true]);
            if (! $category->code) {
                $category->update(['code' => generate_code('Issue Category Module', $category->id, 3, 'ISC')]);
            }
            foreach ($subcategories as $subName) {
                $sub = IssueSubcategory::firstOrCreate(['issue_category_id' => $category->id, 'name' => $subName], ['is_active' => true]);
                if (! $sub->code) {
                    $sub->update(['code' => generate_code('Issue Subcategory Module', $sub->id, 3, 'ISS')]);
                }
            }
        }
    }
}

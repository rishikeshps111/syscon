<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('driver_profiles')->update(['badge_expiry_date' => null]);
        Schema::table('driver_profiles', function (Blueprint $table): void {
            $table->date('badge_issue_date')->nullable();
        });
        foreach (['driver_profiles', 'staff_profiles', 'housekeeping_profiles', 'controller_profiles', 'supervisor_profiles'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->string('bank_name')->nullable();
                $table->string('bank_branch')->nullable();
                $table->string('gender', 20)->nullable();
                $table->string('marital_status', 20)->nullable();
                $table->string('spouse_name')->nullable();
                $table->string('educational_qualification')->nullable();
                $table->string('identification_mark')->nullable();
                $table->string('blood_group', 10)->nullable();
                $table->date('exit_date')->nullable();
            });
        }
        Schema::table('driver_profiles', function (Blueprint $table): void {
            $table->date('medical_fitness_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('driver_profiles', function (Blueprint $table): void {
            $table->dropColumn('medical_fitness_date');
        });
        foreach (['driver_profiles', 'staff_profiles', 'housekeeping_profiles', 'controller_profiles', 'supervisor_profiles'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn(['bank_name', 'bank_branch', 'gender', 'marital_status', 'spouse_name',
                    'educational_qualification', 'identification_mark', 'blood_group', 'exit_date']);
            });
        }
        Schema::table('driver_profiles', function (Blueprint $table): void {
            $table->dropColumn('badge_issue_date');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['staff_profiles', 'controller_profiles', 'supervisor_profiles'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->text('address')->nullable();
                $table->string('emergency_contact_name')->nullable();
                $table->string('emergency_contact_no', 30)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['staff_profiles', 'controller_profiles', 'supervisor_profiles'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn(['address', 'emergency_contact_name', 'emergency_contact_no']);
            });
        }
    }
};

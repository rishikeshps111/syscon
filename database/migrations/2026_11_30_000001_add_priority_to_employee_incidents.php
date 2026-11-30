<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_incidents', function (Blueprint $table) {
            $table->string('priority', 10)->default('medium')->after('title');
        });
    }

    public function down(): void
    {
        Schema::table('employee_incidents', function (Blueprint $table) {
            $table->dropColumn('priority');
        });
    }
};

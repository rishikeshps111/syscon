<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_additional_depots', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('depot_id')->constrained('depots')->cascadeOnDelete();
            $table->primary(['user_id', 'depot_id']);
            $table->index('depot_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_additional_depots');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('trip_assignment_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->nullable()->constrained('trips')->nullOnDelete();
            $table->foreignId('trip_sheet_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->string('trip_code')->nullable();
            $table->foreignId('roster_id')->nullable()->constrained('rosters')->nullOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('transfer_id')->nullable()->index();
            $table->string('source', 32);
            $table->foreignId('old_driver_profile_id')->nullable();
            $table->foreignId('new_driver_profile_id')->nullable();
            $table->foreignId('old_vehicle_id')->nullable();
            $table->foreignId('new_vehicle_id')->nullable();
            $table->timestamp('changed_at');
            $table->index(['trip_sheet_entry_id', 'changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_assignment_histories');
    }
};

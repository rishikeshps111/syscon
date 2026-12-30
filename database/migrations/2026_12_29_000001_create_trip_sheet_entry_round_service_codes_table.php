<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_sheet_entry_round_service_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('trip_sheet_entry_id')
                ->constrained('trip_sheet_entries', 'id', 'entry_round_codes_entry_fk')->cascadeOnDelete();
            $table->unsignedInteger('round_no');
            $table->string('service_code');
            $table->unique(['trip_sheet_entry_id', 'round_no'], 'entry_round_service_code_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_sheet_entry_round_service_codes');
    }
};

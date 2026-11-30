<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issue_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable()->unique();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('issue_subcategories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_category_id')->constrained()->restrictOnDelete();
            $table->string('code')->nullable()->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['issue_category_id', 'name']);
        });
        Schema::create('employee_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('incident_date');
            $table->string('title');
            $table->boolean('is_trip_related')->default(false);
            $table->foreignId('trip_sheet_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('issue_category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('issue_subcategory_id')->nullable()->constrained()->nullOnDelete();
            $table->string('issue_label');
            $table->string('sub_issue_label')->nullable();
            $table->string('custom_issue')->nullable();
            $table->text('remarks');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['user_id', 'incident_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_incidents');
        Schema::dropIfExists('issue_subcategories');
        Schema::dropIfExists('issue_categories');
    }
};

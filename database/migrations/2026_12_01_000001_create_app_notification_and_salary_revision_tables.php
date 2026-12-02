<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('notification_batches', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('message');
            $table->string('priority', 10)->default('medium');
            $table->json('targeting')->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('recipient_count')->default(0);
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('notification_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40);
            $table->string('title');
            $table->text('body');
            $table->string('priority', 10)->default('medium');
            $table->json('payload')->nullable();
            $table->string('dedupe_key')->nullable()->unique();
            $table->string('status', 20)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'id']);
        });
        Schema::create('salary_revisions', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->foreignId('depot_id')->nullable()->constrained()->nullOnDelete();
            $table->date('effective_month');
            $table->decimal('percentage', 7, 3)->nullable();
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
        Schema::create('salary_revision_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salary_revision_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('salary_component_id')->constrained()->restrictOnDelete();
            $table->decimal('old_amount', 12, 2);
            $table->decimal('new_amount', 12, 2);
            $table->timestamps();
            $table->unique(['salary_revision_id', 'user_id']);
            $table->index(['user_id', 'salary_component_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_revision_items');
        Schema::dropIfExists('salary_revisions');
        Schema::dropIfExists('app_notifications');
        Schema::dropIfExists('notification_batches');
    }
};

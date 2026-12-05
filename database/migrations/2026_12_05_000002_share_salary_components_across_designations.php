<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_component_merge_conflicts', function (Blueprint $table): void {
            $table->id();
            $table->string('reference_table');
            $table->unsignedBigInteger('reference_id');
            $table->unsignedBigInteger('kept_component_id');
            $table->unsignedBigInteger('merged_component_id');
            $table->decimal('kept_amount', 12, 2);
            $table->decimal('discarded_amount', 12, 2);
            $table->timestamps();
        });

        $canonical = [];
        foreach (DB::table('salary_components')->orderBy('id')->get(['id', 'component_name', 'type']) as $component) {
            $key = mb_strtolower(trim($component->component_name)).'|'.$component->type;
            if (! isset($canonical[$key])) {
                $canonical[$key] = $component->id;
                continue;
            }
            $keepId = $canonical[$key];
            foreach (['salary_template_items' => 'salary_template_id',
                'user_salary_component_values' => 'user_id'] as $table => $ownerColumn) {
                if (! Schema::hasTable($table)) continue;
                foreach (DB::table($table)->where('salary_component_id', $component->id)->get() as $duplicate) {
                    $kept = DB::table($table)->where($ownerColumn, $duplicate->$ownerColumn)
                        ->where('salary_component_id', $keepId)->first();
                    if ($kept) {
                        if ((float) $kept->amount !== (float) $duplicate->amount) {
                            DB::table('salary_component_merge_conflicts')->insert([
                                'reference_table' => $table, 'reference_id' => $duplicate->id,
                                'kept_component_id' => $keepId, 'merged_component_id' => $component->id,
                                'kept_amount' => $kept->amount, 'discarded_amount' => $duplicate->amount,
                                'created_at' => now(), 'updated_at' => now(),
                            ]);
                        }
                        DB::table($table)->where('id', $duplicate->id)->delete();
                    } else {
                        DB::table($table)->where('id', $duplicate->id)->update(['salary_component_id' => $keepId]);
                    }
                }
            }
            if (Schema::hasTable('salary_revision_items')) {
                DB::table('salary_revision_items')->where('salary_component_id', $component->id)
                    ->update(['salary_component_id' => $keepId]);
            }
            if (Schema::hasTable('salary_component_assignments')) {
                DB::table('salary_component_assignments')->where('salary_component_id', $component->id)->delete();
            }
            DB::table('salary_components')->where('id', $component->id)->delete();
        }

        Schema::dropIfExists('salary_component_assignments');
        Schema::table('salary_components', function (Blueprint $table): void {
            $table->unique(['component_name', 'type'], 'salary_components_name_type_unique');
        });
    }

    public function down(): void
    {
        Schema::table('salary_components', function (Blueprint $table): void {
            $table->dropUnique('salary_components_name_type_unique');
        });
        Schema::create('salary_component_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('salary_component_id')->constrained('salary_components')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained('designations')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['salary_component_id', 'role_id', 'designation_id'], 'salary_component_assignments_unique');
        });
        Schema::dropIfExists('salary_component_merge_conflicts');
    }
};

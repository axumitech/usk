<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * État des modules du catalogue (PR 2a). Les pauses déjà posées sont reprises en « maintenance ».
 * platform_module_pauses n'est pas touchée : elle reste tenue à jour et reprend son rôle si l'on revient en arrière.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_states', function (Blueprint $table) {
            $table->id();
            $table->string('module', 40)->unique();
            $table->string('state', 20);
            $table->string('reason', 500)->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });

        Schema::create('module_state_changes', function (Blueprint $table) {
            $table->id();
            $table->string('module', 40)->index();
            $table->string('from_state', 20);
            $table->string('to_state', 20);
            $table->string('reason', 500);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        if (! Schema::hasTable('platform_module_pauses')) {
            return;
        }
        foreach (DB::table('platform_module_pauses')->orderBy('id')->get() as $pause) {
            DB::table('module_states')->insert([
                'module' => $pause->module, 'state' => 'maintenance', 'reason' => $pause->reason, 'changed_by' => $pause->paused_by,
                'revision' => 1, 'created_at' => $pause->created_at, 'updated_at' => $pause->updated_at,
            ]);
            DB::table('module_state_changes')->insert([
                'module' => $pause->module, 'from_state' => 'enabled', 'to_state' => 'maintenance', 'reason' => $pause->reason,
                'changed_by' => $pause->paused_by, 'created_at' => $pause->updated_at ?? now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('module_state_changes');
        Schema::dropIfExists('module_states');
    }
};

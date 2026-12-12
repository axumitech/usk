<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Opérations (PR 7) : registre des sauvegardes, vérifications et tests de restauration ; exécutions des tâches
 * planifiées ; déploiements. Ce sont des journaux : les commandes de sauvegarde fonctionnent sans eux.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_runs', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);
            $table->string('trigger', 16);
            $table->string('status', 16);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('file')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->string('engine', 16)->nullable();
            $table->unsignedInteger('tables')->nullable();
            $table->unsignedInteger('files')->nullable();
            $table->boolean('encrypted')->nullable();
            $table->text('message')->nullable();
            $table->timestamps();
            $table->index(['kind', 'status']);
            $table->index('created_at');
        });

        Schema::create('scheduled_task_runs', function (Blueprint $table) {
            $table->id();
            $table->string('task', 96);
            $table->string('expression', 64);
            $table->string('status', 16);
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->integer('exit_code')->nullable();
            $table->text('message')->nullable();
            $table->index(['task', 'started_at']);
            $table->index('started_at');
        });

        Schema::create('deployments', function (Blueprint $table) {
            $table->id();
            $table->string('commit', 40);
            $table->string('source', 16);
            $table->string('status', 16);
            $table->string('actor', 64)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('deployed_at');
            $table->index('deployed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deployments');
        Schema::dropIfExists('scheduled_task_runs');
        Schema::dropIfExists('backup_runs');
    }
};

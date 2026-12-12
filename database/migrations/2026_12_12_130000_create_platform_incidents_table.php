<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Incidents de sécurité ouverts à partir des alertes, dédupliqués par empreinte tant qu'ils ne sont pas résolus (PR 4). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_incidents', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->string('severity', 16);
            $table->string('status', 16)->default('open');
            $table->string('source', 64);
            $table->string('fingerprint', 64);
            $table->unsignedInteger('occurrences')->default(1);
            $table->timestamp('opened_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('acknowledged_at')->nullable();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['fingerprint', 'status']);
            $table->index(['status', 'last_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_incidents');
    }
};

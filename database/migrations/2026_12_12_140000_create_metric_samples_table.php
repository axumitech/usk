<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Monitoring maison (PR 6) : échantillons à la minute (48 h) puis agrégés à l'heure (90 jours). Aucune donnée métier. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('metric_samples', function (Blueprint $table) {
            $table->id();
            $table->string('metric', 48);
            $table->string('resolution', 8);
            $table->timestamp('bucket_at');
            $table->double('value');
            $table->double('max')->nullable();
            $table->unsignedInteger('samples')->default(1);
            $table->json('meta')->nullable();
            $table->unique(['metric', 'resolution', 'bucket_at']);
            $table->index(['resolution', 'bucket_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('metric_samples');
    }
};

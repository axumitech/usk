<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Identité visuelle de l'établissement, versionnée : un brouillon au plus, une version publiée, les anciennes archivées
 * (retour arrière). Sans ligne publiée, l'application garde l'identité par défaut définie dans le code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institution_brandings', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('version')->unique();
            $table->string('status', 16);
            $table->string('motto', 160);
            $table->json('colors');
            $table->string('reason', 500);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('restored_from')->nullable();
            $table->timestamps();
            $table->index(['status', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institution_brandings');
    }
};

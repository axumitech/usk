<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Table attendue par Professor::faculties() mais jamais créée : une faculté ne voyait pas ses nouveaux enseignants. */
    public function up(): void
    {
        if (! Schema::hasTable('faculty_professor')) {
            Schema::create('faculty_professor', function (Blueprint $table) {
                $table->foreignId('faculty_id')->constrained()->cascadeOnDelete();
                $table->foreignId('professor_id')->constrained()->cascadeOnDelete();
                $table->primary(['professor_id', 'faculty_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('faculty_professor');
    }
};

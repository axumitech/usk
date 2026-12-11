<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Additive : null signifie « rien de plus que le nom », l'ancien code ignore la colonne.
        Schema::table('student_profiles', function (Blueprint $table) {
            $table->json('shared_fields')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('student_profiles', function (Blueprint $table) {
            $table->dropColumn('shared_fields');
        });
    }
};

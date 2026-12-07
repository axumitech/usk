<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Seuil d’activation de l’inscription (% de la première tranche), réglable par l’établissement. Vide : valeur de la configuration. */
    public function up(): void
    {
        Schema::table('universities', function (Blueprint $table) {
            $table->unsignedTinyInteger('enrollment_activation_percentage')->nullable()->after('department_choice_year');
        });
    }

    public function down(): void
    {
        Schema::table('universities', function (Blueprint $table) {
            $table->dropColumn('enrollment_activation_percentage');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fiche complète et statut de l'établissement (PR 3). Colonnes additives uniquement.
 * is_active est conservé et reste synchronisé : il ne vaut faux que pour un établissement suspendu.
 * Les contacts, le logo et le favicon restent dans sites (universities.site_id).
 */
return new class extends Migration
{
    private const COLUMNS = ['status', 'description', 'country', 'city', 'website', 'timezone', 'locale', 'currency', 'date_format', 'academic_system', 'suspended_at', 'suspension_reason'];

    public function up(): void
    {
        Schema::table('universities', function (Blueprint $table) {
            $table->string('status', 20)->default('active');
            $table->text('description')->nullable();
            $table->string('country', 120)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('timezone', 64)->default('Africa/Kinshasa');
            $table->string('locale', 10)->default('fr');
            $table->string('currency', 3)->default('USD');
            $table->string('date_format', 20)->default('d/m/Y');
            $table->string('academic_system', 40)->default('LMD');
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason', 500)->nullable();
        });

        DB::table('universities')->where('is_active', false)->update(['status' => 'suspended']);
    }

    public function down(): void
    {
        Schema::table('universities', function (Blueprint $table) {
            $table->dropColumn(self::COLUMNS);
        });
    }
};

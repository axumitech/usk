<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Une adresse = un compte, sans tenir compte de la casse. Aucun compte n'est supprimé ni fusionné :
 * les collisions éventuelles sont conservées et signalées pour traitement par l'administration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('deactivated_at')->nullable()->index();
        });

        $collisions = DB::table('users')->selectRaw('lower(trim(email)) as address')->groupByRaw('lower(trim(email))')
            ->havingRaw('count(*) > 1')->pluck('address');
        DB::table('users')->orderBy('id')->select('id', 'email')->each(function ($user) use ($collisions) {
            $email = mb_strtolower(trim($user->email));
            if ($email !== $user->email && ! $collisions->contains($email)
                && ! DB::table('users')->where('email', $email)->where('id', '!=', $user->id)->exists()) {
                DB::table('users')->where('id', $user->id)->update(['email' => $email]);
            }
        });
        if ($collisions->isNotEmpty()) {
            Log::warning('Des comptes partagent une même adresse à la casse près : exécutez php artisan usk:email-collisions.', ['count' => $collisions->count()]);

            return;
        }
        if (in_array(DB::getDriverName(), ['sqlite', 'pgsql'], true)) {
            DB::statement('CREATE UNIQUE INDEX users_email_lower_unique ON users (lower(email))');
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['sqlite', 'pgsql'], true)) {
            DB::statement('DROP INDEX IF EXISTS users_email_lower_unique');
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['deactivated_at']);
            $table->dropColumn('deactivated_at');
        });
    }
};

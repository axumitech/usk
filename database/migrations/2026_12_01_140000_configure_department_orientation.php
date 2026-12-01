<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('universities', function (Blueprint $table) {
            // Official default: the department is chosen in the third year. Null means no general rule.
            $table->unsignedTinyInteger('department_choice_year')->nullable()->default(3);
        });
        Schema::table('academic_programs', function (Blueprint $table) {
            // Null follows the institution; zero means this program has no orientation.
            $table->unsignedTinyInteger('department_choice_year')->nullable();
        });
        Schema::table('levels', function (Blueprint $table) {
            // The existing switch only prevails once an administrator has decided for this level.
            $table->boolean('student_department_choice_overridden')->default(false);
        });

        // Keep every decision already taken by an administrator; untouched levels now follow the official rule.
        DB::table('levels')->where('student_department_choice_enabled', false)->update(['student_department_choice_overridden' => true]);
        DB::table('academic_audits')->where('action', 'department_options_updated')->where('entity_type', 'levels')
            ->orderBy('id')->each(function ($audit) {
                if (str_contains((string) ($audit->metadata ?? ''), 'student_department_choice_enabled')) {
                    DB::table('levels')->where('id', $audit->entity_id)->update(['student_department_choice_overridden' => true]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('levels', fn (Blueprint $table) => $table->dropColumn('student_department_choice_overridden'));
        Schema::table('academic_programs', fn (Blueprint $table) => $table->dropColumn('department_choice_year'));
        Schema::table('universities', fn (Blueprint $table) => $table->dropColumn('department_choice_year'));
    }
};

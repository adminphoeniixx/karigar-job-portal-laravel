<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * QA 7 Dec 2026: what the employer's Karigar Database filters need from a
 * karigar (age, English, a skill certificate, documents and things they have,
 * the shifts they want), and the several shifts a job may list. All optional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('worker_profiles', function (Blueprint $table) {
            $table->date('birth_date')->nullable()->after('gender');
            $table->string('english_level', 20)->nullable()->after('spoken_languages');
            $table->string('skill_certificate', 150)->nullable()->after('education');
            $table->json('resources')->nullable()->after('skill_certificate');
            $table->json('shift_preferences')->nullable()->after('resources');
        });

        Schema::table('job_listings', function (Blueprint $table) {
            $table->json('shifts')->nullable()->after('shift');
        });
    }

    public function down(): void
    {
        Schema::table('worker_profiles', function (Blueprint $table) {
            $table->dropColumn(['birth_date', 'english_level', 'skill_certificate', 'resources', 'shift_preferences']);
        });

        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropColumn('shifts');
        });
    }
};

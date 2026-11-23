<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The job post redo of 2026-11-22. "Get karigars from" is no longer a fixed
 * 10 km or the job's own city: a nearby job says how far (1–50 km), and a
 * city job names the city its karigars must live in, which can be another
 * city than the job's. English is Basic / Good / Fluent now, so the old
 * "none" becomes "basic".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            // reach = nearby: karigars within this many km of the job's pin (null = 10).
            $table->unsignedSmallInteger('reach_km')->nullable()->after('reach');
            // reach = city: the city (and its state) the karigars must live in.
            $table->string('reach_city', 100)->nullable()->after('reach_km');
            $table->string('reach_state', 100)->nullable()->after('reach_city');
        });

        DB::table('job_listings')->where('english', 'none')->update(['english' => 'basic']);
    }

    public function down(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropColumn(['reach_km', 'reach_city', 'reach_state']);
        });
    }
};

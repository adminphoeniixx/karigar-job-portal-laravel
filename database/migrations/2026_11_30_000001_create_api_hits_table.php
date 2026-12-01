<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * API hit counts for Admin → API Hits, one row per minute per endpoint per
 * caller, so an app stuck in a request loop shows up as a high count in a
 * single minute.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_hits', function (Blueprint $table) {
            $table->id();
            $table->timestamp('minute');
            $table->string('method', 8);
            // The route pattern ("api/v1/jobs/{job}"), not the address asked for.
            $table->string('route', 191);
            // "u:123" for a signed-in account, else "ip:1.2.3.4".
            $table->string('caller', 64);
            // worker, employer, or empty when it cannot be told.
            $table->string('app', 16)->default('');
            // No foreign key: the counts outlive a deleted account.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedInteger('hits')->default(0);
            // Answers with a 4xx or 5xx status; server_errors is the 5xx part.
            $table->unsignedInteger('errors')->default(0);
            $table->unsignedInteger('server_errors')->default(0);
            $table->unsignedSmallInteger('last_status')->default(200);
            $table->unsignedBigInteger('total_ms')->default(0);
            $table->unsignedInteger('max_ms')->default(0);

            $table->unique(['minute', 'method', 'route', 'caller', 'app'], 'api_hits_bucket_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_hits');
    }
};

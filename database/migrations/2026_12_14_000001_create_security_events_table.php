<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin → Security (14 Dec 2026): uploads refused as unsafe, OTP blocks and
 * locks, and requests stopped by a rate limit. Repeats from the same caller
 * within a few minutes add to `count` on one row instead of a new row each.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('route', 191)->nullable();
            $table->string('app', 20)->nullable();
            $table->json('detail')->nullable();
            $table->unsignedInteger('count')->default(1);
            $table->timestamp('first_at');
            $table->timestamp('last_at');

            $table->index(['type', 'last_at']);
            $table->index('last_at');
            $table->index('ip');
            $table->index('phone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_events');
    }
};

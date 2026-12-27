<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How a KYC call went: whether the person took it well, and what stops them.
 * Written by App\Services\Verification\CallAnalysis once the call is over.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('verification_calls', function (Blueprint $table) {
            $table->string('response', 10)->nullable()->index();
            $table->json('problems')->nullable();
            $table->timestamp('analysed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('verification_calls', function (Blueprint $table) {
            $table->dropIndex(['response']);
            $table->dropColumn(['response', 'problems', 'analysed_at']);
        });
    }
};

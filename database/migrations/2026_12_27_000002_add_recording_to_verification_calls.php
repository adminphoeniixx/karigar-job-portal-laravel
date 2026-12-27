<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The audio of a KYC call, kept for the admin to listen to (27 Dec 2026). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('verification_calls', function (Blueprint $table) {
            $table->string('recording_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('verification_calls', function (Blueprint $table) {
            $table->dropColumn('recording_path');
        });
    }
};

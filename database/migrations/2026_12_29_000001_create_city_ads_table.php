<?php

use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** City growth (29 Dec 2026): which cities the admins were told about, and where job post ads run. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('city_ads', function (Blueprint $table) {
            $table->id();
            $table->string('state', 100);
            $table->string('city', 100);
            // The admins were told the city is ready, with this many karigars.
            $table->timestamp('alerted_at')->nullable();
            $table->unsignedInteger('alerted_count')->nullable();
            // Job post ads run there since; null while none do.
            $table->timestamp('ad_started_at')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['state', 'city']);
        });

        (new EmailTemplateSeeder)->add(['city_ready']);
    }

    public function down(): void
    {
        DB::table('email_templates')->where('key', 'city_ready')->delete();
        Schema::dropIfExists('city_ads');
    }
};

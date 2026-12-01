<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The employer app's job-post round of 2026-12-01: the work area, a bonus
 * range, who takes a karigar's fee and why, qualifications and
 * certifications, the contact person's company, verified email and address,
 * and the area an employer is based in. All optional columns, so code from
 * before this keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->string('area', 120)->nullable();
            $table->decimal('incentive_min', 10, 2)->nullable();
            // employer | contractor | consultancy | other
            $table->string('worker_fee_receiver', 20)->nullable();
            // Why the fee is asked, when its purpose is "other".
            $table->string('worker_fee_note', 255)->nullable();
            $table->json('qualifications')->nullable();
            $table->json('certifications')->nullable();
            $table->string('contact_company', 150)->nullable();
            $table->string('contact_email', 255)->nullable();
            $table->string('contact_address', 500)->nullable();
        });

        Schema::table('employer_profiles', function (Blueprint $table) {
            $table->string('area', 120)->nullable();
        });

        // Emails an employer proved they can read, to show on a job.
        Schema::create('contact_email_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('email', 255);
            $table->string('code_hash')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_email_verifications');

        Schema::table('employer_profiles', function (Blueprint $table) {
            $table->dropColumn('area');
        });

        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropColumn([
                'area', 'incentive_min', 'worker_fee_receiver', 'worker_fee_note', 'qualifications',
                'certifications', 'contact_company', 'contact_email', 'contact_address',
            ]);
        });
    }
};

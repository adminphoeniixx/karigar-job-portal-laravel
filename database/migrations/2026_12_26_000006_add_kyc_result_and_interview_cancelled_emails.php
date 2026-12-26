<?php

use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Three messages that went to the app and the bell on the website only (26 Dec 2026): a KYC
 * approved or rejected, which an employer without the app never heard about, and a cancelled
 * interview, whose booking had gone by email.
 */
return new class extends Migration
{
    private const KEYS = ['kyc_approved', 'kyc_rejected', 'interview_cancelled'];

    public function up(): void
    {
        (new EmailTemplateSeeder)->add(self::KEYS);
    }

    public function down(): void
    {
        DB::table('email_templates')->whereIn('key', self::KEYS)->delete();
    }
};

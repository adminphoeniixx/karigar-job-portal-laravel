<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Employer sign-up, 2026-11-20. Someone hiring for their own home says what
 * work they need ("Other" with their own words) and how often they hire.
 * Their verification asks for a residence proof (a bill, rent agreement or
 * an ID showing the address) instead of a PAN.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employer_profiles', function (Blueprint $table) {
            // The words typed after picking "Other" as the industry / type of work.
            $table->string('industry_other', 100)->nullable()->after('industry');
            // one_time | occasional | regular
            $table->string('hiring_frequency', 20)->nullable()->after('industry_other');
        });

        Schema::table('kyc_documents', function (Blueprint $table) {
            // Which residence proof was sent (electricity_bill, rent_agreement…) and its file.
            $table->string('address_proof_type', 30)->nullable()->after('gst_doc_path');
            $table->string('address_proof_doc_path')->nullable()->after('address_proof_type');
        });
    }

    public function down(): void
    {
        Schema::table('employer_profiles', function (Blueprint $table) {
            $table->dropColumn(['industry_other', 'hiring_frequency']);
        });

        Schema::table('kyc_documents', function (Blueprint $table) {
            $table->dropColumn(['address_proof_type', 'address_proof_doc_path']);
        });
    }
};

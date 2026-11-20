<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The business PAN typed on sign-up step 5 ("Verify your business"). It is
     * needed when there is no GST number. Encrypted (text), because a
     * proprietor's PAN is their own.
     */
    public function up(): void
    {
        Schema::table('employer_profiles', function (Blueprint $table) {
            $table->text('pan_number')->nullable()->after('gstin');
        });
    }

    public function down(): void
    {
        Schema::table('employer_profiles', function (Blueprint $table) {
            $table->dropColumn('pan_number');
        });
    }
};

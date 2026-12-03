<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who rejected an applicant (ai or employer) and why. Shown to the
     * employer only; the karigar still just reads "not selected".
     */
    public function up(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            $table->string('rejected_by', 20)->nullable()->after('status_changed_at');
            $table->string('rejection_reason', 40)->nullable()->after('rejected_by');
            $table->string('rejection_note', 500)->nullable()->after('rejection_reason');
        });
    }

    public function down(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropColumn(['rejected_by', 'rejection_reason', 'rejection_note']);
        });
    }
};

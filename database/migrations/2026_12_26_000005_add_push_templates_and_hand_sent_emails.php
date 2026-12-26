<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Templates an admin can add (26 Dec 2026): push messages kept for reuse, and
 * emails sent by hand next to the automatic ones. Invoices also remember when
 * they were sent and to which address, for Admin → Transactions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_templates', function (Blueprint $table) {
            $table->id();
            // Set only on the pushes the system sends by itself (App\Models\PushTemplate::AUTOMATIC).
            $table->string('key', 60)->nullable()->unique();
            $table->string('name', 80);
            // Null on an automatic push until an admin writes their own wording.
            $table->string('title', 120)->nullable();
            $table->string('body', 500)->nullable();
            $table->string('url')->nullable();
            // Who it is meant for: the "Send to" choice it opens with.
            $table->json('audience')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('email_templates', function (Blueprint $table) {
            // Added by an admin and sent by hand; the rest are sent by the system.
            $table->boolean('is_custom')->default(false);
            $table->timestamp('last_sent_at')->nullable();
            $table->unsignedInteger('last_sent_count')->nullable();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->timestamp('sent_at')->nullable();
            // Null when the employer has no email address: it then went to the app only.
            $table->string('emailed_to')->nullable();
        });

        $now = now();
        $row = fn (array $values) => $values + [
            'key' => null, 'title' => null, 'body' => null, 'url' => null, 'audience' => null,
            'created_at' => $now, 'updated_at' => $now,
        ];

        DB::table('push_templates')->insert([
            $row(['key' => 'kyc_approved_karigar', 'name' => 'KYC approved (karigar)', 'url' => '/kyc']),
            $row(['key' => 'kyc_approved_employer', 'name' => 'KYC approved (employer)', 'url' => '/kyc']),
            $row(['key' => 'kyc_rejected', 'name' => 'KYC rejected', 'url' => '/kyc']),
            // KYC is optional for karigars, so the wording never says it is required.
            $row([
                'name' => 'KYC not done (karigar)',
                'title' => 'KYC poora karein',
                'body' => 'KYC karne se employers ka bharosa badhta hai aur kaam jaldi milta hai. App me KYC kholkar documents bhejein.',
                'url' => '/kyc',
                'audience' => json_encode(['role' => 'worker', 'audience' => 'kyc', 'kyc' => 'none']),
            ]),
            $row([
                'name' => 'KYC document missing (karigar)',
                'title' => 'Document ki photo bhejein',
                'body' => 'KYC ke liye ek document ki photo abhi nahi aayi. App me KYC kholkar photo upload karein.',
                'url' => '/kyc',
                'audience' => json_encode(['role' => 'worker', 'audience' => 'kyc', 'kyc' => 'missing']),
            ]),
            $row([
                'name' => 'KYC not done (employer)',
                'title' => 'Apna business verify karein',
                'body' => 'Verified business par karigar zyada bharosa karte hain. App me KYC kholkar documents bhejein.',
                'url' => '/kyc',
                'audience' => json_encode(['role' => 'employer', 'audience' => 'kyc', 'kyc' => 'none']),
            ]),
        ]);
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn(['sent_at', 'emailed_to']));
        Schema::table('email_templates', fn (Blueprint $table) => $table->dropColumn(['is_custom', 'last_sent_at', 'last_sent_count']));
        Schema::dropIfExists('push_templates');
    }
};

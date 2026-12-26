<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin roles (26 Dec 2026): every admin account holds one role, and the role
 * says which parts of the admin panel they may view or manage.
 *
 * - "Super admin" has everything and cannot be edited or deleted.
 * - Three starter roles are created so the panel is usable at once; the super
 *   admin can edit or delete them.
 * - Every admin that already exists becomes a Super admin, so nobody loses
 *   access when this runs.
 *
 * The permission keys are written out here on purpose: a migration must not
 * depend on app code that may change later. Levels are 'view' or 'manage'; a
 * missing key means no access.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('description', 255)->nullable();
            $table->json('permissions');
            $table->boolean('is_super')->default(false);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('admin_role_id')->nullable()->after('role')->constrained('admin_roles')->nullOnDelete();
        });

        $now = now();

        $superId = DB::table('admin_roles')->insertGetId([
            'name' => 'Super admin',
            'description' => 'Full access to everything, including admin accounts and roles.',
            'permissions' => json_encode(new stdClass),
            'is_super' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('admin_roles')->insert([
            [
                'name' => 'Operations',
                'description' => 'Reviews jobs, KYC and AI verification calls. Can look at the directories and users.',
                'permissions' => json_encode([
                    'overview' => 'view',
                    'reports' => 'view',
                    'directory' => 'view',
                    'users' => 'view',
                    'jobs' => 'manage',
                    'kyc' => 'manage',
                    'verification_calls' => 'manage',
                    'security' => 'view',
                ]),
                'is_super' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Support',
                'description' => 'Answers users: finds accounts, suspends and reinstates them, and reads KYC.',
                'permissions' => json_encode([
                    'overview' => 'view',
                    'directory' => 'view',
                    'users' => 'manage',
                    'jobs' => 'view',
                    'kyc' => 'view',
                ]),
                'is_super' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name' => 'Finance',
                'description' => 'Plans, coupons, AI credits, escrows and reports.',
                'permissions' => json_encode([
                    'overview' => 'view',
                    'reports' => 'view',
                    'directory' => 'view',
                    'escrows' => 'manage',
                    'plans' => 'manage',
                    'ai_credits' => 'manage',
                    'coupons' => 'manage',
                ]),
                'is_super' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        DB::table('users')
            ->where('role', 'admin')
            ->whereNull('admin_role_id')
            ->update(['admin_role_id' => $superId]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('admin_role_id');
        });

        Schema::dropIfExists('admin_roles');
    }
};

<?php

use App\Enums\JobStatus;
use App\Enums\KycStatus;
use App\Enums\UserRole;
use App\Models\AdminRole;
use App\Models\KycDocument;
use App\Models\User;
use App\Support\AdminAccess;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Notification::fake();
});

function karigarWithProfile(): User
{
    $karigar = User::factory()->create(['role' => UserRole::Worker, 'name' => 'Ramesh Kumar', 'phone' => '9876500011']);
    $karigar->workerProfile()->create(['city' => 'Jaipur', 'skills' => ['Tailoring'], 'available' => true, 'phone' => '9876500011']);

    return $karigar->fresh();
}

it('gives every admin page a section, so a new page is closed until it is added', function () {
    $unmapped = collect(app('router')->getRoutes()->getRoutes())
        ->map(fn ($route) => $route->uri())
        ->filter(fn (string $uri) => str_starts_with($uri, 'admin/'))
        ->reject(fn (string $uri) => AdminAccess::sectionFor($uri) !== null)
        ->values()
        ->all();

    expect($unmapped)->toBe([]);
});

it('lets a view-only role look at a page but not change anything on it', function () {
    $viewer = roleAdmin(['users' => 'view']);
    $target = User::factory()->create(['role' => UserRole::Worker]);

    $this->actingAs($viewer)->get('/admin/users')->assertOk();
    $this->actingAs($viewer)->post("/admin/users/{$target->id}/suspend")->assertForbidden();
    $this->actingAs($viewer)->get('/admin/kyc')->assertForbidden();
});

it('shows the admin team to a role that may only look, with nobody it can change', function () {
    $viewer = roleAdmin(['admins' => 'view']);
    roleAdmin(['admins' => 'view']);

    $this->actingAs($viewer)->get('/admin/team')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('admins', fn ($admins) => collect($admins)->every(fn ($a) => $a['can_change'] === false)));
});

it('refuses every admin page to an admin with no role', function () {
    $noRole = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin, 'admin_role_id' => null]);

    $this->actingAs($noRole)->get('/admin/users')->assertForbidden();
    $this->actingAs($noRole)->get('/admin/settings')->assertForbidden();
});

it('shows the admin home only the numbers the role may see', function () {
    $directory = roleAdmin(['directory' => 'view']);

    $this->actingAs($directory)->get('/dashboard')
        ->assertOk()
        ->assertSee('Karigars')
        ->assertDontSee('Pending KYC');
});

it('creates an admin with a role and emails them a link to choose a password', function () {
    $super = superAdmin();
    $finance = AdminRole::query()->where('name', 'Finance')->firstOrFail();

    $this->actingAs($super)->post('/admin/team', [
        'name' => 'Meera Sharma',
        'email' => 'meera@example.com',
        'admin_role_id' => $finance->id,
    ])->assertSessionHas('success');

    $admin = User::query()->where('email', 'meera@example.com')->firstOrFail();

    expect($admin->role)->toBe(UserRole::Admin)
        ->and($admin->admin_role_id)->toBe($finance->id);

    Notification::assertSentTo($admin, ResetPassword::class);
});

it('refuses to hand out a role with more access than the admin holds', function () {
    $manager = roleAdmin(['admins' => 'manage', 'jobs' => 'view']);
    $super = AdminRole::superRole();

    $this->actingAs($manager)->post('/admin/team', [
        'name' => 'Sneaky',
        'email' => 'sneaky@example.com',
        'admin_role_id' => $super->id,
    ])->assertSessionHasErrors('admin_role_id');

    expect(User::where('email', 'sneaky@example.com')->exists())->toBeFalse();
});

it('will not let an admin suspend or re-role their own account', function () {
    $super = superAdmin();

    $this->actingAs($super)->post("/admin/team/{$super->id}/suspend")->assertSessionHas('error');
    $this->actingAs($super)->patch("/admin/team/{$super->id}/role", [
        'admin_role_id' => AdminRole::query()->where('name', 'Support')->value('id'),
    ])->assertSessionHas('error');

    expect($super->fresh()->isSuspended())->toBeFalse()
        ->and($super->fresh()->adminRole->is_super)->toBeTrue();
});

it('keeps a manager from changing a super admin', function () {
    $manager = roleAdmin(['admins' => 'manage']);
    $super = superAdmin();

    $this->actingAs($manager)->post("/admin/team/{$super->id}/suspend")->assertSessionHas('error');

    expect($super->fresh()->isSuspended())->toBeFalse();
});

it('creates a role, and refuses one that gives more than the editor holds', function () {
    $super = superAdmin();

    $this->actingAs($super)->post('/admin/roles', [
        'name' => 'Payouts',
        'description' => 'Escrow only',
        'permissions' => ['escrows' => 'manage', 'overview' => 'view', 'jobs' => 'none'],
    ])->assertSessionHas('success');

    $role = AdminRole::query()->where('name', 'Payouts')->firstOrFail();
    expect($role->permissions)->toBe(['escrows' => 'manage', 'overview' => 'view']);

    $editor = roleAdmin(['admins' => 'manage', 'jobs' => 'view']);
    $this->actingAs($editor)->post('/admin/roles', [
        'name' => 'Too wide',
        'permissions' => ['jobs' => 'manage'],
    ])->assertSessionHas('error');

    expect(AdminRole::query()->where('name', 'Too wide')->exists())->toBeFalse();
});

it('never edits the super admin role, and deletes a role only when nobody holds it', function () {
    $super = superAdmin();
    $superRole = AdminRole::superRole();

    $this->actingAs($super)->patch("/admin/roles/{$superRole->id}", [
        'name' => 'Renamed',
        'permissions' => [],
    ])->assertSessionHas('error');
    expect($superRole->fresh()->name)->toBe('Super admin');

    $support = AdminRole::query()->where('name', 'Support')->firstOrFail();
    $this->actingAs($super)->delete("/admin/roles/{$support->id}")->assertSessionHas('success');
    expect(AdminRole::query()->whereKey($support->id)->exists())->toBeFalse();

    $operations = AdminRole::query()->where('name', 'Operations')->firstOrFail();
    superAdmin(['admin_role_id' => $operations->id]);
    $this->actingAs($super)->delete("/admin/roles/{$operations->id}")->assertSessionHas('error');
    expect(AdminRole::query()->whereKey($operations->id)->exists())->toBeTrue();
});

it('lets the admin send a reset link to another admin the role can reach', function () {
    $super = superAdmin();
    $other = roleAdmin(['jobs' => 'view'], 'Viewer');

    $this->actingAs($super)->post("/admin/team/{$other->id}/reset-link")->assertSessionHas('success');

    Notification::assertSentTo($other, ResetPassword::class);
});

it('sets an admin password from the console, which is the way back in', function () {
    $admin = superAdmin(['email' => 'boss@example.com']);

    $this->artisan('admin:password', ['email' => 'boss@example.com', '--password' => 'Fresh-Passphrase-42'])
        ->assertSuccessful();

    expect(Hash::check('Fresh-Passphrase-42', $admin->fresh()->password))->toBeTrue();
});

it('creates an admin from the console with a named role', function () {
    $this->artisan('admin:create', [
        'email' => 'console@example.com',
        '--name' => 'Console Admin',
        '--role' => 'Finance',
        '--password' => 'Console-Passphrase-42',
    ])->assertSuccessful();

    $admin = User::query()->where('email', 'console@example.com')->firstOrFail();

    expect($admin->isAdmin())->toBeTrue()
        ->and($admin->adminRole->name)->toBe('Finance');
});

it('shows the full karigar profile to an admin who may see the directory', function () {
    $karigar = karigarWithProfile();
    $directory = roleAdmin(['directory' => 'view']);

    $this->actingAs($directory)->get("/admin/karigars/{$karigar->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Profile')
            ->where('kind', 'karigar')
            ->where('person.name', 'Ramesh Kumar')
            ->where('profile.skills.0', 'Tailoring'));
});

it('shows an employer profile with its jobs, and only to the matching kind of page', function () {
    $employer = User::factory()->create(['role' => UserRole::Employer, 'name' => 'Owner Name']);
    $employer->employerProfile()->create(['company_name' => 'Jaipur Handlooms', 'city' => 'Jaipur', 'pan_number' => 'ABCDE1234F']);
    $employer->jobListings()->create([
        'title' => 'Tailor needed', 'description' => 'Craft work', 'category' => 'Weaving',
        'status' => JobStatus::Active->value, 'vacancies' => 2, 'city' => 'Jaipur', 'state' => 'Rajasthan',
    ]);
    $directory = roleAdmin(['directory' => 'view']);

    $this->actingAs($directory)->get("/admin/employers/{$employer->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Profile')
            ->where('kind', 'employer')
            ->where('profile.company_name', 'Jaipur Handlooms')
            ->where('profile.pan_masked', 'XXXXXX234F')
            ->has('jobs', 1));

    $this->actingAs($directory)->get("/admin/karigars/{$employer->id}")->assertNotFound();
});

it('hides KYC document links from an admin without KYC access', function () {
    $karigar = karigarWithProfile();
    $karigar->kyc()->create([
        'aadhaar_number' => '123412341234',
        'aadhaar_last4' => '1234',
        'status' => KycStatus::Pending,
        'aadhaar_doc_path' => 'kyc/aadhaar.jpg',
    ]);
    $directory = roleAdmin(['directory' => 'view']);
    $reviewer = roleAdmin(['directory' => 'view', 'kyc' => 'view']);

    $this->actingAs($directory)->get("/admin/karigars/{$karigar->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('kyc.can_see_documents', false)
            ->where('kyc.documents.0.url', null)
            ->where('kyc.aadhaar_last4', '1234'));

    $kyc = KycDocument::query()->where('user_id', $karigar->id)->firstOrFail();
    $this->actingAs($reviewer)->get("/admin/karigars/{$karigar->id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('kyc.can_see_documents', true)
            ->where('kyc.documents.0.url', route('admin.kyc.document', [$kyc, 'aadhaar'])));
});

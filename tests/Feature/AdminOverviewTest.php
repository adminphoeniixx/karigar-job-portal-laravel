<?php

use App\Models\User;

it('sends an admin who can open the overview from the dashboard straight to it', function () {
    $this->actingAs(superAdmin())
        ->get('/dashboard')
        ->assertRedirect('/admin/overview');
});

it('keeps the dashboard for an admin whose role cannot open the overview', function () {
    $this->actingAs(roleAdmin(['directory' => 'view']))
        ->get('/dashboard')
        ->assertOk();
});

it('counts sign-ups by state and city, karigars and employers apart', function () {
    $admin = superAdmin();

    $jaipurKarigar = User::factory()->create(['role' => 'worker']);
    $jaipurKarigar->workerProfile()->create(['city' => 'Jaipur', 'state' => 'Rajasthan']);

    $kotaKarigar = User::factory()->create(['role' => 'worker']);
    $kotaKarigar->workerProfile()->create(['city' => 'Kota', 'state' => 'Rajasthan']);

    $jaipurEmployer = User::factory()->create(['role' => 'employer']);
    $jaipurEmployer->employerProfile()->create(['city' => 'Jaipur', 'state' => 'Rajasthan']);

    // A karigar with no location at all is still counted, under "Not given".
    User::factory()->create(['role' => 'worker']);

    $this->actingAs($admin)
        ->get('/admin/overview')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('signupsByLocation.0.state', 'Rajasthan')
            ->where('signupsByLocation.0.karigars', 2)
            ->where('signupsByLocation.0.employers', 1)
            ->where('signupsByLocation.0.total', 3)
            ->where('signupsByLocation.0.cities.0.city', 'Jaipur')
            ->where('signupsByLocation.0.cities.0.karigars', 1)
            ->where('signupsByLocation.0.cities.0.employers', 1)
            ->where('signupsByLocation.0.cities.0.total', 2)
            ->where('signupsByLocation.0.cities.1.city', 'Kota')
            ->where('signupsByLocation.1.state', 'Not given')
            ->where('signupsByLocation.1.karigars', 1)
            ->etc());
});

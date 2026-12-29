<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('says no call is needed once the KYC is sent or verified', function (?string $kyc, string $label, int $toCall) {
    $this->withoutVite();
    $karigar = User::factory()->create(['role' => UserRole::Worker->value, 'phone' => '9000000079']);
    $karigar->workerProfile()->create([]);
    if ($kyc !== null) {
        $karigar->kyc()->create(['status' => $kyc]);
    }

    $this->actingAs(superAdmin())->get('/admin/karigars')->assertInertia(fn ($page) => $page
        ->where('workers.data.0.ai_call.label', $label)
        ->where('callCounts', fn ($counts) => $counts['not_called'] === $toCall));
    $this->get('/admin/karigars?call=not_called')->assertInertia(fn ($page) => $page->has('workers.data', $toCall));
})->with([
    ['verified', 'No call needed', 0],
    ['pending', 'No call needed', 0],
    ['rejected', 'Not called', 1],
    [null, 'Not called', 1],
]);

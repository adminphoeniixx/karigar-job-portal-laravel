<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Support\ApiHits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);
    $this->freezeTime();

    $this->admin = User::factory()->create(['role' => UserRole::Admin->value]);
    $this->worker = User::factory()->create(['role' => UserRole::Worker->value, 'phone' => '9111111111']);
});

function hitRow(array $values = []): array
{
    return [
        'minute' => now()->startOfMinute()->format('Y-m-d H:i:s'),
        'method' => 'GET', 'route' => 'api/v1/jobs', 'caller' => 'ip:10.0.0.1', 'app' => '', 'user_id' => null,
        'hits' => 1, 'errors' => 0, 'server_errors' => 0, 'last_status' => 200,
        'total_ms' => 10, 'max_ms' => 10,
        ...$values,
    ];
}

it('counts repeat calls by one caller in the same minute on one row', function () {
    foreach (range(1, 3) as $i) {
        $this->getJson('/api/v1/app/maintenance?app=worker', ['X-App' => 'worker'])->assertOk();
    }

    $row = DB::table('api_hits')->sole();

    expect($row->route)->toBe('api/v1/app/maintenance')
        ->and($row->method)->toBe('GET')
        ->and($row->app)->toBe('worker')
        ->and($row->caller)->toStartWith('ip:')
        ->and((int) $row->hits)->toBe(3)
        ->and((int) $row->errors)->toBe(0);
});

it('names the signed-in account and groups ids under the route pattern', function () {
    $token = $this->worker->createToken('test')->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/jobs/999991')->assertNotFound();
    $this->withToken($token)->getJson('/api/v1/jobs/999992')->assertNotFound();

    $row = DB::table('api_hits')->sole();

    expect($row->route)->toBe('api/v1/jobs/{job}')
        ->and($row->caller)->toBe('u:'.$this->worker->id)
        ->and((int) $row->user_id)->toBe($this->worker->id)
        ->and($row->app)->toBe('worker')
        ->and((int) $row->hits)->toBe(2)
        ->and((int) $row->errors)->toBe(2)
        ->and((int) $row->server_errors)->toBe(0)
        ->and((int) $row->last_status)->toBe(404);
});

it('counts refused calls and keeps unknown addresses from strangers together', function () {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    $this->getJson('/api/wp-login')->assertNotFound();
    $this->getJson('/api/phpmyadmin')->assertNotFound();

    expect(DB::table('api_hits')->where('last_status', 401)->count())->toBe(1)
        ->and((int) DB::table('api_hits')->where('route', '(unknown address)')->sum('hits'))->toBe(2);
});

it('leaves web pages out', function () {
    $this->get('/privacy')->assertOk();

    expect(DB::table('api_hits')->count())->toBe(0);
});

it('answers the call even when counting fails', function () {
    DB::statement('DROP TABLE api_hits');

    $this->getJson('/api/v1/app/maintenance?app=worker')->assertOk();
});

it('shows admins the loops, the busiest APIs and who called them', function () {
    DB::table('api_hits')->insert([
        // A karigar's app hammering one API for two minutes.
        hitRow(['caller' => 'u:'.$this->worker->id, 'user_id' => $this->worker->id, 'app' => 'worker', 'hits' => 80, 'total_ms' => 800]),
        hitRow(['caller' => 'u:'.$this->worker->id, 'user_id' => $this->worker->id, 'app' => 'worker', 'hits' => 45, 'total_ms' => 450, 'minute' => now()->subMinutes(2)->startOfMinute()->format('Y-m-d H:i:s')]),
        // Ordinary use.
        hitRow(['route' => 'api/v1/dashboard', 'hits' => 4, 'errors' => 1]),
        // Older than the default hour.
        hitRow(['route' => 'api/v1/old', 'hits' => 500, 'minute' => now()->subHours(3)->startOfMinute()->format('Y-m-d H:i:s')]),
    ]);

    $this->actingAs($this->admin)->get('/admin/api-hits')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('admin/ApiHits')
        ->where('totals.hits', 129)
        ->where('totals.errors', 1)
        ->has('loops', 1)
        ->where('loops.0.route', 'api/v1/jobs')
        ->where('loops.0.peak', 80)
        ->where('loops.0.minutes', 2)
        ->where('loops.0.total', 125)
        ->where('loops.0.running', true)
        ->where('loops.0.caller.user.phone', '9111111111')
        ->has('endpoints', 2)
        ->where('endpoints.0.hits', 125)
        ->where('endpoints.0.avg_ms', 10)
        ->where('callers.0.hits', 125));

    $this->actingAs($this->admin)->get('/admin/api-hits?range=1440&threshold=60&q=9111111111')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('totals.hits', 125)
        ->where('loops.0.minutes', 1));

    $this->actingAs($this->admin)->get('/admin/api-hits?q=DASH')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('totals.hits', 4)
        ->has('loops', 0));
});

it('is for admins only', function () {
    $this->actingAs($this->worker)->get('/admin/api-hits')->assertForbidden();
});

it('drops counts older than a week', function () {
    DB::table('api_hits')->insert([
        hitRow(),
        hitRow(['minute' => now()->subDays(ApiHits::KEEP_DAYS + 1)->format('Y-m-d H:i:00')]),
    ]);

    $this->artisan('api-hits:prune')->assertSuccessful();

    expect(DB::table('api_hits')->count())->toBe(1);
});

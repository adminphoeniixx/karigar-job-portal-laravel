<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use App\Services\Calling\AgoraProvider;
use App\Services\Calling\CallProvider;
use App\Services\Calling\StubProvider;
use App\Services\Screening\LiveKitVoiceAgent;
use App\Services\Screening\StubVoiceAgent;
use App\Services\Screening\VoiceAgent;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;
use League\Flysystem\Filesystem;
use PlatformCommunity\Flysystem\BunnyCDN\BunnyCDNAdapter;
use PlatformCommunity\Flysystem\BunnyCDN\BunnyCDNClient;
use PlatformCommunity\Flysystem\BunnyCDN\BunnyCDNRegion;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Voice-call transport, chosen by config/calling.php. Everything else
        // in the calling stack talks to the interface, never to Agora.
        $this->app->singleton(CallProvider::class, fn (): CallProvider => match (config('calling.provider')) {
            'stub' => new StubProvider,
            default => new AgoraProvider,
        });

        // Telephony + speech stack behind automated screening calls. Defaults
        // to the stub, so deploying without credentials dials nobody.
        $this->app->singleton(VoiceAgent::class, fn (): VoiceAgent => match (config('screening.provider')) {
            'livekit' => new LiveKitVoiceAgent,
            default => new StubVoiceAgent,
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // The 'private' disk (resumes, KYC documents) on BunnyCDN storage.
        Storage::extend('bunnycdn', function ($app, array $config) {
            $adapter = new BunnyCDNAdapter(
                new BunnyCDNClient((string) $config['storage_zone'], (string) $config['api_key'], (string) ($config['region'] ?? '') ?: BunnyCDNRegion::DEFAULT),
                root: (string) ($config['root'] ?? ''),
            );

            return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
        });

        $this->configureSecurity();

        // Writes last_used_at once a minute instead of on every API call.
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    /**
     * Security pass, 7 Dec 2026: overall rate limits and numeric route ids.
     */
    protected function configureSecurity(): void
    {
        // Overall caps, far above what a person or the apps send (the busiest
        // app screen makes ~10 calls). Signed out, the cap is per IP, kept
        // high because Indian mobile carriers put many phones behind one IP.
        RateLimiter::for('api', fn (Request $request) => $request->user()
            ? Limit::perMinute(240)->by('u:'.$request->user()->id)
            : Limit::perMinute(300)->by('ip:'.$request->ip()));

        RateLimiter::for('web', fn (Request $request) => $request->user()
            ? Limit::perMinute(300)->by('u:'.$request->user()->id)
            : Limit::perMinute(600)->by('ip:'.$request->ip()));

        // Record ids in URLs are numbers. Text there used to reach Postgres
        // ("invalid input syntax for type bigint") and come back as a 500;
        // now it is a plain 404.
        foreach ([
            'application', 'call', 'category', 'company', 'conversation', 'coupon', 'customJobTitle',
            'emailTemplate', 'escrow', 'invoice', 'job', 'kyc', 'member', 'pack', 'plan',
            'subscription', 'token', 'user', 'worker',
        ] as $parameter) {
            Route::pattern($parameter, '[0-9]+');
        }
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}

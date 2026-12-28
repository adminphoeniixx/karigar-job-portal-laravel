<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'msg91' => [
        'authkey' => env('MSG91_AUTHKEY'),
        'template_id' => env('MSG91_TEMPLATE_ID'),

        // App-testing login bypass. When BOTH are set, these numbers skip the
        // SMS entirely and log in with the fixed OTP. Leave blank to disable —
        // it is an auth bypass, not a feature.
        //
        // Comma-separate to cover more than one, so the worker and employer
        // apps can each have a test login:
        //   AUTH_TEST_PHONE=9000000001,9000000002
        'test_phone' => env('AUTH_TEST_PHONE'),
        'test_otp' => env('AUTH_TEST_OTP'),
    ],

    // Default for the admin setting "Employers must be verified to post jobs"
    // until an admin saves it. Off in tests, which post jobs freely.
    'kyc' => [
        'employer_required' => env('EMPLOYER_VERIFICATION_REQUIRED', true),
        // Default for "Karigars must be verified to apply". Off in tests.
        'worker_required' => env('WORKER_VERIFICATION_REQUIRED', true),
    ],

    // New employers on the website fill in "Set up your profile" (business
    // name and the rest, as in the app) before any employer page opens
    // (QA 17 Dec 2026). Off in tests, whose employers have no profile.
    'employer_setup_required' => env('EMPLOYER_SETUP_REQUIRED', true),
    // Karigars who sign up on the website fill in /worker/setup first.
    'worker_setup_required' => env('WORKER_SETUP_REQUIRED', true),
    // Karigar accounts made since then finish sign-up with their KYC (28 Dec
    // 2026, Indian time). Older ones are asked, never held back.
    'worker_kyc_at_sign_up_since' => env('WORKER_KYC_AT_SIGN_UP_SINCE', '2026-12-28 15:30:00'),
    // The same for employers: their business documents, or a household's proofs.
    'employer_kyc_at_sign_up_since' => env('EMPLOYER_KYC_AT_SIGN_UP_SINCE', '2026-12-28 17:00:00'),

    // Decentro checks PAN and GSTIN numbers against government records and
    // reads a verified Aadhaar out of the user's DigiLocker. Without a client
    // id nothing is checked and every submission waits for an admin.
    'decentro' => [
        'base_url' => rtrim((string) env('DECENTRO_BASE_URL', 'https://in.staging.decentro.tech'), '/'),
        'client_id' => env('DECENTRO_CLIENT_ID'),
        'client_secret' => env('DECENTRO_CLIENT_SECRET'),
        'module_secret' => env('DECENTRO_KYC_MODULE_SECRET'),
        'timeout' => (int) env('DECENTRO_TIMEOUT', 25),
    ],

    // DigiLocker sign-in (MeriPehchaan OAuth 2.0 + OpenID), credentials from
    // API Setu → Consume APIs → MeriPehchaan Auth. Once set, Aadhaar comes
    // straight from DigiLocker instead of through Decentro.
    'digilocker' => [
        'base_url' => rtrim((string) env('DIGILOCKER_BASE_URL', 'https://digilocker.meripehchaan.gov.in'), '/'),
        'client_id' => env('DIGILOCKER_CLIENT_ID'),
        'client_secret' => env('DIGILOCKER_CLIENT_SECRET'),
        // Must equal the Call Back URL registered on API Setu; blank = this site's own.
        'redirect_uri' => env('DIGILOCKER_REDIRECT_URI'),
        'timeout' => (int) env('DIGILOCKER_TIMEOUT', 20),
    ],

    // OpenStreetMap's geocoder, placing a job's map pin from its address when
    // the client sent none (the employer app). Off in tests.
    'geocoder' => [
        'enabled' => env('GEOCODER_ENABLED', true),
        'url' => env('GEOCODER_URL', 'https://nominatim.openstreetmap.org/search'),
    ],

    'ai' => [
        // Swappable LLM provider for AI candidate scoring. Any OpenAI-compatible
        // chat-completions endpoint works: DigitalOcean Serverless Inference,
        // Groq, OpenAI, local Ollama, etc. Anthropic is also supported via the
        // 'anthropic' provider (native Messages API).
        'provider' => env('AI_PROVIDER', 'digitalocean'), // digitalocean | openai-compatible | anthropic
        'base_url' => env('AI_BASE_URL', 'https://inference.do-ai.run/v1'),
        'key' => env('AI_KEY'),
        'model' => env('AI_MODEL', 'llama3.3-70b-instruct'),
        // Auto-shortlisting is NOT configured here — it is admin-managed at
        // Admin → Settings ('ai_auto_shortlist_enabled' / '..._threshold' in the
        // settings table). See App\Jobs\ScoreApplication.
        'timeout' => (int) env('AI_TIMEOUT', 45),
    ],

    'razorpay' => [
        'key' => env('RAZORPAY_KEY'),
        'secret' => env('RAZORPAY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
    ],

    'razorpayx' => [
        // RazorpayX virtual account number used as the payout source.
        'account_number' => env('RAZORPAYX_ACCOUNT_NUMBER'),
    ],

    'bunnycdn' => [
        'storage_zone' => env('BUNNYCDN_STORAGE_ZONE'),
        'api_key' => env('BUNNYCDN_API_KEY'),
        'region' => env('BUNNYCDN_REGION', ''),
        'host' => env('BUNNYCDN_HOST', 'storage.bunnycdn.com'),
        'pull_zone_url' => env('BUNNYCDN_PULL_ZONE_URL'),
        'token_auth_key' => env('BUNNYCDN_TOKEN_AUTH_KEY'),
        // How long a signed (token-authenticated) URL stays valid. Default 7 days.
        'url_ttl' => (int) env('BUNNYCDN_URL_TTL', 604800),
    ],

    // Optional antivirus for uploads (App\Support\UploadScanner): a clamd
    // daemon reachable over TCP, e.g. an easypanel "clamav/clamav" service.
    'clamav' => [
        'host' => env('CLAMAV_HOST'),
        'port' => env('CLAMAV_PORT', 3310),
    ],

];

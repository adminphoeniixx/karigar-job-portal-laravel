<?php

use App\Enums\KycStatus;
use App\Enums\UserRole;
use App\Models\KycCheck;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function karigarWithAadhaar(?string $photo, string $result = 'ok', ?string $resume = null): User
{
    $karigar = User::factory()->create(['role' => UserRole::Worker->value]);
    $karigar->workerProfile()->create(['city' => 'Jaipur'])->forceFill(['resume_path' => $resume])->save();
    $karigar->kyc()->create([
        'status' => KycStatus::Pending, 'aadhaar_number' => '234123412346', 'aadhaar_last4' => '2346', 'aadhaar_doc_path' => $photo,
        'photo_checks' => $photo ? ['aadhaar' => ['file' => hash('sha256', $photo), 'result' => $result]] : null,
    ]);

    return $karigar;
}

it('lists the documents of each karigar with a link that opens them', function () {
    Storage::fake('private');
    Storage::disk('private')->put('kyc/a.jpg', 'photo');
    Storage::disk('private')->put('resumes/r.pdf', '%PDF');
    $karigar = karigarWithAadhaar('kyc/a.jpg', 'unreadable', 'resumes/r.pdf');

    $this->actingAs(superAdmin())->get('/admin/karigars')->assertInertia(fn ($page) => $page
        ->has('workers.data.0.documents.files', 2)
        ->where('workers.data.0.documents.files.0.label', 'Aadhaar card')
        ->where('workers.data.0.documents.files.0.number', 'XXXX XXXX 2346')
        ->where('workers.data.0.documents.files.0.photo_check', 'unreadable')
        ->where('workers.data.0.documents.files.1.key', 'resume')
        ->where('workers.data.0.documents.kyc.status', 'pending'));

    $this->get("/admin/kyc/{$karigar->kyc->id}/document/aadhaar")->assertOk();
    $this->get("/admin/karigars/{$karigar->id}/resume")->assertOk();
});

it('says when only the number was sent, and filters by documents', function () {
    $typed = karigarWithAadhaar(null);
    $good = karigarWithAadhaar('kyc/good.jpg');
    $wrong = karigarWithAadhaar('kyc/wrong.jpg', 'wrong_document');
    $nothing = User::factory()->create(['role' => UserRole::Worker->value]);
    $this->actingAs(superAdmin());

    $ids = function (string $docs): array {
        $found = [];
        $this->get('/admin/karigars?docs='.$docs)->assertOk()->assertInertia(function ($page) use (&$found) {
            $found = collect($page->toArray()['props']['workers']['data'])->pluck('id')->sort()->values()->all();
        });

        return $found;
    };

    expect($ids('sent'))->toBe([$good->id, $wrong->id])
        ->and($ids('none'))->toBe([$typed->id, $nothing->id])
        ->and($ids('problem'))->toBe([$wrong->id]);

    $this->get('/admin/karigars?q='.urlencode($typed->email))->assertInertia(fn ($page) => $page
        ->where('workers.data.0.documents.files', [])
        ->where('workers.data.0.documents.without_file', ['Aadhaar card: only the number, no photo']));
});

it('hides KYC documents from a role without KYC access', function () {
    Storage::fake('private');
    Storage::disk('private')->put('resumes/r.pdf', '%PDF');
    $karigar = karigarWithAadhaar('kyc/a.jpg', 'ok', 'resumes/r.pdf');

    $this->actingAs(roleAdmin(['directory' => 'view']))->get('/admin/karigars')->assertInertia(fn ($page) => $page
        ->has('workers.data.0.documents.files', 1)
        ->where('workers.data.0.documents.files.0.key', 'resume')
        ->where('workers.data.0.documents.kyc', null));
    $this->get("/admin/kyc/{$karigar->kyc->id}/document/aadhaar")->assertForbidden();
});

it('shows an employer’s documents without a query for each row', function () {
    $send = function (): void {
        $employer = User::factory()->create(['role' => UserRole::Employer->value]);
        $employer->employerProfile()->create(['company_name' => 'Shop', 'gstin' => '22ABCDE1234F1ZA']);
        $employer->kyc()->create(['status' => KycStatus::Pending, 'business_type' => 'private_limited', 'pan_number' => 'ABCPE1234F', 'pan_doc_path' => 'kyc/p.jpg', 'gst_doc_path' => 'kyc/g.jpg']);
    };
    $this->actingAs(superAdmin());
    $queries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/admin/employers')->assertOk()->assertInertia(fn ($page) => $page
            ->where('employers.data.0.documents.files.0.number', 'ABCPE1234F')
            ->where('employers.data.0.documents.files.1.number', '22ABCDE1234F1ZA'));

        return count(DB::getQueryLog());
    };

    $send();
    $queries();
    $one = $queries();
    $send();
    $send();
    $send();
    expect($queries())->toBeLessThanOrEqual($one);
});

it('says whether the Aadhaar came from DigiLocker', function () {
    $karigar = karigarWithAadhaar('kyc/a.jpg');
    $this->actingAs(superAdmin());
    $shows = function (string $state) {
        $this->get('/admin/karigars')->assertInertia(fn ($page) => $page->where('workers.data.0.documents.digilocker.state', $state));
        $this->get('/admin/kyc?status=all')->assertInertia(fn ($page) => $page->where('documents.data.0.digilocker.state', $state));
    };
    $try = fn (string $status) => KycCheck::create(['user_id' => $karigar->id, 'document' => 'aadhaar', 'method' => KycCheck::METHOD_DIGILOCKER, 'reference' => fake()->uuid(), 'status' => $status]);

    $shows('not_used');
    $try(KycCheck::INITIATED);
    $shows('opened');
    $try(KycCheck::ERROR);
    $shows('failed');
    $try(KycCheck::PASSED);
    $shows('verified');
});

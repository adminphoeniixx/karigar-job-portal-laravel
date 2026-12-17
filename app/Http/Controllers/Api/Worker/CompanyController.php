<?php

namespace App\Http\Controllers\Api\Worker;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\JobResource;
use App\Models\User;
use App\Support\CompanyProfile;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * GET /companies/{company}: the company page in the worker app, the same
 * profile the website shows, with its open jobs (QA 17 Dec 2026).
 */
class CompanyController extends Controller
{
    public function show(User $company): AnonymousResourceCollection
    {
        abort_unless(CompanyProfile::exists($company), 404);

        $jobs = CompanyProfile::openJobs($company)
            ->with('employer:id,name', 'employer.kyc', 'employer.employerProfile:id,user_id,company_name,logo_path')
            ->latest()
            ->paginate(15);

        return JobResource::collection($jobs)->additional([
            'company' => CompanyProfile::full($company),
        ]);
    }
}

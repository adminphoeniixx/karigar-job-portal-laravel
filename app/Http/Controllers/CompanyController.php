<?php

namespace App\Http\Controllers;

use App\Models\JobListing;
use App\Models\User;
use App\Support\CompanyProfile;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A company's public page: who is hiring and every job it has open. Linked
 * from the "About the company" block on a job (QA 17 Dec 2026).
 */
class CompanyController extends Controller
{
    public function show(User $company): Response
    {
        abort_unless(CompanyProfile::exists($company), 404);

        return Inertia::render('companies/Show', [
            'company' => CompanyProfile::full($company),
            'jobs' => CompanyProfile::openJobs($company)
                ->with('employer:id,name', 'employer.kyc', 'employer.employerProfile:id,user_id,company_name,logo_path')
                ->latest()
                ->paginate(15)
                ->through(fn (JobListing $job) => $job->forPublicPage()),
        ]);
    }
}

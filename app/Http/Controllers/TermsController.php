<?php

namespace App\Http\Controllers;

use App\Support\LegalDocuments;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The terms of use on the web, from the same text the apps show
 * (App\Support\LegalDocuments). /terms was a 404 (QA 4 Dec 2026).
 */
class TermsController extends Controller
{
    public function __invoke(): Response
    {
        View::share('appearance', 'light');

        return Inertia::render('Terms', ['document' => LegalDocuments::get('terms')]);
    }
}

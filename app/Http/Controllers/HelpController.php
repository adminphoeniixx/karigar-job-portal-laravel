<?php

namespace App\Http\Controllers;

use App\Support\HelpCentre;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Help & Support on the web: the same contact channels and FAQs the apps
 * show (App\Support\HelpCentre), for the signed-in user's side. The web had
 * no help page (QA 4 Dec 2026).
 */
class HelpController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $role = $request->user()?->role?->value;
        $audience = in_array($role, HelpCentre::AUDIENCES, true) ? $role : null;

        return Inertia::render('Help', [
            'channels' => HelpCentre::channels(),
            'faqs' => HelpCentre::faqs($audience),
        ]);
    }
}

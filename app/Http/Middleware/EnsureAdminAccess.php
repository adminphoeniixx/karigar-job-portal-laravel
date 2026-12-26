<?php

namespace App\Http\Middleware;

use App\Support\AdminAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin pages by role (26 Dec 2026). The section comes from the URL and the
 * level from the method: a GET needs "view", anything else needs "manage".
 * A URL no section covers is refused unless the admin is the super admin.
 */
class EnsureAdminAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $section = AdminAccess::sectionFor($request->path());
        $level = AdminAccess::levelFor($request->method());

        if ($user !== null && $user->adminCan($section, $level)) {
            return $next($request);
        }

        abort(403, $level === AdminAccess::MANAGE
            ? 'Your admin role can view this page but not change it.'
            : 'Your admin role does not include this page.');
    }
}

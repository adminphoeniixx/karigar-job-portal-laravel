<?php

namespace App\Http\Controllers;

use App\Models\Review;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "How karigars rated you" / "My reviews" on the web (QA 17 Dec 2026), as
 * the apps show them: an employer sees its account's reviews (team members
 * share them), a karigar their own.
 */
class ReviewsReceivedController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->isEmployer() || $user->isWorker(), 403);

        $owner = $user->isEmployer() ? $user->employerAccount() : $user;
        $count = $owner->reviewsReceived()->count();

        // How many reviews gave each star, 5 down to 1.
        $byStars = $owner->reviewsReceived()
            ->selectRaw('rating, count(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $reviews = $owner->reviewsReceived()
            ->with('reviewer:id,name', 'job:id,title')
            ->latest()
            ->paginate(15)
            ->through(fn (Review $r) => [
                'id' => $r->id,
                'rating' => $r->rating,
                'comment' => $r->comment,
                // A writer who deleted their account leaves the review without a name.
                'reviewer' => $r->reviewer?->name ?? __('Former user'),
                'job' => $r->job?->title,
                'created_ago' => $r->created_at?->diffForHumans(),
            ]);

        return Inertia::render('reviews/Received', [
            'role' => $user->isEmployer() ? 'employer' : 'worker',
            'summary' => [
                'average' => $owner->averageRating(),
                'count' => $count,
                'stars' => collect([5, 4, 3, 2, 1])->map(fn (int $s) => ['stars' => $s, 'count' => (int) ($byStars[$s] ?? 0)])->all(),
            ],
            'reviews' => $reviews,
        ]);
    }
}

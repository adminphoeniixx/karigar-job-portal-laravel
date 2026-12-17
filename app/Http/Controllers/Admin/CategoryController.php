<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CustomJobTitle;
use App\Models\JobListing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    /** How many job titles one category can offer on the job form. */
    private const MAX_JOB_TITLES = 40;

    public function index(): Response
    {
        return Inertia::render('admin/Categories', [
            'categories' => Category::orderBy('name')->get(['id', 'name', 'slug', 'skills', 'job_titles', 'is_active', 'sort_order'])
                // How many jobs use it, so a delete says what it touches.
                ->each(fn (Category $c) => $c->setAttribute('jobs_count', JobListing::where('category', $c->name)->count())),
            // Titles employers typed that no category lists yet.
            'customTitles' => CustomJobTitle::forAdmin(),
        ]);
    }

    /**
     * "Add category" popup (QA 17 Dec 2026): the name with its job titles
     * (the sub-categories employers pick from) and skills in one go.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);

        Category::create(['is_active' => true, ...$data]);
        $this->flush();

        return back()->with('toast', ['type' => 'success', 'message' => __('Category added.')]);
    }

    /**
     * "Edit" popup, and the row's Hide / Activate: any of the fields.
     */
    public function update(Request $request, Category $category): RedirectResponse
    {
        $data = $this->validated($request, $category);
        $oldName = $category->name;

        $category->update($data);

        // Jobs keep the category by name: a rename carries them along.
        if (isset($data['name']) && $data['name'] !== $oldName) {
            JobListing::where('category', $oldName)->update(['category' => $data['name']]);
            // A bulk update skips the search index; send those jobs again.
            JobListing::where('category', $data['name'])->searchable();
        }

        $this->flush();

        return back()->with('toast', ['type' => 'success', 'message' => __('Category updated.')]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Category $category): array
    {
        $creating = $category === null;

        $data = $request->validate([
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:80', Rule::unique('categories', 'name')->ignore($category?->id)],
            'is_active' => ['sometimes', 'boolean'],
            // Where it sits in lists (landing page, job form); lower comes first.
            'sort_order' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:9999'],
            // Suggested on the job form once this category is picked.
            'skills' => ['sometimes', 'nullable', 'array', 'max:30'],
            // A blank tag arrives as null; it is dropped below, not refused.
            'skills.*' => ['nullable', 'string', 'max:50'],
            // Job titles offered on the job form; picking one suggests this category.
            'job_titles' => ['sometimes', 'nullable', 'array', 'max:'.self::MAX_JOB_TITLES],
            'job_titles.*' => ['nullable', 'string', 'max:60'],
        ], [
            'job_titles.max' => __('A category can have at most :max job titles.', ['max' => self::MAX_JOB_TITLES]),
        ]);

        if (array_key_exists('name', $data)) {
            $data['name'] = trim(preg_replace('/\s+/u', ' ', $data['name']) ?? '');
            // A new slug only for a new category: links to the old one keep working.
            if ($creating) {
                $data['slug'] = $this->uniqueSlug($data['name']);
            }
        }

        if (array_key_exists('sort_order', $data) && $data['sort_order'] === null) {
            $data['sort_order'] = 999;
        }

        foreach (['skills', 'job_titles'] as $list) {
            if (array_key_exists($list, $data)) {
                $data[$list] = collect($data[$list] ?? [])->map(fn ($s) => trim((string) $s))->filter()
                    ->unique(fn (string $s) => mb_strtolower($s))->values()->all();
            }
        }

        return $data;
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;

        for ($i = 2; Category::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    public function destroy(Category $category): RedirectResponse
    {
        $category->delete();
        $this->flush();

        return back()->with('toast', ['type' => 'success', 'message' => __('Category deleted.')]);
    }

    /**
     * Adds a title employers typed to a category's job titles, so the job form
     * offers it to everyone from now on. It then leaves the list of new titles.
     */
    public function addCustomTitle(Request $request, CustomJobTitle $customJobTitle): RedirectResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            // The admin may tidy it first ("knitting master" → "Knitting Master").
            'title' => ['required', 'string', 'max:60'],
        ]);

        $category = Category::findOrFail($data['category_id']);
        $title = trim($data['title']);
        $titles = $category->job_titles ?? [];
        $listed = collect($titles)->contains(fn (string $t) => CustomJobTitle::normalise($t) === CustomJobTitle::normalise($title));

        if (! $listed) {
            if (count($titles) >= self::MAX_JOB_TITLES) {
                return back()->with('toast', ['type' => 'error', 'message' => __(':category already has :max job titles. Remove one first.', [
                    'category' => $category->name,
                    'max' => self::MAX_JOB_TITLES,
                ])]);
            }

            $category->update(['job_titles' => [...$titles, $title]]);
        }

        $customJobTitle->delete();
        $this->flush();

        return back()->with('toast', ['type' => 'success', 'message' => __('":title" added to :category.', [
            'title' => $title,
            'category' => $category->name,
        ])]);
    }

    /**
     * Hides a title for good: the same title typed again stays hidden.
     */
    public function hideCustomTitle(CustomJobTitle $customJobTitle): RedirectResponse
    {
        $customJobTitle->update(['hidden_at' => now()]);

        return back()->with('toast', ['type' => 'success', 'message' => __('":title" hidden. It will not come back.', [
            'title' => $customJobTitle->title,
        ])]);
    }

    private function flush(): void
    {
        Category::flushCache();
    }
}

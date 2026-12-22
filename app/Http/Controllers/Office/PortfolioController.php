<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\PortfolioProject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/** Projects shown to the public. Internal projects are in ProjectController. */
class PortfolioController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('office/portfolio', ['projects' => PortfolioProject::latest('id')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        PortfolioProject::create([...$data, 'slug' => PortfolioProject::freeSlug($data['title'])]);

        return $this->done('Project saved.');
    }

    public function update(Request $request, PortfolioProject $portfolio): RedirectResponse
    {
        $old = $portfolio->image;
        $portfolio->update($this->validated($request, $portfolio));

        if ($old && $old !== $portfolio->image) {
            Storage::disk('public')->delete($old);
        }

        return $this->done('Project saved.');
    }

    public function destroy(PortfolioProject $portfolio): RedirectResponse
    {
        $portfolio->delete();

        return $this->done('Project deleted.');
    }

    private function validated(Request $request, ?PortfolioProject $project = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'client' => ['nullable', 'string', 'max:255'], 'category' => ['nullable', 'string', 'max:255'],
            'summary' => ['required', 'string', 'max:300'], 'body' => ['nullable', 'string', 'max:50000'], 'technologies' => ['nullable', 'string', 'max:500'],
            'url' => ['nullable', 'url:http,https', 'max:255'], 'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'], 'published' => ['boolean'],
        ]);
        $published = $data['published'] ?? false;
        unset($data['published'], $data['image']);

        if ($file = $request->file('image')) {
            $data['image'] = $file->store('portfolio', 'public');
        }

        return [
            ...$data,
            'technologies' => collect(explode(',', $data['technologies'] ?? ''))->map(fn ($t) => trim($t))->filter()->unique()->values()->all(),
            'published_at' => $published ? ($project?->published_at ?? now()) : null,
        ];
    }
}

<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Vacancy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class VacancyController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('office/vacancies', ['vacancies' => Vacancy::withCount('applications')->latest('id')->get(), 'types' => Vacancy::TYPES]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        Vacancy::create([...$data, 'slug' => Vacancy::freeSlug($data['title'])]);

        return $this->done('Job advert saved.');
    }

    public function update(Request $request, Vacancy $vacancy): RedirectResponse
    {
        $vacancy->update($this->validated($request, $vacancy));

        return $this->done('Job advert saved.');
    }

    public function destroy(Vacancy $vacancy): RedirectResponse
    {
        $vacancy->applications->each(fn ($a) => AttachmentController::purge($a));
        $vacancy->delete();

        return $this->done('Job advert deleted.');
    }

    private function validated(Request $request, ?Vacancy $vacancy = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'department' => ['nullable', 'string', 'max:255'], 'location' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(Vacancy::TYPES)], 'summary' => ['nullable', 'string', 'max:300'], 'body' => ['required', 'string', 'max:50000'],
            'closes_on' => ['nullable', 'date'], 'published' => ['boolean'],
        ]);
        $published = $data['published'] ?? false;
        unset($data['published']);

        return [...$data, 'published_at' => $published ? ($vacancy?->published_at ?? now()) : null];
    }
}

<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\JobApplication;
use App\Models\Vacancy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class JobApplicationController extends Controller
{
    public function index(Vacancy $vacancy): Response
    {
        return Inertia::render('office/applications', [
            'vacancy' => $vacancy->only('id', 'title'),
            'applications' => $vacancy->applications()->with('attachments:id,attachable_id,attachable_type,name,mime,size')->latest('id')->get(),
            'statuses' => JobApplication::STATUSES,
        ]);
    }

    public function update(Request $request, JobApplication $application): RedirectResponse
    {
        $application->update($request->validate(['status' => ['required', Rule::in(JobApplication::STATUSES)], 'notes' => ['nullable', 'string', 'max:5000']]));

        return $this->done('Application updated.');
    }

    public function destroy(JobApplication $application): RedirectResponse
    {
        DB::transaction(function () use ($application) {
            AttachmentController::purge($application);
            $application->delete();
        });

        return $this->done('Application deleted.');
    }
}

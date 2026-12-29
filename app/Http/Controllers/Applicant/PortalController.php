<?php

namespace App\Http\Controllers\Applicant;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\AttachmentController;
use App\Models\Applicant;
use App\Models\ApplicationMessage;
use App\Models\Attachment;
use App\Models\JobApplication;
use App\Models\Vacancy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The first page of an applicant, the profile and the files. */
class PortalController extends Controller
{
    public function index(Request $request): Response
    {
        $me = $request->user('applicant');
        $all = $me->applications()->with('vacancy', 'offers', 'interviews.meeting.room')
            ->withCount(['messages as unread' => fn ($q) => $q->where('from_office', true)->whereNull('read_at')])->latest('id')->get();

        return Inertia::render('applicant/home', [
            'applications' => $all->map(fn (JobApplication $a) => ApplicationController::summary($a)),
            'interviews' => $all->filter->isOpen()->flatMap(fn ($a) => $a->interviews->filter(fn ($i) => $i->status === 'planned' && $i->meeting->ends_at->isFuture())
                ->map(fn ($i) => [...ApplicationController::interview($i->setRelation('application', $a)), 'application_id' => $a->id, 'job' => $a->vacancy->title]))->sortBy('starts_at')->values(),
            'offers' => $all->flatMap(fn ($a) => $a->offers->filter(fn ($o) => $o->sent_at && $o->displayStatus() === 'sent')->map(fn ($o) => ApplicationController::offer($o)))->values(),
            'complete' => $me->completeness(), 'missing' => array_keys(array_filter($me->parts(), fn ($done) => ! $done)),
            'jobs' => Vacancy::open()->whereNotIn('id', $all->pluck('vacancy_id'))->latest('published_at')->limit(6)->get(['id', 'title', 'slug', 'location', 'type', 'closes_on']),
        ]);
    }

    public function profile(Request $request): Response
    {
        $me = $request->user('applicant');

        return Inertia::render('applicant/profile', [
            'profile' => [...$me->only('name', ...Applicant::PROFILE), 'cv' => $me->cv?->only('id', 'name', 'size', 'created_at')], 'levels' => Applicant::LEVELS, 'complete' => $me->completeness(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $year = ['nullable', 'integer', 'between:1950,2100'];
        $month = ['nullable', 'date_format:Y-m'];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'phone' => ['required', 'string', 'max:40'], 'city' => ['nullable', 'string', 'max:100'],
            'headline' => ['nullable', 'string', 'max:150'], 'about' => ['nullable', 'string', 'max:3000'],
            'links' => ['array', 'max:5'], 'links.*' => ['required', 'url:https,http', 'max:255'],
            'skills' => ['array', 'max:40'], 'skills.*' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'languages' => ['array', 'max:10'], 'languages.*.name' => ['required', 'string', 'max:60'], 'languages.*.level' => ['required', Rule::in(Applicant::LEVELS)],
            'education' => ['array', 'max:15'], 'education.*.school' => ['required', 'string', 'max:150'], 'education.*.degree' => ['nullable', 'string', 'max:150'], 'education.*.from' => $year, 'education.*.to' => [...$year, 'gte:education.*.from'],
            'experience' => ['array', 'max:25'], 'experience.*.company' => ['required', 'string', 'max:150'], 'experience.*.title' => ['required', 'string', 'max:150'],
            'experience.*.from' => $month, 'experience.*.to' => [...$month, 'after_or_equal:experience.*.from'], 'experience.*.text' => ['nullable', 'string', 'max:2000'],
        ], [
            'education.*.to.gte' => 'The end cannot be before the start.', 'experience.*.to.after_or_equal' => 'The end cannot be before the start.', 'skills.*.distinct' => 'You wrote this skill twice.',
            'links.*.url' => 'Write the whole address, with https://.',
        ], ['links.*' => 'link', 'skills.*' => 'skill', 'languages.*.name' => 'language', 'languages.*.level' => 'level', 'education.*.school' => 'school', 'education.*.from' => 'year', 'education.*.to' => 'year', 'experience.*.company' => 'company', 'experience.*.title' => 'job title', 'experience.*.from' => 'month', 'experience.*.to' => 'month']);
        $request->user('applicant')->update([...array_fill_keys(['links', 'skills', 'languages', 'education', 'experience'], []), ...$data]);

        return $this->done('Your profile is saved.');
    }

    public function storeCv(Request $request): RedirectResponse
    {
        $request->validate(['cv' => ['required', 'file', 'mimes:pdf,doc,docx', 'max:5120']]);
        $me = $request->user('applicant');
        DB::transaction(function () use ($me, $request) {
            $old = $me->cv()->first();
            $me->update(['cv_id' => $me->attach($request->file('cv'), null)->id]);
            $old && AttachmentController::remove($old);
        });

        return $this->done('Your CV is saved.');
    }

    public function destroyCv(Request $request): RedirectResponse
    {
        $cv = $request->user('applicant')->cv()->first();
        $cv && AttachmentController::remove($cv);

        return $this->done('Your CV is removed. Applications that you sent keep theirs.');
    }

    /** Own files, and those that came with a message. Papers that the office added to an application are not among them. */
    public function file(Request $request, Attachment $file): StreamedResponse
    {
        $me = $request->user('applicant');
        $parent = $file->attachable;
        abort_unless(match (true) {
            $parent instanceof Applicant => $parent->is($me),
            $parent instanceof JobApplication => $parent->applicant_id === $me->id && $parent->cv_id === $file->id,
            $parent instanceof ApplicationMessage => $parent->application->applicant_id === $me->id,
            default => false,
        }, 404);

        return AttachmentController::stream($request, $file);
    }
}

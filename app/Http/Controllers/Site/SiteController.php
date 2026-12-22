<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\JobApplication;
use App\Models\Lead;
use App\Models\PortfolioProject;
use App\Models\Post;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vacancy;
use App\Notifications\LeadNotification;
use App\Notifications\OfficeNotification;
use App\Services\RecruitmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SiteController extends Controller
{
    /** Page => [title, description]. Rendered on the server so search engines see them. */
    public const PAGES = [
        'home' => ['Engineering Digital Solutions for a Smarter Future', 'Allos designs and develops innovative software systems, secure digital infrastructure and intelligent technology solutions. Based in Tanzania, serving clients worldwide.'],
        'about' => ['About Us', 'Allos Company Limited is a Tanzania-based technology partner building secure, scalable software for modern organizations.'],
        'services' => ['Services', 'Software development, data management and analytics, cybersecurity and digital infrastructure from Allos.'],
        'solutions' => ['Solutions', 'Enterprise management, data management, logistics and surveillance systems designed, developed and supported by Allos.'],
        'industries' => ['Industries', 'Technology for government, financial services, logistics, education, enterprises and development partners.'],
        'technologies' => ['Technologies', 'The languages, frameworks, databases and tools Allos uses to build and run software.'],
        'contact' => ['Contact Us', 'Talk to the Allos team in Dar es Salaam, Tanzania about your vision or operational challenge.'],
    ];

    public function page(Request $request): Response
    {
        $page = $request->route()->getName();
        [$title, $description] = self::PAGES[$page];

        $props = $page === 'home' ? ['projects' => $this->portfolio()->limit(3)->get()] : [];

        return Inertia::render("site/{$page}", $props)->withViewData(['title' => $title, 'description' => $description]);
    }

    public function insights(): Response
    {
        return Inertia::render('site/insights', ['posts' => Post::published()->latest('published_at')->get(['id', 'title', 'slug', 'excerpt', 'published_at'])])
            ->withViewData(['title' => 'Insights', 'description' => 'Articles and updates from the Allos team.']);
    }

    public function insight(string $slug): Response
    {
        $post = Post::published()->with('author:id,name')->where('slug', $slug)->firstOrFail();

        return Inertia::render('site/insight', ['post' => [...$post->only('title', 'excerpt', 'body', 'published_at'), 'author' => $post->author->name]])
            ->withViewData(['title' => $post->title, 'description' => $post->excerpt ?: mb_strimwidth($post->body, 0, 160, '…')]);
    }

    public function projects(): Response
    {
        return Inertia::render('site/projects', ['projects' => $this->portfolio()->get()])
            ->withViewData(['title' => 'Our Projects', 'description' => 'Software and systems designed, built and supported by Allos.']);
    }

    public function project(string $slug): Response
    {
        $project = PortfolioProject::published()->where('slug', $slug)->firstOrFail();

        return Inertia::render('site/project', ['project' => $project->only('title', 'client', 'category', 'summary', 'body', 'services', 'technologies', 'url', 'image_url')])
            ->withViewData(['title' => $project->title, 'description' => $project->summary]);
    }

    public function careers(): Response
    {
        return Inertia::render('site/careers', ['vacancies' => Vacancy::open()->latest('published_at')->get(['id', 'title', 'slug', 'department', 'location', 'type', 'summary', 'closes_on'])])
            ->withViewData(['title' => 'Careers', 'description' => 'Open positions at Allos Company Limited in Tanzania.']);
    }

    public function vacancy(string $slug): Response
    {
        // A closed advert keeps its page, so shared links explain what happened.
        $vacancy = Vacancy::published()->where('slug', $slug)->firstOrFail();

        return Inertia::render('site/vacancy', ['vacancy' => [...$vacancy->only('title', 'slug', 'department', 'location', 'type', 'summary', 'body'), 'closes_on' => $vacancy->closes_on?->toDateString(), 'open' => $vacancy->isOpen()], 'sources' => JobApplication::SOURCES])
            ->withViewData(['title' => $vacancy->title, 'description' => $vacancy->summary ?: mb_strimwidth($vacancy->body, 0, 160, '…')]);
    }

    public function apply(Request $request, string $slug): RedirectResponse
    {
        $vacancy = Vacancy::published()->where('slug', $slug)->firstOrFail();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('job_applications')->where('vacancy_id', $vacancy->id)],
            'phone' => ['required', 'string', 'max:40'], 'message' => ['nullable', 'string', 'max:5000'],
            'cv' => ['required', 'file', 'mimes:pdf,doc,docx', 'max:5120'], 'source' => ['nullable', Rule::in(JobApplication::SOURCES)],
        ], ['email.unique' => 'You have already applied for this position with this email address.']);

        if (! $vacancy->isOpen()) {
            throw ValidationException::withMessages(['cv' => 'Applications for this position are closed.']);
        }

        // Hidden from people, as in the contact form.
        if (! $request->filled('website')) {
            unset($data['cv']);
            $application = DB::transaction(function () use ($vacancy, $data, $request) {
                $application = $vacancy->applications()->create([...$data, 'source' => $data['source'] ?? 'website', 'status' => 'received', 'stage_at' => now()]);
                $application->update(['cv_id' => $application->attach($request->file('cv'), null)->id]);
                $application->record('received the application from the website');

                return $application;
            });
            $recruitment = app(RecruitmentService::class);
            $recruitment->email($application, 'received');
            Notification::send($recruitment->team($vacancy), new OfficeNotification('New job application', "{$application->name}, {$vacancy->title}", "/office/candidates/{$application->id}", mail: true));
        }

        return $this->done('Your application has been sent.');
    }

    /** @return Builder<PortfolioProject> */
    private function portfolio(): Builder
    {
        return PortfolioProject::published()->select('id', 'title', 'slug', 'client', 'category', 'summary', 'technologies', 'services', 'image', 'logo')->latest('published_at');
    }

    public function contact(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
            'organization' => ['nullable', 'string', 'max:255'], 'service' => ['nullable', 'string', 'max:255'], 'message' => ['required', 'string', 'max:5000'],
        ]);

        // "website" is hidden from people; only bots fill it in. They get the same answer.
        if (! $request->filled('website')) {
            $lead = Lead::create([...$data, 'source' => 'website', 'status' => 'new']);
            $note = new OfficeNotification('New website enquiry', $lead->name.($lead->organization ? " ({$lead->organization})" : ''), "/office/leads/{$lead->id}");
            Notification::send(User::active()->permission('crm.manage')->get(), $note);
            Notification::route('mail', Setting::company()['leads_email'])->notify(new LeadNotification($lead));
        }

        return $this->done('Thank you. Your message has been sent.');
    }

    public function sitemap(): HttpResponse
    {
        $urls = collect([...array_keys(self::PAGES), 'insights', 'projects', 'careers'])->map(fn ($p) => route($p))
            ->merge(Post::published()->pluck('slug')->map(fn ($s) => url("insights/{$s}")))
            ->merge(PortfolioProject::published()->pluck('slug')->map(fn ($s) => url("projects/{$s}")))
            ->merge(Vacancy::open()->pluck('slug')->map(fn ($s) => url("careers/{$s}")));
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$urls->map(fn ($u) => '<url><loc>'.e($u).'</loc></url>')->implode('').'</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}

<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Post;
use App\Models\User;
use App\Notifications\LeadNotification;
use App\Notifications\OfficeNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Notification;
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
        'contact' => ['Contact Us', 'Talk to the Allos team in Dar es Salaam, Tanzania about your vision or operational challenge.'],
    ];

    public function page(Request $request): Response
    {
        $page = $request->route()->getName();
        [$title, $description] = self::PAGES[$page];

        return Inertia::render("site/{$page}")->withViewData(['title' => $title, 'description' => $description]);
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

    public function contact(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
            'organization' => ['nullable', 'string', 'max:255'], 'service' => ['nullable', 'string', 'max:255'], 'message' => ['required', 'string', 'max:5000'],
        ]);

        // "website" is hidden from people; only bots fill it in. They get the same answer.
        if (! $request->filled('website')) {
            $lead = Lead::create([...$data, 'source' => 'website', 'status' => 'new']);
            $note = new OfficeNotification('New website enquiry', $lead->name.($lead->organization ? " ({$lead->organization})" : ''), '/office/leads');
            Notification::send(User::active()->permission('crm.manage')->get(), $note);
            Notification::route('mail', config('office.leads_email'))->notify(new LeadNotification($lead));
        }

        return $this->done('Thank you. Your message has been sent.');
    }

    public function sitemap(): HttpResponse
    {
        $urls = collect([...array_keys(self::PAGES), 'insights'])->map(fn ($p) => route($p))->merge(Post::published()->pluck('slug')->map(fn ($s) => url("insights/{$s}")));
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$urls->map(fn ($u) => '<url><loc>'.e($u).'</loc></url>')->implode('').'</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}

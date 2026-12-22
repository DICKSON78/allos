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
    public const PAGES = ['about', 'services', 'solutions', 'industries', 'contact'];

    public function insights(): Response
    {
        return Inertia::render('site/insights', ['posts' => Post::published()->latest('published_at')->get(['id', 'title', 'slug', 'excerpt', 'published_at'])]);
    }

    public function insight(string $slug): Response
    {
        return Inertia::render('site/insight', ['post' => Post::published()->with('author:id,name')->where('slug', $slug)->firstOrFail()->only('title', 'excerpt', 'body', 'published_at', 'author')]);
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
        $urls = collect(['', ...self::PAGES, 'insights'])->map(fn ($p) => url($p))->merge(Post::published()->pluck('slug')->map(fn ($s) => url("insights/{$s}")));
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$urls->map(fn ($u) => '<url><loc>'.e($u).'</loc></url>')->implode('').'</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}

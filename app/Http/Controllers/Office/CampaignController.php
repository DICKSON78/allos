<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CrmTemplate;
use App\Models\Setting;
use App\Services\CampaignService;
use App\Support\Csv;
use App\Support\MailText;
use App\Support\Segments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** One email to many leads or clients. */
class CampaignController extends Controller
{
    public function __construct(private CampaignService $campaigns) {}

    public function index(): Response
    {
        return Inertia::render('office/crm/campaigns', [
            'campaigns' => Campaign::with('user:id,name')->latest('id')->paginate(30)->through(fn ($c) => [...$c->only('id', 'name', 'subject', 'on', 'status', 'send_at', 'started_at'), 'by' => $c->user?->name, 'figures' => $this->campaigns->figures($c)]),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, new Campaign(['name' => '', 'subject' => '', 'body' => '', 'on' => 'client', 'rules' => [], 'match' => 'all', 'everybody' => false]));
    }

    public function edit(Request $request, Campaign $campaign): Response
    {
        $this->draft($campaign);

        return $this->form($request, $campaign);
    }

    private function form(Request $request, Campaign $campaign): Response
    {
        $bar = fn (string $on) => Segments::bar($request, $on, $campaign->on === $on ? ['rules' => $campaign->rules, 'match' => $campaign->match, 'segment' => null] : ['rules' => [], 'match' => 'all', 'segment' => null]);

        return Inertia::render('office/crm/campaign-form', [
            'campaign' => $campaign->only('id', 'name', 'subject', 'body', 'on', 'rules', 'match', 'everybody'), 'bars' => ['client' => $bar('client'), 'lead' => $bar('lead')],
            'templates' => CrmTemplate::orderBy('name')->get(['id', 'name', 'subject', 'body']), 'fields' => MailText::FIELDS, 'sender' => $request->user()->only('name', 'job_title'), 'company' => Setting::publicCompany(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $campaign = Campaign::create([...$this->validated($request), 'user_id' => $request->user()->id]);
        $campaign->record('wrote the campaign');

        return $this->done('Saved. Nothing goes out before you start it.', $campaign->url());
    }

    public function update(Request $request, Campaign $campaign): RedirectResponse
    {
        $this->draft($campaign);
        $campaign->update($this->validated($request));

        return $this->done('Campaign saved.', $campaign->url());
    }

    public function show(Campaign $campaign): Response
    {
        $draft = in_array($campaign->status, ['draft', 'scheduled'], true);
        $audience = $draft ? $this->campaigns->audience($campaign) : null;
        $clicks = $campaign->links ? CampaignRecipient::where('campaign_id', $campaign->id)->sum('clicks') : 0;

        return Inertia::render('office/crm/campaign', [
            'campaign' => [...$campaign->only('id', 'name', 'subject', 'on', 'rules', 'match', 'status', 'send_at', 'started_at', 'finished_at', 'links'), 'by' => $campaign->user?->name, 'html' => MailText::html($campaign->body)],
            'fields' => Segments::describe($campaign->on), 'figures' => $this->campaigns->figures($campaign), 'clicks' => (int) $clicks, 'perHour' => (int) Setting::crm()['campaign_per_hour'], 'canMail' => Setting::canSendMail(),
            'audience' => $audience ? ['count' => $audience['people']->count(), 'out' => $audience['out'], 'without' => $audience['without'], 'some' => $audience['people']->take(20)->map(fn ($p, $email) => ['email' => $email, 'name' => $p['name']])->values()] : null,
            'recipients' => $draft ? null : $campaign->recipients()->orderByRaw('replied_at is null, clicked_at is null')->orderBy('id')->paginate(50),
            'activities' => $campaign->activities()->with('user:id,name')->latest('id')->limit(50)->get(),
        ]);
    }

    /** How many people the conditions in the form mean, before anything is saved. */
    public function audience(Request $request): JsonResponse
    {
        $data = $request->validate(['on' => ['required', 'in:lead,client'], 'match' => ['required', 'in:all,any'], 'rules' => ['nullable', 'array'], 'everybody' => ['boolean']]);
        $found = $this->campaigns->audience(new Campaign([...$data, 'rules' => Segments::clean($data['on'], $data['rules'] ?? []), 'everybody' => $data['everybody'] ?? false]));

        return response()->json(['count' => $found['people']->count(), 'out' => $found['out'], 'without' => $found['without'], 'some' => $found['people']->take(5)->pluck('name')->all()]);
    }

    public function test(Request $request, Campaign $campaign): RedirectResponse
    {
        $this->campaigns->try($campaign, $request->user());

        return $this->done("Sent to {$request->user()->email}.");
    }

    public function start(Request $request, Campaign $campaign): RedirectResponse
    {
        $at = $request->validate(['send_at' => ['nullable', 'date', 'after:now']], ['send_at.after' => 'Choose a time that is still to come.'])['send_at'] ?? null;
        $this->campaigns->start($campaign, $at);

        return $this->done($at ? 'Planned.' : 'Started. The first emails go out within a minute.');
    }

    public function pause(Campaign $campaign): RedirectResponse
    {
        $this->change($campaign, 'sending', 'paused', 'paused it');

        return $this->done('Paused. What went out already cannot be taken back.');
    }

    public function resume(Campaign $campaign): RedirectResponse
    {
        $this->change($campaign, 'paused', 'sending', 'went on with it');

        return $this->done('It goes on.');
    }

    /** Back to a draft while nothing went out, or the end for those who are still waiting. */
    public function cancel(Campaign $campaign): RedirectResponse
    {
        if ($campaign->status === 'scheduled') {
            $this->change($campaign, 'scheduled', 'draft', 'took it back', ['send_at' => null]);

            return $this->done('It is a draft again.');
        }

        $this->change($campaign, 'paused', 'finished', 'stopped it', ['finished_at' => now()]);
        $campaign->recipients()->where('status', 'waiting')->update(['status' => 'skipped', 'error' => 'The campaign was stopped.']);

        return $this->done('Stopped.');
    }

    public function copy(Request $request, Campaign $campaign): RedirectResponse
    {
        $copy = Campaign::create([...$campaign->only('subject', 'body', 'on', 'rules', 'match', 'everybody'), 'name' => mb_substr("{$campaign->name} (copy)", 0, 150), 'user_id' => $request->user()->id]);
        $copy->record("copied it from {$campaign->name}");

        return $this->done('Copied.', "{$copy->url()}/edit");
    }

    public function destroy(Campaign $campaign): RedirectResponse
    {
        abort_unless($campaign->status === 'draft', 422, 'What was sent stays, so everybody can see what clients got from us.');
        $campaign->activities()->delete();
        $campaign->delete();

        return $this->done('Campaign deleted.', '/office/crm/campaigns');
    }

    public function export(Campaign $campaign): StreamedResponse
    {
        return Csv::download("campaign-{$campaign->id}", ['Name', 'Email', 'Status', 'Sent', 'First click', 'Clicks', 'Answered', 'Unsubscribed', 'Remark'],
            $campaign->recipients()->orderBy('id')->lazy()->map(fn ($r) => [$r->name, $r->email, $r->status, $r->sent_at, $r->clicked_at, $r->clicks, $r->replied_at, $r->out_at, $r->error]));
    }

    private function draft(Campaign $campaign): void
    {
        abort_unless($campaign->status === 'draft', 422, 'This campaign was started, so it cannot be changed. Make a copy.');
    }

    private function change(Campaign $campaign, string $from, string $to, string $words, array $also = []): void
    {
        abort_unless(Campaign::whereKey($campaign->id)->where('status', $from)->update(['status' => $to, ...$also]), 422, 'The campaign is no longer in that state. Open the page again.');
        $campaign->refresh()->record($words);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'subject' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:20000'], 'on' => ['required', 'in:lead,client'],
            'rules' => ['nullable', 'array'], 'match' => ['required', 'in:all,any'], 'everybody' => ['boolean'],
        ]);
        MailText::check('subject', $data['subject']);
        MailText::check('body', $data['body']);

        return [...$data, 'rules' => Segments::clean($data['on'], $data['rules'] ?? []), 'everybody' => $data['everybody'] ?? false];
    }
}

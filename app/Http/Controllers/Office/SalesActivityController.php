<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\SalesActivity;
use App\Models\User;
use App\Notifications\OfficeNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Calls, meetings and other contacts with leads and clients, planned or done. */
class SalesActivityController extends Controller
{
    public function index(Request $request): Response
    {
        $everyone = $request->boolean('everyone');
        $list = fn () => SalesActivity::with('lead:id,name,organization', 'deal:id,title', 'client:id,name', 'owner:id,name')->when(! $everyone, fn ($q) => $q->where('owner_id', $request->user()->id));

        return Inertia::render('office/sales/follow-ups', [
            'planned' => $list()->whereNull('done_at')->orderBy('due_at')->limit(500)->get(),
            'done' => $list()->where('done_at', '>=', now()->subDays(14))->latest('done_at')->limit(200)->get(),
            'everyone' => $everyone, 'types' => SalesActivity::TYPES, 'users' => User::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $on = $request->validate(['lead_id' => ['nullable', 'required_without_all:client_id,deal_id', 'exists:leads,id'], 'client_id' => ['nullable', 'exists:clients,id'], 'deal_id' => ['nullable', 'exists:deals,id'], 'done' => ['boolean']]);
        // The history of a client also shows what was about its deals and its earlier lead.
        $on['client_id'] ??= Deal::whereKey($on['deal_id'] ?? null)->value('client_id') ?? Lead::whereKey($on['lead_id'] ?? null)->value('client_id');
        $done = $on['done'] ?? false;
        unset($on['done']);
        $activity = SalesActivity::create([...$data, ...$on, 'owner_id' => $data['owner_id'] ?? $request->user()->id, 'due_at' => $done ? null : $data['due_at'], 'done_at' => $done ? ($data['due_at'] ?? now()) : null]);

        if (! $done && $activity->owner_id !== $request->user()->id) {
            $activity->owner->notify(new OfficeNotification('Follow-up planned for you', "{$activity->subject}, {$activity->due_at->format('j M Y H:i')}", $this->url($activity), mail: true));
        }

        return $this->done($done ? 'Contact logged.' : 'Follow-up planned.');
    }

    public function update(Request $request, SalesActivity $activity): RedirectResponse
    {
        $data = $this->validated($request);
        $activity->update([...$data, 'owner_id' => $data['owner_id'] ?? $activity->owner_id, ...($activity->done_at ? ['due_at' => $activity->due_at, 'done_at' => $data['due_at']] : [])]);

        return $this->done('Follow-up updated.');
    }

    /** Marks it as done with what came out of it, or opens it again. */
    public function toggle(Request $request, SalesActivity $activity): RedirectResponse
    {
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:5000']]);

        if ($activity->done_at) {
            $activity->update(['done_at' => null, 'due_at' => $activity->due_at ?? now()]);

            return $this->done('Follow-up opened again.');
        }

        $activity->update(['done_at' => now(), ...(filled($data['notes'] ?? null) ? ['notes' => $data['notes']] : [])]);

        return $this->done('Follow-up done.');
    }

    public function destroy(SalesActivity $activity): RedirectResponse
    {
        $activity->delete();

        return $this->done('Follow-up removed.');
    }

    private function url(SalesActivity $activity): string
    {
        return match (true) {
            (bool) $activity->deal_id => "/office/deals/{$activity->deal_id}",
            (bool) $activity->client_id => "/office/clients/{$activity->client_id}",
            default => "/office/leads/{$activity->lead_id}",
        };
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'type' => ['required', Rule::in(SalesActivity::TYPES)], 'subject' => ['required', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:5000'],
            'due_at' => ['nullable', Rule::requiredIf(! $request->boolean('done')), 'date'], 'owner_id' => ['nullable', $this->activeUser()],
        ]);
    }
}

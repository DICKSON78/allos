<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Lead;
use App\Models\Quotation;
use App\Models\User;
use App\Notifications\OfficeNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class SalesService
{
    /** Marks the lead as won and gives it a client, once. */
    public function win(Lead $lead): Client
    {
        return DB::transaction(function () use ($lead) {
            $locked = Lead::lockForUpdate()->findOrFail($lead->id);

            if (! $locked->client_id) {
                $client = Client::create(['name' => $locked->title(), 'email' => $locked->email, 'phone' => $locked->phone, 'owner_id' => $locked->owner_id]);
                $client->contacts()->create(['name' => $locked->name, 'email' => $locked->email, 'phone' => $locked->phone]);
                $locked->client_id = $client->id;
                $locked->record('made it a client');
            }

            if ($locked->status !== 'won') {
                $locked->fill(['status' => 'won', 'closed_at' => now(), 'lost_reason' => null, 'lost_note' => null]);
                $locked->record('moved it to won');
            }

            $locked->save();
            Quotation::where('lead_id', $locked->id)->whereNull('client_id')->update(['client_id' => $locked->client_id]);

            return $locked->client()->first();
        });
    }

    /**
     * The client said yes or no, online or to somebody in the office.
     *
     * @param  array{decided_name: string, decision_note?: ?string, strokes?: ?array, decided_ip?: ?string}  $data
     */
    public function decide(Quotation $quotation, bool $accept, array $data): void
    {
        DB::transaction(function () use ($quotation, $accept, $data) {
            $locked = Quotation::with('lead')->lockForUpdate()->findOrFail($quotation->id);

            // Staff may record a late yes. The client cannot give one online.
            if ($locked->status !== 'sent' || (! auth()->check() && $locked->displayStatus() === 'expired')) {
                throw ValidationException::withMessages(['decision' => 'This quotation can no longer be answered.']);
            }

            $locked->update([...$data, 'status' => $accept ? 'accepted' : 'declined', 'decided_at' => now()]);
            $locked->record(($accept ? 'accepted' : 'declined').": {$data['decided_name']}");

            if ($accept && $locked->lead) {
                // What was agreed counts from now on, instead of the first guess.
                if ($locked->currency === 'TZS') {
                    $locked->lead->update(['value' => $locked->subtotal - $locked->discount]);
                }

                $this->win($locked->lead);
            }
        });

        $people = User::active()->whereIn('id', array_filter([$quotation->created_by, $quotation->lead?->owner_id, $quotation->client?->owner_id]))->whereKeyNot(auth()->id() ?? 0)->get();
        Notification::send($people, new OfficeNotification($accept ? 'Quotation accepted' : 'Quotation declined', trim("{$quotation->number}, {$data['decided_name']}. ".($data['decision_note'] ?? '')), "/office/quotations/{$quotation->id}", mail: true));
    }
}

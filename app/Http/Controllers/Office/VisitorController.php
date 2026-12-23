<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Parcel;
use App\Models\PhoneMessage;
use App\Models\User;
use App\Models\Visitor;
use App\Notifications\OfficeNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** What the reception has for one person: guests, messages and parcels. */
class VisitorController extends Controller
{
    public function index(Request $request): Response
    {
        $id = $request->user()->id;

        return Inertia::render('office/reception/mine', [
            'here' => Visitor::inside()->where('host_id', $id)->orderBy('checked_in_at')->get(self::SHOWN),
            'expected' => Visitor::whereNull('checked_in_at')->where('host_id', $id)->where(fn ($q) => $q->whereNull('expected_at')->orWhereDate('expected_at', '>=', today()))->orderByRaw('expected_at IS NULL')->orderBy('expected_at')->get(self::SHOWN),
            'past' => Visitor::whereNotNull('checked_out_at')->where('host_id', $id)->latest('checked_in_at')->limit(30)->get(self::SHOWN),
            'messages' => PhoneMessage::with('taker:id,name')->where('user_id', $id)->orderByRaw('done_at IS NOT NULL')->latest('id')->limit(100)->get(),
            'parcels' => Parcel::where('user_id', $id)->orderByRaw('done_at IS NOT NULL')->latest('id')->limit(100)->get(),
        ]);
    }

    private const SHOWN = ['id', 'name', 'organization', 'phone', 'email', 'purpose', 'people', 'host_id', 'expected_at', 'checked_in_at', 'checked_out_at', 'answer', 'answer_note', 'meeting_id'];

    public function store(Request $request): RedirectResponse
    {
        Visitor::create($this->data($request));

        return $this->done('Visitor announced to the reception.');
    }

    public function update(Request $request, Visitor $visitor): RedirectResponse
    {
        $this->mayChange($request, $visitor);
        $visitor->update($this->data($request));

        return $this->done('Visitor updated.');
    }

    public function destroy(Request $request, Visitor $visitor): RedirectResponse
    {
        $this->mayChange($request, $visitor);
        $visitor->delete();

        return $this->done('Visitor removed.');
    }

    /** The host tells the reception what to say to the guest who is waiting. */
    public function answer(Request $request, Visitor $visitor): RedirectResponse
    {
        abort_unless($visitor->host_id === $request->user()->id && $visitor->checked_in_at && ! $visitor->checked_out_at, 403);
        $data = $request->validate(['answer' => ['required', Rule::in(Visitor::ANSWERS)], 'note' => ['nullable', 'string', 'max:255']]);
        $visitor->update(['answer' => $data['answer'], 'answer_note' => $data['note'] ?? null, 'answered_at' => now()]);
        $say = ['coming' => 'is coming', 'wait' => 'asks to wait a little', 'busy' => 'cannot meet now'][$data['answer']];
        // Whoever let the guest in, or everybody at the desk when that is not known.
        $desk = User::active()->permission('reception.manage')->when($visitor->checked_in_by, fn ($q, $id) => $q->whereKey($id))->whereKeyNot($request->user()->id)->get();
        Notification::send($desk, new OfficeNotification("{$request->user()->name} {$say}", implode('. ', array_filter(["For {$visitor->name}, badge {$visitor->badge}", $data['note'] ?? null])), '/office/reception'));

        return $this->done('The reception knows.');
    }

    public function finishMessage(Request $request, PhoneMessage $message): RedirectResponse
    {
        abort_unless($message->user_id === $request->user()->id, 403);
        $message->update(['done_at' => $message->done_at ? null : now()]);

        return back();
    }

    /** @return array<string, mixed> */
    public static function rules(mixed $activeUser): array
    {
        return [
            'name' => ['required', 'string', 'max:255'], 'organization' => ['nullable', 'string', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:255'],
            'purpose' => ['nullable', 'string', 'max:255'], 'host_id' => ['nullable', $activeUser], 'expected_at' => ['nullable', 'date'], 'people' => ['nullable', 'integer', 'between:1,200'],
        ];
    }

    /** A host may change a visit until the guest arrives. After that it is a record of the reception. */
    private function mayChange(Request $request, Visitor $visitor): void
    {
        abort_unless($request->user()->can('reception.manage') || ($visitor->host_id === $request->user()->id && ! $visitor->checked_in_at), 403);
    }

    private function data(Request $request): array
    {
        $data = $request->validate(self::rules($this->activeUser()));
        $data['people'] ??= 1;

        // On their own page people announce their own guests; the desk may choose anybody.
        return $request->user()->can('reception.manage') && $request->has('host_id') ? $data : [...$data, 'host_id' => $request->user()->id];
    }
}

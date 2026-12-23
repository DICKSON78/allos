<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\Meeting;
use App\Models\Parcel;
use App\Models\PhoneMessage;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use App\Models\Visitor;
use App\Notifications\OfficeNotification;
use App\Support\Csv;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The front desk: guests, calls, letters and parcels, and who is in the office. */
class ReceptionController extends Controller
{
    public function index(): Response
    {
        $inside = Visitor::inside()->with('host:id,name')->orderBy('checked_in_at')->get();
        $expected = Visitor::expected()->with('host:id,name,phone', 'meeting:id,room_id', 'meeting.room:id,name')->where(fn ($q) => $q->whereNull('expected_at')->orWhereDate('expected_at', today()))
            ->orderByRaw('expected_at IS NULL')->orderBy('expected_at')->limit(200)->get();
        $meetings = Meeting::with('room:id,name', 'organizer:id,name')->withCount('guests')->whereNotNull('room_id')->whereDate('starts_at', today())->where('ends_at', '>=', now())->orderBy('starts_at')->get();

        return Inertia::render('office/reception/desk', [
            'inside' => $inside, 'expected' => $expected,
            // The desk needs to know where people go, not what a private meeting is about.
            'meetings' => $meetings->map(fn ($m) => ['id' => $m->id, 'starts_at' => $m->starts_at, 'ends_at' => $m->ends_at, 'room' => $m->room->name, 'organizer' => $m->organizer->name, 'guests' => $m->guests_count]),
            'rooms' => Room::orderBy('name')->get()->map(function ($r) use ($meetings) {
                $own = $meetings->where('room_id', $r->id);
                $now = $own->first(fn ($m) => $m->starts_at->isPast());

                return [...$r->only('id', 'name', 'location'), 'busy_until' => $now?->ends_at, 'next_at' => $now ? null : $own->first()?->starts_at];
            }),
            'counts' => [
                'people' => (int) $inside->sum('people'), 'today' => (int) Visitor::whereDate('checked_in_at', today())->sum('people'),
                'messages' => PhoneMessage::whereNull('done_at')->count(), 'parcels' => Parcel::whereNull('done_at')->count(),
            ],
            'badge' => Visitor::freeBadge(), 'idTypes' => Visitor::ID_TYPES, 'users' => User::options(),
        ]);
    }

    /** Finds a guest who was here before, so nothing is typed twice. */
    public function lookup(Request $request): JsonResponse
    {
        $digits = preg_replace('/\D/', '', $request->validate(['phone' => ['required', 'string', 'max:40']])['phone']);
        // 0712…, +255 712… and 255712… are one number.
        $visits = strlen($digits) < 9 ? collect() : Visitor::whereNotNull('checked_in_at')
            ->whereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') LIKE ?", ['%'.substr($digits, -9)])->with('host:id,name')->latest('checked_in_at')->limit(50)->get();
        $last = $visits->first();

        return response()->json($last ? [...$last->only('name', 'organization', 'email', 'id_type', 'id_number', 'vehicle'), 'visits' => $visits->count(), 'last_at' => $last->checked_in_at, 'last_host' => $last->host?->name] : null);
    }

    /** Somebody who comes without being announced. */
    public function walkIn(Request $request): RedirectResponse
    {
        $data = $request->validate([...VisitorController::rules($this->activeUser()), ...$this->arrival()]);
        unset($data['expected_at']);
        $visitor = $this->receive(new Visitor, $data, $request->user());

        return $this->done("{$visitor->name} is checked in with badge {$visitor->badge}.");
    }

    public function checkIn(Request $request, Visitor $visitor): RedirectResponse
    {
        $data = $request->validate($this->arrival());
        abort_if($visitor->checked_in_at, 422, 'Already checked in.');
        $this->receive($visitor, $data, $request->user());

        return $this->done("{$visitor->name} is checked in with badge {$visitor->badge}.");
    }

    public function checkOut(Request $request, Visitor $visitor): RedirectResponse
    {
        abort_if(! $visitor->checked_in_at || $visitor->checked_out_at, 422, 'Not in the office.');
        $visitor->update(['checked_out_at' => now(), 'checked_out_by' => $request->user()->id]);

        return $this->done('Visitor checked out.');
    }

    /** A badge to print and wear. */
    public function badge(Visitor $visitor): \Illuminate\Http\Response
    {
        abort_unless($visitor->checked_in_at, 404);
        $visitor->load('host:id,name');

        return Pdf::loadView('pdf.badge', ['visitor' => $visitor, 'company' => Setting::company()])->setPaper([0, 0, 252, 160])->stream("badge-{$visitor->badge}.pdf");
    }

    /** Everybody in the building, to count people at the meeting point in an emergency. */
    public function inside(): \Illuminate\Http\Response
    {
        return Pdf::loadView('pdf.inside', [
            'company' => Setting::company(), 'visitors' => Visitor::inside()->with('host:id,name')->orderBy('name')->get(),
            'staff' => Attendance::with('user.department:id,name')->whereNull('checked_out_at')->where('place', 'office')->whereDate('date', today())->get()->sortBy('user.name'),
        ])->stream('in-the-building.pdf');
    }

    public function visits(Request $request): Response
    {
        $filter = $this->filter($request);
        $all = $this->found($filter);
        $minutes = (clone $all)->whereNotNull('checked_out_at')->selectRaw('avg(timestampdiff(minute, checked_in_at, checked_out_at)) as m')->value('m');

        return Inertia::render('office/reception/visits', [
            'filter' => $filter,
            'visits' => (clone $all)->with('host:id,name', 'receivedBy:id,name')->latest('checked_in_at')->paginate(30)->withQueryString(),
            'totals' => ['visits' => (clone $all)->count(), 'people' => (int) (clone $all)->sum('people'), 'minutes' => $minutes === null ? null : (int) round($minutes)],
            'hosts' => (clone $all)->join('users', 'users.id', '=', 'visitors.host_id')->groupBy('users.id', 'users.name')->selectRaw('users.id, users.name, count(*) as total')->orderByDesc('total')->limit(5)->get(),
            'users' => User::options(), 'idTypes' => Visitor::ID_TYPES,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filter = $this->filter($request);

        return Csv::download("visits-{$filter['from']}-{$filter['to']}", ['Name', 'Organization', 'Phone', 'People', 'Purpose', 'Visiting', 'Badge', 'ID', 'ID number', 'Vehicle', 'Items', 'In', 'Out', 'Received by'],
            $this->found($filter)->with('host:id,name', 'receivedBy:id,name')->orderBy('checked_in_at')->lazy()->map(fn ($v) => [
                $v->name, $v->organization, $v->phone, $v->people, $v->purpose, $v->host?->name, $v->badge, $v->id_type, $v->id_number, $v->vehicle, $v->items, $v->checked_in_at->format('Y-m-d H:i'), $v->checked_out_at?->format('Y-m-d H:i'), $v->receivedBy?->name,
            ]));
    }

    /** Who can be reached right now. */
    public function people(): Response
    {
        $today = Attendance::whereDate('date', today())->get()->keyBy('user_id');
        $leave = LeaveRequest::where('status', 'approved')->whereDate('starts_on', '<=', today())->whereDate('ends_on', '>=', today())->get()->keyBy('user_id');
        $busy = Meeting::with('attendees:id', 'room:id,name')->where('starts_at', '<=', now())->where('ends_at', '>', now())->get();

        return Inertia::render('office/reception/people', [
            'people' => User::active()->with('department:id,name')->orderBy('name')->get()->map(function (User $u) use ($today, $leave, $busy) {
                $day = $today->get($u->id);
                $meeting = $busy->first(fn ($m) => $m->attendees->contains('id', $u->id));

                return [
                    ...$u->only('id', 'name', 'job_title', 'phone'), 'department' => $u->department?->name,
                    'state' => match (true) {
                        $day && ! $day->checked_out_at => $day->place === 'office' ? 'in_office' : $day->place,
                        (bool) $day => 'left',
                        $leave->has($u->id) => 'on_leave',
                        default => 'not_in',
                    },
                    'since' => $day?->checked_out_at ?? $day?->checked_in_at, 'back_on' => $leave->get($u->id)?->ends_on->copy()->addDay()->toDateString(),
                    'meeting' => $meeting ? ['until' => $meeting->ends_at, 'room' => $meeting->room?->name] : null,
                ];
            }),
        ]);
    }

    public function messages(Request $request): Response
    {
        return Inertia::render('office/reception/messages', [
            'messages' => PhoneMessage::with('user:id,name', 'taker:id,name')->when($request->boolean('open'), fn ($q) => $q->whereNull('done_at'))->latest('id')->paginate(30)->withQueryString(),
            'open' => $request->boolean('open'), 'users' => User::options(),
        ]);
    }

    public function storeMessage(Request $request): RedirectResponse
    {
        $message = PhoneMessage::create([...$this->message($request), 'taken_by' => $request->user()->id]);
        $this->tellAboutMessage($message, $request->user());

        return $this->done('Message sent.');
    }

    public function updateMessage(Request $request, PhoneMessage $message): RedirectResponse
    {
        $before = $message->user_id;
        $message->update($this->message($request));
        $before === $message->user_id || $this->tellAboutMessage($message, $request->user());

        return $this->done('Message updated.');
    }

    public function destroyMessage(PhoneMessage $message): RedirectResponse
    {
        $message->delete();

        return $this->done('Message deleted.');
    }

    public function parcels(Request $request): Response
    {
        $filter = $request->validate(['direction' => ['nullable', 'in:in,out'], 'open' => ['nullable', 'boolean'], 'search' => ['nullable', 'string', 'max:100']]);

        return Inertia::render('office/reception/parcels', [
            'parcels' => Parcel::with('user:id,name', 'logger:id,name')->when($filter['direction'] ?? null, fn ($q, $d) => $q->where('direction', $d))->when($filter['open'] ?? false, fn ($q) => $q->whereNull('done_at'))
                ->when($filter['search'] ?? null, fn ($q, $s) => $q->where(fn ($o) => $o->where('outside', 'like', "%{$s}%")->orWhere('tracking', 'like', "%{$s}%")->orWhere('description', 'like', "%{$s}%")->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$s}%"))))
                ->latest('id')->paginate(30)->withQueryString(),
            'filter' => ['direction' => $filter['direction'] ?? '', 'open' => (bool) ($filter['open'] ?? false), 'search' => $filter['search'] ?? ''],
            'kinds' => Parcel::KINDS, 'users' => User::options(),
        ]);
    }

    public function storeParcel(Request $request): RedirectResponse
    {
        $parcel = Parcel::create([...$this->parcel($request), ...$request->validate(['direction' => ['required', 'in:in,out']]), 'logged_by' => $request->user()->id]);
        $this->tellAboutParcel($parcel, $request->user());

        return $this->done('Saved.');
    }

    public function updateParcel(Request $request, Parcel $parcel): RedirectResponse
    {
        $before = $parcel->user_id;
        $parcel->update($this->parcel($request));
        $before === $parcel->user_id || $this->tellAboutParcel($parcel, $request->user());

        return $this->done('Saved.');
    }

    /** Handed to the colleague, or to the courier. */
    public function finishParcel(Request $request, Parcel $parcel): RedirectResponse
    {
        abort_if((bool) $parcel->done_at, 422, 'This is finished already.');
        $name = $request->validate(['name' => ['nullable', 'string', 'max:255']])['name'] ?? $parcel->user()->value('name');
        $parcel->update(['done_at' => now(), 'done_name' => $name]);

        if ($parcel->direction === 'out' && $parcel->user_id && $parcel->user_id !== $request->user()->id) {
            $parcel->user->notify(new OfficeNotification('Your parcel is on its way', "To {$parcel->outside}".($parcel->tracking ? ", {$parcel->courier} {$parcel->tracking}" : ''), '/office/visitors'));
        }

        return $this->done('Saved.');
    }

    public function destroyParcel(Parcel $parcel): RedirectResponse
    {
        $parcel->delete();

        return $this->done('Deleted.');
    }

    /** @param array<string, mixed> $data */
    private function receive(Visitor $visitor, array $data, User $by): Visitor
    {
        DB::transaction(function () use ($visitor, $data, $by) {
            // Two desks at the same time must not hand out one badge.
            Visitor::inside()->lockForUpdate()->get('id');
            $badge = trim((string) ($data['badge'] ?? '')) ?: Visitor::freeBadge();

            if (Visitor::inside()->where('badge', $badge)->exists()) {
                throw ValidationException::withMessages(['badge' => "Badge {$badge} is worn by somebody in the building."]);
            }

            $visitor->fill([...$data, 'badge' => $badge, 'people' => $data['people'] ?? 1, 'checked_in_at' => now(), 'checked_in_by' => $by->id])->save();
        });

        if ($visitor->host_id && $visitor->host_id !== $by->id) {
            $visitor->load('host')->host->notify(new OfficeNotification('Your visitor has arrived', implode(', ', array_filter([$visitor->name, $visitor->organization])).'. Tell the reception if you are coming.', '/office/visitors'));
        }

        return $visitor;
    }

    private function tellAboutMessage(PhoneMessage $message, User $by): void
    {
        if ($message->user_id !== $by->id) {
            $message->load('user')->user->notify(new OfficeNotification($message->urgent ? 'Urgent message from the reception' : 'Message from the reception', "{$message->caller}: ".mb_strimwidth($message->body, 0, 120, '…'), '/office/visitors?view=messages', mail: true));
        }
    }

    private function tellAboutParcel(Parcel $parcel, User $by): void
    {
        if ($parcel->direction === 'in' && ! $parcel->done_at && $parcel->user_id && $parcel->user_id !== $by->id) {
            $parcel->load('user')->user->notify(new OfficeNotification('Something came for you', "From {$parcel->outside}. Collect it at the reception.", '/office/visitors?view=parcels', mail: true));
        }
    }

    /** @return array<string, mixed> */
    private function arrival(): array
    {
        return [
            'badge' => ['nullable', 'string', 'max:20'], 'people' => ['nullable', 'integer', 'between:1,200'], 'id_type' => ['nullable', Rule::in(Visitor::ID_TYPES)], 'id_number' => ['nullable', 'string', 'max:60'],
            'vehicle' => ['nullable', 'string', 'max:60'], 'items' => ['nullable', 'string', 'max:255'],
        ];
    }

    private function message(Request $request): array
    {
        return $request->validate([
            'user_id' => ['required', $this->activeUser()], 'caller' => ['required', 'string', 'max:255'], 'organization' => ['nullable', 'string', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
            'body' => ['required', 'string', 'max:5000'], 'urgent' => ['boolean'], 'call_back' => ['boolean'],
        ]);
    }

    private function parcel(Request $request): array
    {
        return $request->validate([
            'kind' => ['required', Rule::in(Parcel::KINDS)], 'outside' => ['required', 'string', 'max:255'], 'user_id' => ['nullable', $this->activeUser()], 'description' => ['nullable', 'string', 'max:255'],
            'courier' => ['nullable', 'string', 'max:255'], 'tracking' => ['nullable', 'string', 'max:255'], 'place' => ['nullable', 'string', 'max:255'],
        ]);
    }

    /** @return array{from: string, to: string, search: string, host: ?int} */
    private function filter(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'], 'search' => ['nullable', 'string', 'max:100'], 'host' => ['nullable', 'integer']]);

        return ['from' => $data['from'] ?? today()->startOfMonth()->toDateString(), 'to' => $data['to'] ?? today()->toDateString(), 'search' => $data['search'] ?? '', 'host' => isset($data['host']) ? (int) $data['host'] : null];
    }

    /** @return Builder<Visitor> */
    private function found(array $filter): Builder
    {
        return Visitor::query()->whereDate('checked_in_at', '>=', $filter['from'])->whereDate('checked_in_at', '<=', $filter['to'])->when($filter['host'], fn ($q, $id) => $q->where('host_id', $id))
            ->when($filter['search'], fn ($q, $s) => $q->where(fn ($o) => $o->where('visitors.name', 'like', "%{$s}%")->orWhere('organization', 'like', "%{$s}%")->orWhere('visitors.phone', 'like', "%{$s}%")->orWhere('vehicle', 'like', "%{$s}%")));
    }
}

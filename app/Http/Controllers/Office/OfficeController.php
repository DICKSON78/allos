<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\User;
use App\Models\Visitor;
use App\Notifications\OfficeNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

class OfficeController extends Controller
{
    public function announcements(): Response
    {
        return Inertia::render('office/announcements', ['announcements' => Announcement::with('user:id,name')->orderByDesc('pinned')->latest('id')->paginate(20)]);
    }

    public function storeAnnouncement(Request $request): RedirectResponse
    {
        $a = Announcement::create([...$this->announcement($request), 'user_id' => $request->user()->id]);
        Notification::send(User::active()->whereKeyNot($request->user()->id)->get(), new OfficeNotification('Announcement: '.$a->title, mb_strimwidth($a->body, 0, 140, '…'), '/office/announcements', mail: true));

        return $this->done('Announcement published.');
    }

    public function updateAnnouncement(Request $request, Announcement $announcement): RedirectResponse
    {
        $announcement->update($this->announcement($request));

        return $this->done('Announcement updated.');
    }

    public function destroyAnnouncement(Announcement $announcement): RedirectResponse
    {
        $announcement->delete();

        return $this->done('Announcement deleted.');
    }

    public function visitors(Request $request): Response
    {
        return Inertia::render('office/visitors', [
            'visitors' => Visitor::with('host:id,name')->when(! $request->user()->can('office.manage'), fn ($q) => $q->where('host_id', $request->user()->id))->latest('id')->paginate(30),
            'users' => User::options(),
        ]);
    }

    public function storeVisitor(Request $request): RedirectResponse
    {
        Visitor::create($this->visitor($request));

        return $this->done('Visitor registered.');
    }

    public function updateVisitor(Request $request, Visitor $visitor): RedirectResponse
    {
        $this->mayChange($request, $visitor);
        $visitor->update($this->visitor($request));

        return $this->done('Visitor updated.');
    }

    public function destroyVisitor(Request $request, Visitor $visitor): RedirectResponse
    {
        $this->mayChange($request, $visitor);
        $visitor->delete();

        return $this->done('Visitor removed.');
    }

    /** A host may change a visit until the guest arrives. After that it is a record of the reception. */
    private function mayChange(Request $request, Visitor $visitor): void
    {
        abort_unless($request->user()->can('office.manage') || ($visitor->host_id === $request->user()->id && ! $visitor->checked_in_at), 403);
    }

    private function visitor(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'organization' => ['nullable', 'string', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
            'purpose' => ['nullable', 'string', 'max:255'], 'host_id' => ['nullable', $this->activeUser()], 'expected_at' => ['nullable', 'date'],
        ]);

        return $request->user()->can('office.manage') ? $data : [...$data, 'host_id' => $request->user()->id];
    }

    public function visitorIn(Visitor $visitor): RedirectResponse
    {
        abort_if($visitor->checked_in_at, 422, 'Already checked in.');
        $visitor->update(['checked_in_at' => now()]);
        $visitor->load('host')->host?->notify(new OfficeNotification('Your visitor has arrived', $visitor->name, '/office/visitors'));

        return $this->done('Visitor checked in.');
    }

    public function visitorOut(Visitor $visitor): RedirectResponse
    {
        abort_if(! $visitor->checked_in_at || $visitor->checked_out_at, 422, 'Not in the office.');
        $visitor->update(['checked_out_at' => now()]);

        return $this->done('Visitor checked out.');
    }

    public function notifications(Request $request): Response
    {
        return Inertia::render('office/notifications', ['notifications' => $request->user()->notifications()->paginate(30)->through(fn ($n) => [
            'id' => $n->id, ...$n->data, 'read_at' => $n->read_at, 'created_at' => $n->created_at,
        ])]);
    }

    public function openNotification(Request $request, string $notification): RedirectResponse
    {
        $n = $request->user()->notifications()->findOrFail($notification);
        $n->markAsRead();

        return redirect($n->data['url']);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }

    private function announcement(Request $request): array
    {
        return $request->validate(['title' => ['required', 'string', 'max:255'], 'body' => ['required', 'string', 'max:10000'], 'pinned' => ['boolean']]);
    }
}

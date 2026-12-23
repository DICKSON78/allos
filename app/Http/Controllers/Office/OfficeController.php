<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\User;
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

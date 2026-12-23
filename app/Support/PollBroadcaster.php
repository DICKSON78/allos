<?php

namespace App\Support;

use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Keeps live events in the database, where open pages ask for them every few seconds. */
class PollBroadcaster extends Broadcaster
{
    /** How long an event waits for pages. */
    private const LIFE = 120;

    /** Without a sign for this long, a page is closed. Hidden pages ask every 20 seconds. */
    private const AWAY = 65;

    public function auth($request) {}

    public function validAuthenticationResponse($request, $result) {}

    public function broadcast(array $channels, $event, array $payload = []): void
    {
        unset($payload['socket']);
        $now = now();
        DB::table('live_events')->insert(array_map(fn ($c) => [
            'channel' => Str::after((string) $c, '-'), 'event' => $event, 'data' => json_encode($payload), 'sender' => null, 'created_at' => $now,
        ], $channels));

        if (random_int(1, 50) === 1) {
            DB::table('live_events')->where('created_at', '<', $now->subSeconds(self::LIFE))->delete();
            DB::table('live_members')->where('seen_at', '<', $now->subMinutes(5))->delete();
        }
    }

    /**
     * What happened since the last question, in the channels that this person may hear.
     *
     * @param  list<string>  $names  presence channels start with "presence-"
     * @param  list<array{channel: string, event: string, data: mixed}>  $sent
     */
    public function answer(Request $request, string $page, ?int $after, array $names, array $sent): array
    {
        $open = $refused = $members = [];

        foreach ($names as $full) {
            $name = Str::after($full, '-');

            try {
                $info = $this->mayHear($request, $name);
            } catch (AccessDeniedHttpException) {
                $refused[] = $full;

                continue;
            }

            $open[] = $name;

            if (str_starts_with($full, 'presence-')) {
                DB::table('live_members')->upsert(['channel' => $name, 'page' => $page, 'user_id' => $request->user()->id, 'info' => json_encode($info), 'seen_at' => now()], ['channel', 'page'], ['seen_at']);
                $members[$full] = DB::table('live_members')->where('channel', $name)->where('seen_at', '>', now()->subSeconds(self::AWAY))->orderBy('seen_at')->pluck('info', 'user_id')->map(fn ($i) => json_decode($i))->values();
            }
        }

        $left = DB::table('live_members')->where('page', $page);
        $left->whereNotIn('channel', array_map(fn ($n) => Str::after($n, 'presence-'), array_keys($members)))->delete();

        foreach ($sent as $s) {
            // Pages may only talk to the others in a channel that they are in, and not in the name of the system.
            if (in_array($s['channel'], $open, true)) {
                DB::table('live_events')->insert(['channel' => $s['channel'], 'event' => 'client-'.$s['event'], 'data' => json_encode($s['data']), 'sender' => $page, 'created_at' => now()]);
            }
        }

        $newest = (int) DB::table('live_events')->max('id');
        // Numbers are given before a transaction ends, so a lower one can appear later. The page leaves out what it knows.
        $events = $after === null || ! $open ? collect() : DB::table('live_events')->whereIn('channel', $open)->where(fn ($q) => $q->where('id', '>', $after)->orWhere(fn ($q) => $q->where('id', '>', $after - 200)->where('created_at', '>=', now()->subSeconds(10))))
            ->where(fn ($q) => $q->whereNull('sender')->orWhere('sender', '!=', $page))->orderBy('id')->limit(300)->get();

        return [
            'after' => $events->count() === 300 ? $events->last()->id : max($newest, (int) $after), 'members' => (object) $members, 'refused' => $refused,
            'events' => $events->map(fn ($e) => ['id' => $e->id, 'channel' => $e->channel, 'event' => $e->event, 'data' => json_decode($e->data)]),
        ];
    }

    private function mayHear(Request $request, string $name): mixed
    {
        $user = $request->user();

        foreach ($this->channels as $pattern => $callback) {
            if ($this->channelNameMatchesPattern($name, $pattern)) {
                return ($this->normalizeChannelHandlerToCallable($callback))($user, ...$this->extractAuthParameters($pattern, $name, $callback)) ?: throw new AccessDeniedHttpException;
            }
        }

        throw new AccessDeniedHttpException;
    }
}

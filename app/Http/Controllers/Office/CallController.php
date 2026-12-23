<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Call;
use App\Models\Channel;
use App\Services\ChatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CallController extends Controller
{
    public function __construct(private ChatService $chat) {}

    /** Starts a call, or joins the one that is already going on in this conversation. */
    public function start(Request $request, Channel $channel): JsonResponse
    {
        $this->authorize('post', $channel);
        $user = $request->user();

        [$call, $new] = DB::transaction(function () use ($channel, $user) {
            Channel::lockForUpdate()->find($channel->id);
            $open = Call::where('channel_id', $channel->id)->whereNull('ended_at')->latest('id')->first();

            if ($open?->present()->exists()) {
                return [$open, false];
            }

            $open?->update(['ended_at' => now()]);
            $call = Call::create(['channel_id' => $channel->id, 'user_id' => $user->id]);
            $call->people()->attach($user->id, ['joined_at' => now(), 'seen_at' => now()]);

            return [$call, true];
        });

        if ($new) {
            $this->chat->send($channel, $user, 'Started a call', extra: ['call_id' => $call->id]);
        }

        return $this->enter($request, $call);
    }

    public function join(Request $request, Call $call): JsonResponse
    {
        $this->authorize('post', $call->channel);

        return $this->enter($request, $call);
    }

    private function enter(Request $request, Call $call): JsonResponse
    {
        $user = $request->user();
        DB::transaction(function () use ($call, $user) {
            $locked = Call::lockForUpdate()->findOrFail($call->id);

            if ($locked->ended_at) {
                throw ValidationException::withMessages(['call' => 'This call has ended.']);
            }

            if ($locked->present()->whereKeyNot($user->id)->count() >= Call::MOST) {
                throw ValidationException::withMessages(['call' => 'This call is full. At most '.Call::MOST.' people can take part.']);
            }

            $locked->people()->syncWithoutDetaching([$user->id => ['joined_at' => now(), 'seen_at' => now(), 'left_at' => null]]);
        });
        $this->tell($call);
        $turn = config('office.calls.turn');

        return response()->json([
            'id' => $call->id,
            'channel_id' => $call->channel_id,
            'name' => $this->chat->displayName($call->channel->load('members:id,name'), $user),
            'servers' => array_values(array_filter([
                ['urls' => config('office.calls.stun')],
                $turn ? ['urls' => $turn, 'username' => config('office.calls.turn_username'), 'credential' => config('office.calls.turn_password')] : null,
            ])),
        ]);
    }

    /** Sent every half minute by a browser that is in the call. */
    public function alive(Request $request, Call $call): JsonResponse
    {
        $call->people()->updateExistingPivot($request->user()->id, ['seen_at' => now()]);

        return response()->json(['ended' => $call->ended_at !== null]);
    }

    public function leave(Request $request, Call $call): JsonResponse
    {
        $call->people()->updateExistingPivot($request->user()->id, ['left_at' => now()]);

        if (! $call->ended_at && $call->present()->doesntExist()) {
            $call->update(['ended_at' => now()]);
        }

        $this->tell($call);

        return response()->json(['ok' => true]);
    }

    private function tell(Call $call): void
    {
        if ($message = $call->message()->first()) {
            $this->chat->broadcast($message, 'updated');
        }
    }
}

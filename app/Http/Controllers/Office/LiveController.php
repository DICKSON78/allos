<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Support\PollBroadcaster;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

class LiveController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $live = Broadcast::driver();
        abort_unless($live instanceof PollBroadcaster, 404);
        $data = $request->validate([
            'page' => ['required', 'string', 'regex:/^[a-z0-9-]{8,40}$/'], 'after' => ['nullable', 'integer', 'min:0'],
            'channels' => ['present', 'array', 'max:20'], 'channels.*' => ['string', 'max:100', 'regex:/^(private|presence)-[A-Za-z0-9.]+$/'],
            'sent' => ['nullable', 'array', 'max:60'], 'sent.*.channel' => ['required', 'string', 'max:100'], 'sent.*.event' => ['required', 'string', 'max:60'], 'sent.*.data' => ['present'],
        ]);
        abort_if(strlen($request->getContent()) > 300_000, 413);

        // As it came: the usual cleaning of input cuts line ends that calls need.
        $sent = json_decode($request->getContent(), true)['sent'] ?? [];

        return response()->json($live->answer($request, $data['page'], $data['after'] ?? null, $data['channels'], $sent));
    }
}

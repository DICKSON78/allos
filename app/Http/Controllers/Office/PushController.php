<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Services\PushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushController extends Controller
{
    public function key(PushService $push): JsonResponse
    {
        return response()->json(['key' => $push->keys()['publicKey']]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000', 'regex:'.PushSubscription::SERVICES],
            'keys.p256dh' => ['required', 'string', 'max:255', 'regex:/^[\w=-]+$/'],
            'keys.auth' => ['required', 'string', 'max:255', 'regex:/^[\w=-]+$/'],
        ]);
        // One device belongs to whoever signed in on it last.
        PushSubscription::updateOrCreate(['endpoint_hash' => hash('sha256', $data['endpoint'])], [
            'user_id' => $request->user()->id, 'endpoint' => $data['endpoint'], 'public_key' => $data['keys']['p256dh'], 'auth_token' => $data['keys']['auth'],
        ]);

        return response()->json(['ok' => true], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);
        PushSubscription::where(['user_id' => $request->user()->id, 'endpoint_hash' => hash('sha256', $data['endpoint'])])->delete();

        return response()->json(['ok' => true]);
    }
}

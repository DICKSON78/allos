<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Signature;
use Inertia\Inertia;
use Inertia\Response;

/** Anybody who holds a signed paper can check it with the code on it. */
class VerifyController extends Controller
{
    public function __invoke(string $code): Response
    {
        $s = Signature::with('signable')->where('code', $code)->first();

        return Inertia::render('site/verify', ['signature' => $s ? [
            ...$s->only('name', 'label', 'purpose', 'created_at'), 'code' => $s->code, 'genuine' => $s->genuine(), 'unchanged' => $s->unchanged(),
        ] : null]);
    }
}

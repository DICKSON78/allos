<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\SavedSignature;
use App\Models\Signature;
use App\Rules\SignatureRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The signature of whoever is signed in, and what they signed. */
class SignatureController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('office/approvals/signature', [
            'saved' => SavedSignature::find($user->id)?->only('strokes', 'updated_at'),
            // Signing in and out every morning would hide everything else.
            'signed' => Signature::where('user_id', $user->id)->whereNotIn('purpose', ['check_in', 'check_out'])->latest('id')->paginate(20)
                ->through(fn (Signature $s) => $s->only('id', 'label', 'purpose', 'method', 'code', 'created_at')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['signature' => ['required', new SignatureRule], 'password' => ['required', 'current_password']]);

        if (SignatureRule::method($request->input('signature')) !== 'drawn') {
            throw ValidationException::withMessages(['signature' => 'Draw your signature.']);
        }

        SavedSignature::updateOrCreate(['user_id' => $request->user()->id], ['strokes' => SignatureRule::strokes($request->input('signature'))]);

        return $this->done('Signature saved. Use it with your password.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        SavedSignature::whereKey($request->user()->id)->delete();

        return $this->done('Saved signature removed. What you signed before stays signed.');
    }
}

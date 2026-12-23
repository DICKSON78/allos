<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;

/** The same answer for every address, so nobody can ask which accounts exist. */
class ResetLinkResponse implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
{
    public function toResponse($request)
    {
        $text = 'If this address has an account, a link is on its way to it.';

        return $request->wantsJson() ? new JsonResponse(['message' => $text]) : back()->with('status', $text);
    }
}

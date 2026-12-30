<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\CampaignRecipient;
use App\Models\MailAddress;
use App\Services\CrmMailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Where the links in our mailings lead. */
class MailingController extends Controller
{
    /** Only looks. Mail programs open links by themselves to check them, so opening may not change anything. */
    public function show(Request $request, string $token): HttpResponse
    {
        $address = MailAddress::where('token', $token)->firstOrFail();

        return Inertia::render('site/unsubscribe', ['token' => $address->token, 'email' => $this->masked($address->email), 'out' => $address->out_at !== null])
            ->withViewData(['title' => 'Emails from us'])->toResponse($request)->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'private, no-store']);
    }

    public function out(Request $request, string $token, CrmMailService $mail): HttpResponse
    {
        $mail->out(MailAddress::where('token', $token)->firstOrFail()->email, 'link');

        return $request->hasHeader('X-Inertia') ? $this->done('You will not get these emails any more.') : response('Unsubscribed.');
    }

    public function again(string $token): RedirectResponse
    {
        $address = MailAddress::where('token', $token)->firstOrFail();
        abort_if($address->out_how === 'bounce', 422, 'This address does not accept our emails.');
        $address->update(['out_at' => null, 'out_how' => null]);

        return $this->done('You get our emails again.');
    }

    /** Only to addresses that were in the campaign, so nobody can use it to send people elsewhere. */
    public function open(string $token, int $link): RedirectResponse
    {
        $to = CampaignRecipient::with('campaign')->where('token', $token)->firstOrFail();
        $url = $to->campaign->links[$link] ?? abort(404);
        $to->update(['clicks' => DB::raw('clicks + 1'), 'clicked_at' => $to->clicked_at ?? now()]);

        return redirect()->away($url);
    }

    private function masked(string $email): string
    {
        [$name, $host] = explode('@', $email, 2);

        return mb_substr($name, 0, 2).'•••@'.$host;
    }
}

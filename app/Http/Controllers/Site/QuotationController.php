<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\QuotationController as OfficeQuotations;
use App\Models\Quotation;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Rules\SignatureRule;
use App\Services\SalesService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** What the client sees after opening the secret link of a quotation. */
class QuotationController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $quotation = $this->find($token);

        // Only the first visit from outside the office counts as read.
        if (! $request->user() && Quotation::whereKey($quotation->id)->whereNull('viewed_at')->update(['viewed_at' => now()])) {
            User::active()->find($quotation->created_by)?->notify(new OfficeNotification('Quotation opened by the client', "{$quotation->number}, {$quotation->to_name}", "/office/quotations/{$quotation->id}"));
        }

        return Inertia::render('site/quotation', [
            'quotation' => [
                ...$quotation->only('number', 'title', 'to_name', 'currency', 'subtotal', 'discount', 'discount_basis_points', 'tax', 'tax_basis_points', 'total', 'intro', 'terms', 'decided_name', 'decided_at'),
                'issued_on' => $quotation->issued_on->toDateString(), 'valid_until' => $quotation->valid_until->toDateString(),
                'items' => $quotation->items->map->only('id', 'description', 'quantity', 'unit_price'), 'status' => $quotation->displayStatus(),
            ],
            'token' => $token,
        ])->toResponse($request)->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'private, no-store']);
    }

    public function pdf(string $token): \Illuminate\Http\Response
    {
        $quotation = $this->find($token);

        return OfficeQuotations::pdfOf($quotation)->download("{$quotation->number}.pdf");
    }

    public function accept(Request $request, string $token, SalesService $sales): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'signature' => ['required', new SignatureRule((string) $request->input('name'))]]);
        $sales->decide($this->find($token), true, ['decided_name' => $data['name'], 'strokes' => SignatureRule::strokes($data['signature']), 'decided_ip' => $request->ip()]);

        return $this->done('Thank you. The quotation is accepted.');
    }

    public function decline(Request $request, string $token, SalesService $sales): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'note' => ['nullable', 'string', 'max:1000']]);
        $sales->decide($this->find($token), false, ['decided_name' => $data['name'], 'decision_note' => $data['note'] ?? null, 'decided_ip' => $request->ip()]);

        return $this->done('Thank you. We have received your answer.');
    }

    private function find(string $token): Quotation
    {
        return Quotation::with('items')->where('token', $token)->whereNotIn('status', ['draft', 'replaced'])->firstOrFail();
    }
}

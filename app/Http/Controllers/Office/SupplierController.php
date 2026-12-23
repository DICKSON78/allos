<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetMaintenance;
use App\Models\Bill;
use App\Models\Supplier;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Who the company buys from, and what it owes them. */
class SupplierController extends Controller
{
    public function index(): Response
    {
        $open = Bill::where('status', 'approved')->get()->groupBy('supplier_id');

        return Inertia::render('office/finance/suppliers', [
            'suppliers' => Supplier::withCount('bills', 'purchaseRequests')->orderBy('name')->get()->map(fn ($s) => [...$s->toArray(), 'owed' => $this->owed($open[$s->id] ?? collect())]),
        ]);
    }

    public function show(Supplier $supplier, OrderService $orders): Response
    {
        $bills = $supplier->bills()->latest('issued_on')->latest('id')->get();
        $approved = $bills->where('status', 'approved');

        return Inertia::render('office/finance/supplier', [
            'supplier' => $supplier, 'owed' => $this->owed($approved),
            'spent' => $approved->filter(fn ($b) => $b->issued_on->isCurrentYear())->groupBy('currency')->map(fn ($g, $c) => ['currency' => $c, 'amount' => (int) $g->sum('total')])->values(),
            'bills' => $bills->map(fn ($b) => [...$b->only('id', 'number', 'supplier_reference', 'currency', 'total'), 'issued_on' => $b->issued_on->toDateString(), 'due_on' => $b->due_on->toDateString(), 'balance' => $b->balance(), 'display_status' => $b->displayStatus()]),
            'purchases' => $supplier->purchaseRequests()->with('user:id,name')->latest('id')->limit(50)->get(['id', 'number', 'user_id', 'title', 'currency', 'total', 'status', 'created_at']),
            'orders' => $supplier->orders()->latest('id')->limit(50)->get(['id', 'number', 'currency', 'total', 'status', 'expected_on', 'created_at']), 'score' => $orders->scores(null, $supplier->id)->first(),
            'canDelete' => ! $this->used($supplier),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Supplier::create($this->validated($request));

        return $this->done('Supplier added.');
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($this->validated($request));

        return $this->done('Supplier updated.');
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        if ($this->used($supplier)) {
            throw ValidationException::withMessages(['supplier' => 'This supplier is used in bills, purchases or assets, so it has to stay. You can block it instead.']);
        }

        $supplier->delete();

        return $this->done('Supplier removed.', '/office/suppliers');
    }

    /** A blocked supplier gets no new orders. What the company owes is still paid. */
    public function block(Request $request, Supplier $supplier): RedirectResponse
    {
        if ($supplier->blocked_at) {
            $supplier->update(['blocked_at' => null, 'blocked_reason' => null]);

            return $this->done('The supplier can be used again.');
        }

        $supplier->update(['blocked_at' => now(), 'blocked_reason' => $request->validate(['reason' => ['required', 'string', 'max:255']])['reason']]);

        return $this->done('Supplier blocked.');
    }

    private function used(Supplier $supplier): bool
    {
        return $supplier->bills()->exists() || $supplier->purchaseRequests()->exists() || $supplier->orders()->exists() || $supplier->quotes()->exists() || Asset::where('supplier_id', $supplier->id)->exists() || AssetMaintenance::where('supplier_id', $supplier->id)->exists();
    }

    /** @return list<array{currency: string, amount: int}> */
    private function owed($bills): array
    {
        return $bills->groupBy('currency')->map(fn ($g, $c) => ['currency' => $c, 'amount' => (int) $g->sum(fn ($b) => $b->balance())])->filter(fn ($o) => $o['amount'] > 0)->values()->all();
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'], 'contact_person' => ['nullable', 'string', 'max:255'], 'email' => ['nullable', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'], 'tax_id' => ['nullable', 'string', 'max:60'], 'payment_details' => ['nullable', 'string', 'max:1000'], 'payment_days' => ['nullable', 'integer', 'between:0,365'], 'notes' => ['nullable', 'string', 'max:3000'],
        ]);
    }
}

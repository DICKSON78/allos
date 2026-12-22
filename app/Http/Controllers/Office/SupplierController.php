<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetMaintenance;
use App\Models\Bill;
use App\Models\Supplier;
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

    public function show(Supplier $supplier): Response
    {
        $bills = $supplier->bills()->latest('issued_on')->latest('id')->get();
        $approved = $bills->where('status', 'approved');

        return Inertia::render('office/finance/supplier', [
            'supplier' => $supplier, 'owed' => $this->owed($approved),
            'spent' => $approved->filter(fn ($b) => $b->issued_on->isCurrentYear())->groupBy('currency')->map(fn ($g, $c) => ['currency' => $c, 'amount' => (int) $g->sum('total')])->values(),
            'bills' => $bills->map(fn ($b) => [...$b->only('id', 'number', 'supplier_reference', 'currency', 'total'), 'issued_on' => $b->issued_on->toDateString(), 'due_on' => $b->due_on->toDateString(), 'balance' => $b->balance(), 'display_status' => $b->displayStatus()]),
            'purchases' => $supplier->purchaseRequests()->with('user:id,name')->latest('id')->limit(50)->get(['id', 'user_id', 'title', 'currency', 'total', 'status', 'created_at']),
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
            throw ValidationException::withMessages(['supplier' => 'This supplier is used in bills, purchases or assets, so it has to stay.']);
        }

        $supplier->delete();

        return $this->done('Supplier removed.', '/office/suppliers');
    }

    private function used(Supplier $supplier): bool
    {
        return $supplier->bills()->exists() || $supplier->purchaseRequests()->exists() || Asset::where('supplier_id', $supplier->id)->exists() || AssetMaintenance::where('supplier_id', $supplier->id)->exists();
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
            'address' => ['nullable', 'string', 'max:255'], 'tax_id' => ['nullable', 'string', 'max:60'], 'payment_details' => ['nullable', 'string', 'max:1000'], 'notes' => ['nullable', 'string', 'max:3000'],
        ]);
    }
}

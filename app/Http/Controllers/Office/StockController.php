<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\StockItem;
use App\Models\User;
use App\Notifications\OfficeNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StockController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('office/assets/stock', [
            'items' => StockItem::with(['location:id,name', 'movements' => fn ($q) => $q->with('user:id,name', 'recorder:id,name')->latest('id')->limit(50)])->orderBy('name')->get(),
            'locations' => Location::orderBy('name')->get(['id', 'name']), 'users' => User::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        StockItem::create($this->validated($request));

        return $this->done('Item added. Record what is there with "Received".');
    }

    public function update(Request $request, StockItem $item): RedirectResponse
    {
        $item->update($this->validated($request, $item));

        return $this->done('Item updated.');
    }

    public function destroy(StockItem $item): RedirectResponse
    {
        if ($item->quantity > 0) {
            throw ValidationException::withMessages(['item' => 'There is still stock of this item.']);
        }

        $item->delete();

        return $this->done('Item removed.');
    }

    /** The quantity only changes here, so the list of movements always explains it. */
    public function move(Request $request, StockItem $item): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(['received', 'given', 'counted'])], 'quantity' => ['required', 'integer', 'between:0,1000000', Rule::when($request->input('kind') !== 'counted', ['min:1'])],
            'user_id' => ['nullable', 'required_if:kind,given', $this->activeUser()], 'note' => ['nullable', 'string', 'max:255'],
        ]);
        $quantity = (int) $data['quantity'];

        $low = DB::transaction(function () use ($item, $data, $quantity, $request) {
            $locked = StockItem::lockForUpdate()->findOrFail($item->id);
            $balance = match ($data['kind']) {
                'received' => $locked->quantity + $quantity, 'given' => $locked->quantity - $quantity, 'counted' => $quantity
            };

            if ($balance < 0) {
                throw ValidationException::withMessages(['quantity' => "Only {$locked->quantity} left."]);
            }

            $locked->movements()->create(['kind' => $data['kind'], 'change' => $balance - $locked->quantity, 'balance' => $balance, 'user_id' => $data['kind'] === 'given' ? $data['user_id'] : null, 'recorded_by' => $request->user()->id, 'note' => $data['note'] ?? null]);
            $was = $locked->quantity;
            $locked->update(['quantity' => $balance]);

            return $was > $locked->minimum && $balance <= $locked->minimum;
        });

        if ($low) {
            Notification::send(User::active()->permission('assets.manage')->get(), new OfficeNotification('Stock is low', $item->name, '/office/stock'));
        }

        return $this->done('Stock updated.');
    }

    private function validated(Request $request, ?StockItem $item = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('stock_items')->ignore($item)], 'unit' => ['required', 'string', 'max:30'], 'location_id' => ['nullable', 'exists:locations,id'],
            'minimum' => ['required', 'integer', 'between:0,1000000'], 'unit_cost' => ['nullable'],
        ]);
        $data['unit_cost'] = $this->money(($data['unit_cost'] ?? null) ?: 0, 'TZS', 'unit_cost', allowZero: true);

        return $data;
    }
}

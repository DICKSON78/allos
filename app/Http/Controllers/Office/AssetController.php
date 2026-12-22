<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\User;
use App\Notifications\OfficeNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AssetController extends Controller
{
    public function index(Request $request): Response
    {
        $manage = $request->user()->can('assets.manage');

        return Inertia::render('office/assets', [
            'assets' => Asset::with('currentAssignment.user:id,name')
                ->when($manage, fn ($q) => $q->with(['assignments' => fn ($a) => $a->with('user:id,name')->latest('id')]))
                ->when(! $manage, fn ($q) => $q->whereHas('currentAssignment', fn ($a) => $a->where('user_id', $request->user()->id)))
                ->orderBy('tag')->get(),
            'users' => User::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Asset::create([...$this->validated($request), 'status' => 'available']);

        return $this->done('Asset added.');
    }

    public function update(Request $request, Asset $asset): RedirectResponse
    {
        $asset->update($this->validated($request, $asset));

        return $this->done('Asset updated.');
    }

    /** Only for assets entered by mistake. One that has been used is retired, so its history stays. */
    public function destroy(Asset $asset): RedirectResponse
    {
        abort_if($asset->assignments()->exists(), 422, 'This asset has a history. Retire it instead.');
        $asset->delete();

        return $this->done('Asset deleted.');
    }

    public function assign(Request $request, Asset $asset): RedirectResponse
    {
        $data = $request->validate(['user_id' => ['required', $this->activeUser()], 'note' => ['nullable', 'string', 'max:255']]);

        DB::transaction(function () use ($asset, $data) {
            abort_unless(Asset::lockForUpdate()->find($asset->id)->status === 'available', 422, 'This asset is not available.');
            $asset->assignments()->create([...$data, 'assigned_at' => now()]);
            $asset->update(['status' => 'assigned']);
        });
        User::find($data['user_id'])->notify(new OfficeNotification('Asset assigned to you', "{$asset->tag} {$asset->name}", '/office/assets'));

        return $this->done('Asset assigned.');
    }

    public function giveBack(Asset $asset): RedirectResponse
    {
        DB::transaction(function () use ($asset) {
            $asset->assignments()->whereNull('returned_at')->update(['returned_at' => now()]);
            $asset->update(['status' => 'available']);
        });

        return $this->done('Asset returned.');
    }

    public function status(Request $request, Asset $asset): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(['available', 'repair', 'retired'])]])['status'];
        abort_if($asset->status === 'assigned', 422, 'Return the asset first.');
        $asset->update(['status' => $status]);

        return $this->done('Asset updated.');
    }

    private function validated(Request $request, ?Asset $asset = null): array
    {
        return $request->validate([
            'tag' => ['required', 'string', 'max:40', Rule::unique('assets')->ignore($asset)], 'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:60'], 'serial_number' => ['nullable', 'string', 'max:255'], 'purchased_on' => ['nullable', 'date'],
        ]);
    }
}

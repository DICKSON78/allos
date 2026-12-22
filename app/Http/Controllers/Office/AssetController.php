<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetCategory;
use App\Models\AssetMaintenance;
use App\Models\AssetRequest;
use App\Models\Attachment;
use App\Models\Location;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Rules\SignatureRule;
use App\Support\Csv;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The register, and who has what. */
class AssetController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        if (! $user->can('assets.manage')) {
            return $this->mine($request);
        }

        $filter = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::in(['available', 'assigned', 'repair', 'lost', 'disposed'])], 'category' => ['nullable', 'integer']]);
        $all = Asset::with('category')->get();
        $kept = $all->where('status', '!=', 'disposed');

        return Inertia::render('office/assets/index', [
            'assets' => Asset::with('category:id,name,life_months', 'location:id,name', 'currentAssignment.user:id,name')
                ->when($filter['status'] ?? null, fn ($q, $s) => $q->where('status', $s), fn ($q) => $q->kept())
                ->when($filter['category'] ?? null, fn ($q, $c) => $q->where('asset_category_id', $c))
                ->when($filter['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->whereLike('tag', "%{$s}%")->orWhereLike('name', "%{$s}%")->orWhereLike('serial_number', "%{$s}%")->orWhereHas('currentAssignment.user', fn ($q) => $q->whereLike('name', "%{$s}%"))))
                ->orderBy('tag')->paginate(50)->withQueryString()->through(fn (Asset $a) => [...$a->toArray(), 'book_value' => $a->bookValue()]),
            'filter' => $filter,
            'counts' => $all->countBy('status'),
            'cost' => $kept->sum('cost'), 'bookValue' => $kept->sum(fn (Asset $a) => $a->bookValue()),
            ...$this->options(),
        ]);
    }

    /** What the signed-in person has, and what still waits for their signature. */
    public function mine(Request $request): Response
    {
        return Inertia::render('office/assets/mine', [
            'assignments' => AssetAssignment::with('asset.category:id,name', 'signatures')->where('user_id', $request->user()->id)->orderByRaw('returned_at is not null')->latest('id')->get(),
        ]);
    }

    public function show(Request $request, Asset $asset): Response
    {
        $asset->load('category', 'location:id,name', 'supplier:id,name', 'currentAssignment.user:id,name', 'attachments.user:id,name', 'activities.user:id,name',
            'assignments.user:id,name', 'assignments.signatures', 'maintenances.reporter:id,name', 'maintenances.supplier:id,name');

        return Inertia::render('office/assets/show', [
            'asset' => [...$asset->toArray(), 'book_value' => $asset->bookValue(), 'maintenance_cost' => $asset->maintenances->sum('cost')],
            'requests' => AssetRequest::with('user:id,name')->where('status', 'approved')->where('asset_category_id', $asset->asset_category_id)->get(['id', 'user_id', 'reason']),
            'users' => User::options(), ...$this->options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $asset = Asset::create([...$this->validated($request), 'status' => 'available']);
        $asset->record('added the asset');

        return $this->done('Asset added.', "/office/assets/{$asset->id}");
    }

    public function update(Request $request, Asset $asset): RedirectResponse
    {
        $asset->update($this->validated($request, $asset));

        if ($changed = array_diff(array_keys($asset->getChanges()), ['updated_at'])) {
            $asset->record('changed '.implode(', ', array_map(fn ($c) => str_replace(['_id', '_'], ['', ' '], $c), $changed)));
        }

        return $this->done('Asset updated.');
    }

    /** Only for assets entered by mistake. One that has been used is disposed of, so its history stays. */
    public function destroy(Asset $asset): RedirectResponse
    {
        if ($asset->assignments()->exists() || $asset->maintenances()->exists()) {
            throw ValidationException::withMessages(['asset' => 'This asset has a history. Dispose of it instead.']);
        }

        DB::transaction(function () use ($asset) {
            AttachmentController::purge($asset);
            $asset->activities()->delete();
            $asset->delete();
        });

        return $this->done('Asset deleted.', '/office/assets');
    }

    public function assign(Request $request, Asset $asset): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', $this->activeUser()], 'note' => ['nullable', 'string', 'max:255'], 'due_back_on' => ['nullable', 'date', 'after_or_equal:today'],
            'asset_request_id' => ['nullable', 'integer'],
        ]);
        $user = User::find($data['user_id']);

        DB::transaction(function () use ($asset, $data, $user) {
            $locked = Asset::lockForUpdate()->find($asset->id);
            abort_unless($locked->status === 'available', 422, 'This asset is not available.');
            $asset->assignments()->create([...collect($data)->except('asset_request_id'), 'condition_out' => $locked->condition, 'assigned_at' => now()]);
            $asset->update(['status' => 'assigned']);
            AssetRequest::whereKey($data['asset_request_id'] ?? 0)->where('user_id', $user->id)->where('status', 'approved')->update(['status' => 'fulfilled', 'asset_id' => $asset->id]);
            $asset->record("gave it to {$user->name}");
        });
        $user->notify(new OfficeNotification('Please sign for equipment', "{$asset->tag} {$asset->name}", '/office/my-equipment', mail: true));

        return $this->done('Asset assigned. The employee has been asked to sign.');
    }

    /** The receiver confirms that they really got it. */
    public function accept(Request $request, AssetAssignment $assignment): RedirectResponse
    {
        abort_unless($assignment->user_id === $request->user()->id, 403);
        $request->validate(['signature' => ['required', 'string', new SignatureRule]]);

        DB::transaction(function () use ($request, $assignment) {
            abort_unless(AssetAssignment::whereKey($assignment->id)->whereNull('accepted_at')->whereNull('returned_at')->update(['accepted_at' => now()]), 422, 'This has been signed already.');
            $assignment->sign($request, 'received');
            $assignment->asset->record('signed for it');
        });

        return $this->done('Signed. The equipment is in your care now.');
    }

    public function giveBack(Request $request, Asset $asset): RedirectResponse
    {
        $data = $request->validate([
            'condition' => ['required', Rule::in(Asset::CONDITIONS)], 'location_id' => ['nullable', 'exists:locations,id'],
            'return_note' => ['nullable', 'string', 'max:255'], 'signature' => ['required', 'string', new SignatureRule],
        ]);

        DB::transaction(function () use ($request, $asset, $data) {
            $assignment = $asset->assignments()->whereNull('returned_at')->lockForUpdate()->first();
            abort_unless($assignment, 422, 'Nobody has this asset.');
            $assignment->update(['returned_at' => now(), 'condition_in' => $data['condition'], 'return_note' => $data['return_note'] ?? null]);
            $assignment->sign($request, 'returned');
            $asset->update(['condition' => $data['condition'], 'location_id' => $data['location_id'] ?? $asset->location_id]);
            $asset->refreshStatus();
            $asset->record('took it back');
        });

        return $this->done('Asset returned.');
    }

    public function lost(Asset $asset): RedirectResponse
    {
        abort_if(in_array($asset->status, ['lost', 'disposed'], true), 422, 'This change is not allowed.');
        $asset->update(['status' => 'lost']);
        $asset->record('reported it lost');

        return $this->done('Marked as lost.');
    }

    public function found(Asset $asset): RedirectResponse
    {
        abort_unless($asset->status === 'lost', 422, 'This change is not allowed.');
        $asset->update(['status' => 'available']);
        $asset->refreshStatus();
        $asset->record('found it again');

        return $this->done('Marked as found.');
    }

    public function dispose(Request $request, Asset $asset): RedirectResponse
    {
        $data = $request->validate([
            'disposed_on' => ['required', 'date', 'before_or_equal:today'], 'disposal_method' => ['required', Rule::in(Asset::DISPOSALS)],
            'disposal_amount' => ['nullable'], 'disposal_note' => ['nullable', 'string', 'max:255'],
        ]);
        $data['disposal_amount'] = $this->money(($data['disposal_amount'] ?? null) ?: 0, 'TZS', 'disposal_amount', allowZero: true);

        if ($asset->status === 'disposed' || ($asset->status !== 'lost' && $asset->assignments()->whereNull('returned_at')->exists())) {
            throw ValidationException::withMessages(['disposed_on' => 'Take the asset back first.']);
        }

        DB::transaction(function () use ($asset, $data) {
            // Somebody may still have been responsible for a lost asset.
            $asset->assignments()->whereNull('returned_at')->update(['returned_at' => now(), 'return_note' => $data['disposal_method']]);
            $asset->maintenances()->whereNotIn('status', ['done', 'cancelled'])->update(['status' => 'cancelled']);
            $asset->update([...$data, 'status' => 'disposed']);
            $asset->record("disposed of it: {$data['disposal_method']}");
        });

        return $this->done('Asset disposed of. It stays in the register for the records.');
    }

    public function attach(Request $request, Asset $asset): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:'.config('office.max_upload_kb')]]);
        $asset->attach($request->file('file'), $request->user()->id);

        return $this->done('File added.');
    }

    public function detach(Asset $asset, Attachment $attachment): RedirectResponse
    {
        abort_unless($attachment->attachable_type === Asset::class && (int) $attachment->attachable_id === $asset->id, 404);
        AttachmentController::remove($attachment);

        return $this->done('File removed.');
    }

    /** Stickers with a QR code that opens the asset. */
    public function labels(Request $request): \Illuminate\Http\Response
    {
        $ids = $request->validate(['asset' => ['nullable', 'integer']]);
        $writer = new Writer(new ImageRenderer(new RendererStyle(120, 0), new SvgImageBackEnd));
        $assets = Asset::kept()->when($ids['asset'] ?? null, fn ($q, $id) => $q->whereKey($id))->orderBy('tag')->get()
            ->map(fn (Asset $a) => ['tag' => $a->tag, 'name' => $a->name, 'qr' => 'data:image/svg+xml;base64,'.base64_encode($writer->writeString(url("/office/assets/{$a->id}")))]);

        return Pdf::loadView('pdf.asset-labels', ['assets' => $assets, 'company' => Setting::company()])->download('asset-labels.pdf');
    }

    public function export(): StreamedResponse
    {
        return Csv::download('assets-'.today()->toDateString(), ['Tag', 'Name', 'Model', 'Category', 'Serial number', 'Status', 'Condition', 'With', 'Location', 'Purchased', 'Cost', 'Book value', 'Disposed', 'Disposal', 'Received (TZS)'],
            Asset::with('category', 'location', 'currentAssignment.user')->orderBy('tag')->get()->map(fn (Asset $a) => [
                $a->tag, $a->name, $a->model, $a->category?->name, $a->serial_number, $a->status, $a->condition, $a->currentAssignment?->user->name, $a->location?->name, $a->purchased_on?->toDateString(),
                $a->cost, $a->bookValue(), $a->disposed_on?->toDateString(), $a->disposal_method, $a->disposal_amount]));
    }

    private function options(): array
    {
        return [
            'categories' => AssetCategory::orderBy('name')->get(['id', 'name']), 'locations' => Location::orderBy('name')->get(['id', 'name']), 'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'conditions' => Asset::CONDITIONS, 'disposals' => Asset::DISPOSALS, 'kinds' => AssetMaintenance::KINDS, 'nextTag' => $this->nextTag(),
        ];
    }

    /** AL-0007 after AL-0006. People can still type their own. */
    private function nextTag(): string
    {
        $last = Asset::where('tag', 'like', 'AL-%')->pluck('tag')->map(fn ($t) => (int) substr($t, 3))->max();

        return sprintf('AL-%04d', $last + 1);
    }

    private function validated(Request $request, ?Asset $asset = null): array
    {
        $data = $request->validate([
            'tag' => ['required', 'string', 'max:40', Rule::unique('assets')->ignore($asset)], 'name' => ['required', 'string', 'max:255'], 'model' => ['nullable', 'string', 'max:255'],
            'asset_category_id' => ['required', 'exists:asset_categories,id'], 'location_id' => ['nullable', 'exists:locations,id'], 'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'serial_number' => ['nullable', 'string', 'max:255'], 'purchased_on' => ['nullable', 'date'], 'warranty_until' => ['nullable', 'date'],
            'cost' => ['nullable'], 'residual_value' => ['nullable'], 'condition' => ['required', Rule::in(Asset::CONDITIONS)], 'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        foreach (['cost', 'residual_value'] as $key) {
            $data[$key] = $this->money(($data[$key] ?? null) ?: 0, 'TZS', $key, allowZero: true);
        }

        if ($data['residual_value'] > $data['cost']) {
            throw ValidationException::withMessages(['residual_value' => 'This is more than the price.']);
        }

        return $data;
    }
}

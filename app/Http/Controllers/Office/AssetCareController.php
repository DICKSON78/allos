<?php

namespace App\Http\Controllers\Office;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetAudit;
use App\Models\AssetAuditItem;
use App\Models\AssetCategory;
use App\Models\AssetMaintenance;
use App\Models\AssetRequest;
use App\Models\Location;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\OfficeNotification;
use App\Services\ApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Requests, maintenance, audits, categories and locations. */
class AssetCareController extends Controller
{
    public function __construct(private ApprovalService $approvals) {}

    public function requests(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('office/assets/requests', [
            'requests' => AssetRequest::with('user:id,name', 'category:id,name', 'asset:id,tag,name', 'approvals.decider:id,name')->when(! $user->can('assets.manage'), fn ($q) => $q->where('user_id', $user->id))
                ->orderByRaw("status = 'pending' desc")->latest('id')->paginate(30),
            'categories' => AssetCategory::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function storeRequest(Request $request): RedirectResponse
    {
        $item = AssetRequest::create([...$this->request($request), 'user_id' => $request->user()->id, 'status' => 'pending']);
        $this->approvals->submitted($item->load('user'));

        return $this->done('Request sent.');
    }

    public function updateRequest(Request $request, AssetRequest $item): RedirectResponse
    {
        abort_unless($item->user_id === $request->user()->id, 403);
        abort_unless($item->status === 'pending', 422, 'Only waiting requests can be changed.');
        $item->update($this->request($request));

        return $this->done('Request updated.');
    }

    public function decideRequest(Request $request, AssetRequest $item): RedirectResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $this->approvals->decide($item->load('user'), $request->user(), (bool) $data['approve'], $data['comment'] ?? null);

        return $this->done('Decision saved.');
    }

    public function cancelRequest(Request $request, AssetRequest $item): RedirectResponse
    {
        $this->approvals->cancel($item, $request->user());

        return $this->done('Request cancelled.');
    }

    public function maintenance(): Response
    {
        return Inertia::render('office/assets/maintenance', [
            'jobs' => AssetMaintenance::with('asset:id,tag,name', 'reporter:id,name', 'supplier:id,name')->orderByRaw("status in ('done', 'cancelled')")->orderByRaw('planned_on is null')->orderBy('planned_on')->latest('id')->paginate(30),
            'assets' => Asset::kept()->orderBy('tag')->get(['id', 'tag', 'name'])->map(fn ($a) => ['id' => $a->id, 'name' => "{$a->tag} {$a->name}"]),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']), 'kinds' => AssetMaintenance::KINDS,
        ]);
    }

    /** Whoever has the asset can report a problem. Planning work needs assets.manage. */
    public function report(Request $request, Asset $asset): RedirectResponse
    {
        abort_unless($asset->assignments()->where('user_id', $request->user()->id)->whereNull('returned_at')->exists(), 403);
        $data = $request->validate(['description' => ['required', 'string', 'max:255']]);
        $asset->maintenances()->create([...$data, 'kind' => 'repair', 'status' => 'reported', 'reported_by' => $request->user()->id]);
        Notification::send(User::active()->permission('assets.manage')->whereKeyNot($request->user()->id)->get(), new OfficeNotification(
            'Problem with equipment', "{$asset->tag} {$asset->name}: {$data['description']}", '/office/asset-maintenance'));

        return $this->done('Reported. Somebody will contact you.');
    }

    public function storeMaintenance(Request $request): RedirectResponse
    {
        $data = $this->job($request, ['asset_id' => ['required', Rule::exists('assets', 'id')->whereNot('status', 'disposed')]]);
        $job = AssetMaintenance::create([...$data, 'reported_by' => $request->user()->id]);
        $this->afterJob($job);

        return $this->done('Maintenance saved.');
    }

    public function updateMaintenance(Request $request, AssetMaintenance $job): RedirectResponse
    {
        abort_if($job->asset->status === 'disposed', 422, 'This asset is disposed of.');
        $job->update($this->job($request));
        $this->afterJob($job);

        return $this->done('Maintenance saved.');
    }

    public function destroyMaintenance(AssetMaintenance $job): RedirectResponse
    {
        $job->delete();
        $job->asset->refreshStatus();

        return $this->done('Maintenance removed.');
    }

    public function audits(): Response
    {
        return Inertia::render('office/assets/audits', [
            'audits' => AssetAudit::with('location:id,name', 'starter:id,name')->withCount(['items', 'items as checked_count' => fn ($q) => $q->whereNotNull('result'), 'items as missing_count' => fn ($q) => $q->where('result', 'missing')])->latest('id')->paginate(30),
            'locations' => Location::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function startAudit(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'location_id' => ['nullable', 'exists:locations,id']]);
        $ids = Asset::kept()->when($data['location_id'] ?? null, fn ($q, $id) => $q->where('location_id', $id))->pluck('id');

        if ($ids->isEmpty()) {
            throw ValidationException::withMessages(['location_id' => 'There are no assets to check here.']);
        }

        $audit = DB::transaction(function () use ($data, $ids, $request) {
            $audit = AssetAudit::create([...$data, 'started_by' => $request->user()->id]);
            $audit->items()->createMany($ids->map(fn ($id) => ['asset_id' => $id]));

            return $audit;
        });

        return $this->done('Audit started.', "/office/asset-audits/{$audit->id}");
    }

    public function audit(AssetAudit $audit): Response
    {
        return Inertia::render('office/assets/audit', ['audit' => $audit->load('location:id,name', 'starter:id,name', 'items.asset:id,tag,name,status,location_id', 'items.asset.location:id,name', 'items.asset.currentAssignment.user:id,name', 'items.checker:id,name')]);
    }

    public function check(Request $request, AssetAudit $audit, AssetAuditItem $item): RedirectResponse
    {
        abort_unless($item->asset_audit_id === $audit->id, 404);
        abort_if($audit->closed_at, 422, 'This audit is closed.');
        $data = $request->validate(['result' => ['required', Rule::in(['found', 'damaged', 'missing'])], 'note' => ['nullable', 'string', 'max:255']]);
        $item->update([...$data, 'checked_by' => $request->user()->id, 'checked_at' => now()]);

        return $this->done('Checked.');
    }

    /** Missing things become lost and damaged ones are reported for repair. */
    public function closeAudit(Request $request, AssetAudit $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $audit) {
            abort_unless(AssetAudit::whereKey($audit->id)->whereNull('closed_at')->update(['closed_at' => now()]), 422, 'This audit is closed.');

            if ($audit->items()->whereNull('result')->exists()) {
                throw ValidationException::withMessages(['audit' => 'Check every asset first.']);
            }

            foreach ($audit->items()->with('asset')->get() as $item) {
                $asset = $item->asset;

                if ($asset->status === 'disposed') {
                    continue;
                }

                if ($item->result === 'missing' && $asset->status !== 'lost') {
                    $asset->update(['status' => 'lost']);
                    $asset->record("not found in the audit {$audit->name}");
                } elseif ($item->result !== 'missing' && $asset->status === 'lost') {
                    $asset->update(['status' => 'available']);
                    $asset->refreshStatus();
                    $asset->record("found again in the audit {$audit->name}");
                }

                if ($item->result === 'damaged') {
                    $asset->update(['condition' => 'broken']);
                    $asset->maintenances()->create(['kind' => 'repair', 'status' => 'reported', 'reported_by' => $request->user()->id, 'description' => $item->note ?: "Damaged, seen in the audit {$audit->name}"]);
                }
            }
        });

        return $this->done('Audit closed. Missing assets are marked as lost.');
    }

    public function destroyAudit(AssetAudit $audit): RedirectResponse
    {
        abort_if($audit->closed_at, 422, 'A closed audit stays in the records.');
        $audit->delete();

        return $this->done('Audit deleted.', '/office/asset-audits');
    }

    public function setup(): Response
    {
        return Inertia::render('office/assets/setup', [
            'categories' => AssetCategory::withCount('assets')->orderBy('name')->get(),
            'locations' => Location::withCount('assets')->orderBy('name')->get(),
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        AssetCategory::create($this->category($request));

        return $this->done('Category added.');
    }

    public function updateCategory(Request $request, AssetCategory $category): RedirectResponse
    {
        $category->update($this->category($request, $category));

        return $this->done('Category updated.');
    }

    public function destroyCategory(AssetCategory $category): RedirectResponse
    {
        if ($category->assets()->exists() || AssetRequest::where('asset_category_id', $category->id)->exists()) {
            throw ValidationException::withMessages(['category' => 'This category is in use.']);
        }

        $category->delete();

        return $this->done('Category removed.');
    }

    public function storeLocation(Request $request): RedirectResponse
    {
        Location::create($this->location($request));

        return $this->done('Location added.');
    }

    public function updateLocation(Request $request, Location $location): RedirectResponse
    {
        $location->update($this->location($request, $location));

        return $this->done('Location updated.');
    }

    public function destroyLocation(Location $location): RedirectResponse
    {
        $location->delete();

        return $this->done('Location removed.');
    }

    private function afterJob(AssetMaintenance $job): void
    {
        $job->load('asset');
        $job->asset->refreshStatus();
        $job->asset->record("{$job->kind}: ".str_replace('_', ' ', $job->status));
    }

    private function job(Request $request, array $extra = []): array
    {
        $data = $request->validate([
            ...$extra, 'kind' => ['required', Rule::in(AssetMaintenance::KINDS)], 'description' => ['required', 'string', 'max:255'], 'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'status' => ['required', Rule::in(AssetMaintenance::STATUSES)], 'planned_on' => ['nullable', 'date'], 'completed_on' => ['nullable', 'required_if:status,done', 'date', 'before_or_equal:today'],
            'cost' => ['nullable'], 'result' => ['nullable', 'string', 'max:255'],
        ]);
        $data['cost'] = $this->money(($data['cost'] ?? null) ?: 0, 'TZS', 'cost', allowZero: true);

        return $data;
    }

    private function request(Request $request): array
    {
        return $request->validate(['asset_category_id' => ['required', 'exists:asset_categories,id'], 'reason' => ['required', 'string', 'max:255'], 'needed_on' => ['nullable', 'date', 'after_or_equal:today']]);
    }

    private function category(Request $request, ?AssetCategory $category = null): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('asset_categories')->ignore($category)], 'life_months' => ['nullable', 'integer', 'between:1,600']]);
    }

    private function location(Request $request, ?Location $location = null): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('locations')->ignore($location)], 'note' => ['nullable', 'string', 'max:255']]);
    }
}

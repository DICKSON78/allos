<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetAudit;
use App\Models\AssetCategory;
use App\Models\AssetMaintenance;
use App\Models\AssetRequest;
use App\Models\StockItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AssetTest extends TestCase
{
    use RefreshDatabase;

    private function asset(string $tag = 'AL-0001', array $data = []): Asset
    {
        $category = AssetCategory::firstOrCreate(['name' => 'Computers'], ['life_months' => 48]);
        $this->post('/office/assets', ['tag' => $tag, 'name' => 'Laptop', 'asset_category_id' => $category->id, 'condition' => 'good', ...$data])->assertSessionHasNoErrors()->assertRedirect();

        return Asset::firstWhere('tag', $tag);
    }

    public function test_request_handover_and_return_are_signed(): void
    {
        [$hr, $staff, $other] = [$this->person('HR'), $this->person(), $this->person()];
        $asset = $this->actingAs($hr)->asset();
        $this->actingAs($staff)->post('/office/asset-requests', ['asset_category_id' => $asset->asset_category_id, 'reason' => 'New here'])->assertSessionHasNoErrors();
        $request = AssetRequest::sole();
        $this->post("/office/asset-requests/{$request->id}/decide", ['approve' => true])->assertForbidden();
        $this->actingAs($hr)->post("/office/asset-requests/{$request->id}/decide", ['approve' => true])->assertSessionHasNoErrors();
        $this->post("/office/assets/{$asset->id}/assign", ['user_id' => $staff->id, 'asset_request_id' => $request->id])->assertSessionHasNoErrors();
        $this->post("/office/assets/{$asset->id}/assign", ['user_id' => $other->id])->assertStatus(422);
        $this->assertSame(['fulfilled', $asset->id], [$request->refresh()->status, $request->asset_id]);

        $assignment = AssetAssignment::sole();
        $this->actingAs($other)->post("/office/asset-assignments/{$assignment->id}/accept", ['signature' => self::SIGNATURE])->assertForbidden();
        $this->actingAs($staff)->get('/office/my-equipment')->assertInertia(fn ($p) => $p->count('assignments', 1));
        $this->post("/office/asset-assignments/{$assignment->id}/accept", ['signature' => ''])->assertSessionHasErrors('signature');
        $this->post("/office/asset-assignments/{$assignment->id}/accept", ['signature' => self::SIGNATURE])->assertSessionHasNoErrors();
        $this->post("/office/asset-assignments/{$assignment->id}/accept", ['signature' => self::SIGNATURE])->assertStatus(422);
        $this->get("/office/assets/{$asset->id}")->assertForbidden();

        $this->actingAs($hr)->post("/office/assets/{$asset->id}/dispose", ['disposed_on' => today()->toDateString(), 'disposal_method' => 'sold'])->assertSessionHasErrors('disposed_on');
        $this->post("/office/assets/{$asset->id}/return", ['condition' => 'fair', 'signature' => self::SIGNATURE])->assertSessionHasNoErrors();
        $this->assertSame(['available', 'fair'], [$asset->refresh()->status, $asset->condition]);
        $this->assertSame(['received', 'returned'], $assignment->signatures()->pluck('purpose')->all());
        $this->delete("/office/assets/{$asset->id}")->assertSessionHasErrors('asset');
        $this->get("/office/assets/{$asset->id}")->assertOk();
    }

    public function test_value_goes_down_and_disposal_closes_the_asset(): void
    {
        $this->travelTo('2026-12-15');
        $asset = $this->actingAs($this->person('Finance'))->asset('AL-0009', ['cost' => '4,800,000', 'residual_value' => '0', 'purchased_on' => '2025-12-15']);
        $this->assertSame(3600000, $asset->bookValue());
        $this->get('/office/assets')->assertInertia(fn ($p) => $p->where('bookValue', 3600000)->where('nextTag', 'AL-0010'));
        $this->post("/office/assets/{$asset->id}/dispose", ['disposed_on' => '2026-12-14', 'disposal_method' => 'sold', 'disposal_amount' => '1,000,000'])->assertSessionHasNoErrors();
        $this->assertSame([0, 'disposed', 1000000], [$asset->refresh()->bookValue(), $asset->status, $asset->disposal_amount]);
        $this->get('/office/assets')->assertInertia(fn ($p) => $p->count('assets.data', 0));
        $this->get('/office/assets?status=disposed')->assertInertia(fn ($p) => $p->count('assets.data', 1));
        $this->assertStringContainsString('AL-0009', $this->get('/office/assets/export')->streamedContent());
    }

    public function test_repairs_follow_the_asset_and_labels_are_printed(): void
    {
        Storage::fake('local');
        [$hr, $staff] = [$this->person('HR'), $this->person()];
        $asset = $this->actingAs($hr)->asset();
        $this->actingAs($staff)->post("/office/assets/{$asset->id}/report", ['description' => 'Screen'])->assertForbidden();
        $this->actingAs($hr)->post("/office/assets/{$asset->id}/assign", ['user_id' => $staff->id]);
        $this->actingAs($staff)->post("/office/assets/{$asset->id}/report", ['description' => 'Screen'])->assertSessionHasNoErrors();
        $job = AssetMaintenance::sole();
        $form = ['kind' => 'repair', 'description' => 'Screen', 'status' => 'in_progress'];
        $this->put("/office/asset-maintenance/{$job->id}", $form)->assertForbidden();
        $this->actingAs($hr)->put("/office/asset-maintenance/{$job->id}", $form)->assertSessionHasNoErrors();
        $this->assertSame('repair', $asset->refresh()->status);
        $this->put("/office/asset-maintenance/{$job->id}", [...$form, 'status' => 'done', 'completed_on' => today()->toDateString(), 'cost' => '150,000'])->assertSessionHasNoErrors();
        $this->assertSame(['assigned', 150000], [$asset->refresh()->status, $job->refresh()->cost]);

        $this->post("/office/assets/{$asset->id}/files", ['file' => UploadedFile::fake()->create('receipt.pdf', 5)])->assertSessionHasNoErrors();
        $file = $asset->attachments()->sole();
        $this->actingAs($staff)->get("/office/attachments/{$file->id}")->assertForbidden();
        $this->actingAs($hr)->get('/office/assets/labels')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->delete("/office/assets/{$asset->id}/files/{$file->id}")->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($file->path);
    }

    public function test_audit_marks_missing_and_damaged_assets(): void
    {
        $this->actingAs($this->person('HR'));
        [$a, $b, $c] = [$this->asset('A'), $this->asset('B'), $this->asset('C')];
        $this->post('/office/asset-audits', ['name' => 'December'])->assertSessionHasNoErrors();
        $audit = AssetAudit::with('items')->sole();
        $check = fn (Asset $asset, string $result) => $this->put("/office/asset-audits/{$audit->id}/items/".$audit->items->firstWhere('asset_id', $asset->id)->id, ['result' => $result])->assertSessionHasNoErrors();
        $check($a, 'found');
        $check($b, 'missing');
        $this->post("/office/asset-audits/{$audit->id}/close")->assertSessionHasErrors('audit');
        $this->assertNull($audit->refresh()->closed_at);
        $check($c, 'damaged');
        $this->post("/office/asset-audits/{$audit->id}/close")->assertSessionHasNoErrors();
        $this->assertSame(['available', 'lost', 'broken'], [$a->refresh()->status, $b->refresh()->status, $c->refresh()->condition]);
        $this->assertSame(1, $c->maintenances()->where('status', 'reported')->count());
        $this->post("/office/assets/{$b->id}/found")->assertSessionHasNoErrors();
        $this->assertSame('available', $b->refresh()->status);
        $this->get("/office/asset-audits/{$audit->id}")->assertOk();
        $this->delete("/office/asset-audits/{$audit->id}")->assertStatus(422);
    }

    public function test_stock_never_goes_below_zero_and_warns_when_low(): void
    {
        [$hr, $staff] = [$this->person('HR'), $this->person()];
        $this->actingAs($hr)->post('/office/stock', ['name' => 'Paper A4', 'unit' => 'ream', 'minimum' => 5, 'unit_cost' => '12,000'])->assertSessionHasNoErrors();
        $item = StockItem::sole();
        $move = fn (array $data) => $this->post("/office/stock/{$item->id}/move", $data);
        $move(['kind' => 'received', 'quantity' => 10])->assertSessionHasNoErrors();
        $move(['kind' => 'given', 'quantity' => 4])->assertSessionHasErrors('user_id');
        $move(['kind' => 'given', 'quantity' => 11, 'user_id' => $staff->id])->assertSessionHasErrors('quantity');
        $move(['kind' => 'given', 'quantity' => 6, 'user_id' => $staff->id])->assertSessionHasNoErrors();
        $this->assertSame(1, $hr->notifications()->where('data->title', 'Stock is low')->count());
        $move(['kind' => 'counted', 'quantity' => 3])->assertSessionHasNoErrors();
        $this->assertSame([3, [10, -6, -1]], [$item->refresh()->quantity, $item->movements()->orderBy('id')->pluck('change')->all()]);
        $this->delete("/office/stock/{$item->id}")->assertSessionHasErrors('item');
    }
}

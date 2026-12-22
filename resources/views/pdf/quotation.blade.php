@php($m = fn (int $v) => \App\Support\Money::format($v, $quotation->currency))
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>{{ $quotation->number }}</title>
<style>
body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#17233f} h1{color:#2c3892;font-size:24px;margin:0}
table{width:100%;border-collapse:collapse} .items th{background:#2c3892;color:#fff;text-align:left;padding:8px} .items td{padding:8px;border-bottom:1px solid #e2e8f0}
.r{text-align:right!important} .muted{color:#475569} .totals td{padding:4px 8px}
</style></head><body>
<table><tr>
<td><img src="{{ public_path('images/logo.png') }}" height="64"><p class="muted">{{ $company['name'] }}<br>{!! nl2br(e($company['address'])) !!}<br>{{ $company['email'] }} · {{ $company['phone'] }}@if($company['tin'])<br>TIN {{ $company['tin'] }}@endif @if($company['vrn'])<br>VRN {{ $company['vrn'] }}@endif</p></td>
<td class="r" style="vertical-align:top"><h1>QUOTATION</h1><p>{{ $quotation->number }}<br>Issued {{ $quotation->issued_on->format('j M Y') }}<br>Valid until {{ $quotation->valid_until->format('j M Y') }}</p>@if($quotation->status === 'accepted')<p><strong>ACCEPTED</strong></p>@endif</td>
</tr></table>
<p class="muted">Prepared for</p><p><strong>{{ $quotation->to_name }}</strong>@if($quotation->client?->address)<br>{{ $quotation->client->address }}@endif @if($quotation->to_email)<br>{{ $quotation->to_email }}@endif @if($quotation->client?->tax_id)<br>TIN {{ $quotation->client->tax_id }}@endif</p>
<p style="font-size:14px"><strong>{{ $quotation->title }}</strong></p>
@if($quotation->intro)<p>{!! nl2br(e($quotation->intro)) !!}</p>@endif
<table class="items"><tr><th>Description</th><th class="r">Qty</th><th class="r">Unit price</th><th class="r">Amount</th></tr>
@foreach($quotation->items as $i)<tr><td>{{ $i->description }}</td><td class="r">{{ $i->quantity }}</td><td class="r">{{ $m($i->unit_price) }}</td><td class="r">{{ $m($i->quantity * $i->unit_price) }}</td></tr>@endforeach
</table><br>
<table class="totals" style="width:50%;margin-left:50%"><tr><td>Subtotal</td><td class="r">{{ $m($quotation->subtotal) }}</td></tr>
@if($quotation->discount)<tr><td>Discount ({{ $quotation->discount_basis_points / 100 }}%)</td><td class="r">-{{ $m($quotation->discount) }}</td></tr>@endif
<tr><td>Tax ({{ $quotation->tax_basis_points / 100 }}%)</td><td class="r">{{ $m($quotation->tax) }}</td></tr><tr><td><strong>Total</strong></td><td class="r"><strong>{{ $m($quotation->total) }}</strong></td></tr></table>
@if($quotation->terms)<p><strong>Terms</strong><br>{!! nl2br(e($quotation->terms)) !!}</p>@endif
<br><table style="page-break-inside:avoid"><tr><td style="width:50%;vertical-align:bottom"><span class="muted">For {{ $company['name'] }}</span><br><br>{{ $quotation->creator?->name }}</td>
<td style="vertical-align:bottom"><span class="muted">For {{ $quotation->to_name }}</span><br>
@if($quotation->status === 'accepted')
@if($quotation->strokes)
<img src="{{ (new \App\Models\Signature(['strokes' => $quotation->strokes]))->svg() }}" width="150" height="50">
@endif
<br>{{ $quotation->decided_name }}, accepted {{ $quotation->decided_at->format('j M Y H:i') }}
@else
<br>Name, signature and date
@endif
</td></tr></table>
</body></html>

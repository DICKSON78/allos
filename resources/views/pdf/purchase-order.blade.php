@php($m = fn (int $v) => \App\Support\Money::format($v, $order->currency))
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>{{ $order->number }}</title>
<style>
@page{margin:34px 40px} body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#17233f} h1{color:#2c3892;font-size:20px;margin:0} h2{color:#2c3892;font-size:12px;margin:18px 0 6px}
table{width:100%;border-collapse:collapse} td{vertical-align:top} .items th{background:#2c3892;color:#fff;text-align:left;padding:7px} .items td{padding:7px;border-bottom:1px solid #e2e8f0}
.r{text-align:right!important} .muted{color:#475569} .totals td{padding:3px 7px}
</style></head><body>
<table><tr>
<td><img src="{{ public_path('images/logo.png') }}" height="54"><p class="muted">{{ $company['name'] }}<br>{!! nl2br(e($company['address'])) !!}<br>{{ $company['email'] }} · {{ $company['phone'] }}@if($company['tin'])<br>TIN {{ $company['tin'] }}@endif @if($company['vrn'])<br>VRN {{ $company['vrn'] }}@endif</p></td>
<td class="r"><h1>PURCHASE ORDER</h1><p><strong>{{ $order->number }}</strong>@if($order->revision)<br>Revision {{ $order->revision }}@endif<br>{{ ($order->sent_at ?? $order->created_at)->format('j M Y') }}</p>@if(! $order->sent_at || $order->status === 'cancelled')<p style="font-size:14px;color:#b91c1c"><strong>{{ $order->status === 'cancelled' ? 'CANCELLED' : 'NOT VALID YET' }}</strong></p>@endif</td>
</tr></table>
<table><tr><td width="50%"><p class="muted">Supplier</p><p><strong>{{ $order->supplier->name }}</strong>@if($order->supplier->contact_person)<br>{{ $order->supplier->contact_person }}@endif @if($order->supplier->address)<br>{{ $order->supplier->address }}@endif @if($order->supplier->phone || $order->supplier->email)<br>{{ implode(' · ', array_filter([$order->supplier->phone, $order->supplier->email])) }}@endif @if($order->supplier->tax_id)<br>TIN {{ $order->supplier->tax_id }}@endif</p></td><td><p class="muted">Deliver to</p><p>{{ $order->deliver_to ?: $company['name'] }}@if($order->expected_on)<br><strong>By {{ $order->expected_on->format('j M Y') }}</strong>@endif @if($order->supplier->payment_days !== null)<br>Payment {{ $order->supplier->payment_days }} days after the invoice @endif</p></td></tr></table>
<table class="items"><tr><th>#</th><th>Description</th><th class="r">Qty</th><th class="r">Unit price</th><th class="r">Amount</th></tr>
@foreach($order->items as $n => $i)<tr><td>{{ $n + 1 }}</td><td>{{ $i->description }}</td><td class="r">{{ number_format($i->quantity) }}</td><td class="r">{{ $m($i->unit_price) }}</td><td class="r">{{ $m($i->quantity * $i->unit_price) }}</td></tr>@endforeach
</table><br>
<table class="totals" style="width:50%;margin-left:50%"><tr><td>Subtotal</td><td class="r">{{ $m($order->subtotal) }}</td></tr>
@if($order->discount)<tr><td>Discount ({{ $order->discount_basis_points / 100 }}%)</td><td class="r">-{{ $m($order->discount) }}</td></tr>@endif
<tr><td>VAT ({{ $order->tax_basis_points / 100 }}%)</td><td class="r">{{ $m($order->tax) }}</td></tr><tr><td><strong>Total</strong></td><td class="r"><strong>{{ $m($order->total) }}</strong></td></tr></table>
@if($order->terms)<h2>Terms</h2><p>{!! nl2br(e($order->terms)) !!}</p>@endif
@if($steps->isNotEmpty() || $issued)<h2>Approved and signed</h2>
<table class="items" style="page-break-inside:avoid"><tr><th>As</th><th>Name</th><th>Signature</th><th>Check</th></tr>
@foreach($steps as $s)@php($signature = $s->approval?->signatures->first())<tr><td>{{ $s->name }}<br><span class="muted">{{ $s->approval?->created_at->format('j M Y H:i') }}</span></td><td><strong>{{ $s->approval?->decider->name }}</strong><br><span class="muted">{{ $s->approval?->decider->job_title }}</span></td><td>@if($signature?->strokes)<img src="{{ $signature->svg() }}" width="120" height="40">@elseif($signature)<em style="font-size:14px">{{ $signature->name }}</em>@endif</td><td>@include('pdf.seal', ['signature' => $signature])</td></tr>@endforeach
@if($issued)<tr><td>Ordered by<br><span class="muted">{{ $issued->created_at->format('j M Y H:i') }}</span></td><td><strong>{{ $issued->name }}</strong></td><td>@if($issued->strokes)<img src="{{ $issued->svg() }}" width="120" height="40">@else<em style="font-size:14px">{{ $issued->name }}</em>@endif</td><td>@include('pdf.seal', ['signature' => $issued])</td></tr>@endif
</table><p class="muted">Scan a code to check a signature.</p>
@if($issued && $issued->unchanged() === false)<p><strong>WARNING: the order was changed after signing.</strong></p>@endif
@endif
</body></html>

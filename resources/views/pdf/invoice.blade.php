@php($m = fn (int $v) => \App\Support\Money::format($v, $invoice->currency))
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>{{ $invoice->number }}</title>
<style>
body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#17233f} h1{color:#2c3892;font-size:24px;margin:0}
table{width:100%;border-collapse:collapse} .items th{background:#2c3892;color:#fff;text-align:left;padding:8px} .items td{padding:8px;border-bottom:1px solid #e2e8f0}
.r{text-align:right!important} .muted{color:#475569} .totals td{padding:4px 8px}
</style></head><body>
<table><tr>
<td><img src="{{ public_path('images/logo.png') }}" height="64"><p class="muted">{{ $company['name'] }}<br>{!! nl2br(e($company['address'])) !!}<br>{{ $company['email'] }} · {{ $company['phone'] }}@if($company['tin'])<br>TIN {{ $company['tin'] }}@endif @if($company['vrn'])<br>VRN {{ $company['vrn'] }}@endif</p></td>
<td class="r" style="vertical-align:top"><h1>INVOICE</h1><p>{{ $invoice->number }}<br>Issued {{ $invoice->issued_on->format('j M Y') }}<br>Due {{ $invoice->due_on->format('j M Y') }}</p>@if($invoice->status !== 'sent')<p><strong>{{ strtoupper($invoice->status) }}</strong></p>@endif</td>
</tr></table>
<p class="muted">Bill to</p><p><strong>{{ $invoice->client->name }}</strong><br>{{ $invoice->client->address }}<br>{{ $invoice->client->email }}@if($invoice->client->tax_id)<br>TIN {{ $invoice->client->tax_id }}@endif</p>
<table class="items"><tr><th>Description</th><th class="r">Qty</th><th class="r">Unit price</th><th class="r">Amount</th></tr>
@foreach($invoice->items as $i)<tr><td>{{ $i->description }}</td><td class="r">{{ $i->quantity }}</td><td class="r">{{ $m($i->unit_price) }}</td><td class="r">{{ $m($i->quantity * $i->unit_price) }}</td></tr>@endforeach
</table><br>
<table class="totals" style="width:50%;margin-left:50%"><tr><td>Subtotal</td><td class="r">{{ $m($invoice->subtotal) }}</td></tr>
@if($invoice->discount)<tr><td>Discount ({{ $invoice->discount_basis_points / 100 }}%)</td><td class="r">-{{ $m($invoice->discount) }}</td></tr>@endif
<tr><td>Tax ({{ $invoice->tax_basis_points / 100 }}%)</td><td class="r">{{ $m($invoice->tax) }}</td></tr><tr><td><strong>Total</strong></td><td class="r"><strong>{{ $m($invoice->total) }}</strong></td></tr>

@if($invoice->credited())
<tr><td>Credit notes</td><td class="r">-{{ $m($invoice->credited()) }}</td></tr>
@endif
<tr><td>Paid</td><td class="r">{{ $m($invoice->paid()) }}</td></tr><tr><td><strong>Balance due</strong></td><td class="r"><strong>{{ $m(max(0, $invoice->balance())) }}</strong></td></tr></table>
@if($invoice->notes)<p class="muted">{!! nl2br(e($invoice->notes)) !!}</p>@endif
@if($company['bank_details'])<p><strong>Payment details</strong><br>{!! nl2br(e($company['bank_details'])) !!}</p>@endif
</body></html>

<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>{{ $quote->request->number }}</title>
<style>
@page{margin:34px 40px} body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#17233f} h1{color:#2c3892;font-size:20px;margin:0} h2{color:#2c3892;font-size:12px;margin:18px 0 6px}
table{width:100%;border-collapse:collapse} td{vertical-align:top} .items th{background:#2c3892;color:#fff;text-align:left;padding:7px} .items td{padding:7px;border-bottom:1px solid #e2e8f0}
.r{text-align:right!important} .muted{color:#475569} .totals td{padding:3px 7px}
</style></head><body>
<table><tr>
<td><img src="{{ public_path('images/logo.png') }}" height="54"><p class="muted">{{ $company['name'] }}<br>{!! nl2br(e($company['address'])) !!}<br>{{ $company['email'] }} · {{ $company['phone'] }}@if($company['tin'])<br>TIN {{ $company['tin'] }}@endif @if($company['vrn'])<br>VRN {{ $company['vrn'] }}@endif</p></td>
<td class="r"><h1>REQUEST FOR PRICES</h1><p><strong>{{ $quote->request->number }}</strong><br>{{ ($quote->asked_at ?? $quote->created_at)->format('j M Y') }}</p>@if($quote->answer_by)<p><strong>Please answer by {{ $quote->answer_by->format('j M Y') }}</strong></p>@endif</td>
</tr></table>
<p class="muted">Supplier</p><p><strong>{{ $quote->supplier->name }}</strong>@if($quote->supplier->contact_person)<br>{{ $quote->supplier->contact_person }}@endif @if($quote->supplier->address)<br>{{ $quote->supplier->address }}@endif @if($quote->supplier->phone || $quote->supplier->email)<br>{{ implode(' · ', array_filter([$quote->supplier->phone, $quote->supplier->email])) }}@endif @if($quote->supplier->tax_id)<br>TIN {{ $quote->supplier->tax_id }}@endif</p>
<p>Please send us your best price for each item, without VAT, in {{ $quote->request->currency }}. Say also how long you need to deliver and until when your prices are valid. Leave out what you do not have.</p>
<table class="items"><tr><th>#</th><th>Description</th><th class="r">Qty</th><th class="r">Unit price</th><th class="r">Amount</th></tr>
@foreach($quote->request->items as $n => $i)<tr><td>{{ $n + 1 }}</td><td>{{ $i->description }}</td><td class="r">{{ number_format($i->quantity) }}</td><td></td><td></td></tr>@endforeach
</table>
@if($quote->request->needed_by)<p>We need the goods by {{ $quote->request->needed_by->format('j M Y') }}.</p>@endif
<p class="muted">This is not an order. We are not bound to buy before you have our signed purchase order.</p>
<table style="margin-top:30px"><tr><td width="33%">Delivery in days: ____________</td><td width="33%">Valid until: ____________</td><td>Name and signature: ____________________</td></tr></table>
</body></html>

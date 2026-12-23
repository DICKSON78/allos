<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>{{ $receipt->number }}</title>
<style>
@page{margin:34px 40px} body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#17233f} h1{color:#2c3892;font-size:20px;margin:0} h2{color:#2c3892;font-size:12px;margin:18px 0 6px}
table{width:100%;border-collapse:collapse} td{vertical-align:top} .items th{background:#2c3892;color:#fff;text-align:left;padding:7px} .items td{padding:7px;border-bottom:1px solid #e2e8f0}
.r{text-align:right!important} .muted{color:#475569} .totals td{padding:3px 7px}
</style></head><body>
<table><tr>
<td><img src="{{ public_path('images/logo.png') }}" height="54"><p class="muted">{{ $company['name'] }}<br>{!! nl2br(e($company['address'])) !!}<br>{{ $company['email'] }} · {{ $company['phone'] }}@if($company['tin'])<br>TIN {{ $company['tin'] }}@endif @if($company['vrn'])<br>VRN {{ $company['vrn'] }}@endif</p></td>
<td class="r"><h1>GOODS RECEIVED</h1><p><strong>{{ $receipt->number }}</strong><br>Order {{ $receipt->order->number }}<br>{{ $receipt->received_on->format('j M Y') }}@if($receipt->delivery_note)<br>Delivery note {{ $receipt->delivery_note }}@endif</p>@if($receipt->cancelled_at)<p style="font-size:14px;color:#b91c1c"><strong>UNDONE, DOES NOT COUNT</strong></p>@endif</td>
</tr></table>
<p class="muted">Supplier</p><p><strong>{{ $receipt->order->supplier->name }}</strong>@if($receipt->order->supplier->contact_person)<br>{{ $receipt->order->supplier->contact_person }}@endif @if($receipt->order->supplier->address)<br>{{ $receipt->order->supplier->address }}@endif @if($receipt->order->supplier->phone || $receipt->order->supplier->email)<br>{{ implode(' · ', array_filter([$receipt->order->supplier->phone, $receipt->order->supplier->email])) }}@endif @if($receipt->order->supplier->tax_id)<br>TIN {{ $receipt->order->supplier->tax_id }}@endif</p>
<table class="items"><tr><th>Item</th><th class="r">Accepted</th><th class="r">Rejected</th><th>Reason</th></tr>
@foreach($receipt->items as $i)<tr><td>{{ $i->line->description }}</td><td class="r">{{ number_format($i->accepted) }}</td><td class="r">{{ number_format($i->rejected) }}</td><td>{{ $i->reason }}</td></tr>@endforeach
</table>
@if($receipt->notes)<p>{!! nl2br(e($receipt->notes)) !!}</p>@endif
@php($signature = $receipt->signatures->first())
<h2>Received by</h2><table><tr><td width="40%"><strong>{{ $receipt->user->name }}</strong><br><span class="muted">{{ $receipt->user->job_title }}</span></td><td>@if($signature?->strokes)<img src="{{ $signature->svg() }}" width="150" height="50">@elseif($signature)<em style="font-size:14px">{{ $signature->name }}</em>@endif</td><td class="r">@include('pdf.seal', ['signature' => $signature])</td></tr></table>
</body></html>

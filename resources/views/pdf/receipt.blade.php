@extends('pdf.letter', ['client' => $invoice->client])
@php($m = fn (int $v) => \App\Support\Money::format($v, $invoice->currency))
@section('title', $number)
@section('heading', 'PAYMENT RECEIPT')
@section('facts')
{{ $number }}<br>{{ $payment->paid_on->format('j M Y') }}
@endsection
@section('to', 'Received from')
@section('content')
<table class="items"><tr><th>For</th><th>Method</th><th>Reference</th><th class="r">Amount</th></tr>
<tr><td>Invoice {{ $invoice->number }}</td><td>{{ ucfirst(str_replace('_', ' ', $payment->method)) }}</td><td>{{ $payment->reference }}</td><td class="r">{{ $m($payment->amount) }}</td></tr></table><br>
<table class="totals" style="width:60%;margin-left:40%">
@if($payment->withheld)
<tr><td>Of which withholding tax kept by the client</td><td class="r">{{ $m($payment->withheld) }}</td></tr>
@endif
<tr><td>Invoice total</td><td class="r">{{ $m($invoice->total) }}</td></tr>
<tr><td><strong>Still to pay today</strong></td><td class="r"><strong>{{ $m(max(0, $invoice->balance())) }}</strong></td></tr></table>
<p class="muted">This confirms the payment. It does not replace a fiscal receipt.</p>
@endsection

@extends('pdf.letter', ['client' => $note->invoice->client])
@php($m = fn (int $v) => \App\Support\Money::format($v, $note->invoice->currency))
@section('title', $note->number)
@section('heading', 'CREDIT NOTE')
@section('facts')
{{ $note->number }}<br>Issued {{ $note->issued_on->format('j M Y') }}<br>For invoice {{ $note->invoice->number }}
@if($note->cancelled_at)
<br><strong>CANCELLED</strong>
@endif
@endsection
@section('content')
<table class="items"><tr><th>Reason</th><th class="r">Amount</th></tr>
<tr><td>{{ $note->reason }}</td><td class="r">{{ $m($note->total - $note->tax) }}</td></tr></table><br>
<table class="totals" style="width:50%;margin-left:50%">
<tr><td>Tax ({{ $note->invoice->tax_basis_points / 100 }}%)</td><td class="r">{{ $m($note->tax) }}</td></tr>
<tr><td><strong>Total credited</strong></td><td class="r"><strong>{{ $m($note->total) }}</strong></td></tr>
@if($note->refund)
<tr><td>Refunded on {{ $note->refunded_on->format('j M Y') }}</td><td class="r">{{ $m($note->refund) }}</td></tr>
@endif
</table>
@endsection

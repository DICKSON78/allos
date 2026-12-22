@extends('pdf.letter')
@php($m = fn (int $v) => \App\Support\Money::format($v, $statement['currency']))
@section('title', 'Statement')
@section('heading', 'STATEMENT')
@section('facts')
{{ $statement['from']->format('j M Y') }} to {{ $statement['to']->format('j M Y') }}<br>{{ $statement['currency'] }}
@endsection
@section('content')
<table class="items"><tr><th>Date</th><th>Description</th><th class="r">Charged</th><th class="r">Paid or credited</th><th class="r">Balance</th></tr>
<tr><td>{{ $statement['from']->format('j M Y') }}</td><td>Balance before</td><td></td><td></td><td class="r">{{ $m($statement['opening']) }}</td></tr>
@foreach($statement['lines'] as $l)
<tr><td>{{ $l['date']->format('j M Y') }}</td><td>{{ $l['text'] }}</td><td class="r">{{ $l['amount'] > 0 ? $m($l['amount']) : '' }}</td><td class="r">{{ $l['amount'] < 0 ? $m(-$l['amount']) : '' }}</td><td class="r">{{ $m($l['balance']) }}</td></tr>
@endforeach
</table>
<p class="r" style="font-size:13px"><strong>Balance: {{ $m($statement['closing']) }}</strong></p>
@if($ageing)
<p class="muted">Open today, by how late it is</p>
<table class="items"><tr><th class="r">Not due yet</th><th class="r">1-30 days</th><th class="r">31-60 days</th><th class="r">61-90 days</th><th class="r">Over 90 days</th></tr>
<tr>
@foreach(['not_due', 'd30', 'd60', 'd90', 'older'] as $k)
<td class="r">{{ $m($ageing[$k]) }}</td>
@endforeach
</tr></table>
@endif
@if($company['bank_details'])
<p><strong>Payment details</strong><br>{!! nl2br(e($company['bank_details'])) !!}</p>
@endif
@endsection

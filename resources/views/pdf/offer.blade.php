@extends('pdf.letter')
@section('title', $offer->number)
@section('heading', 'JOB OFFER')
@section('facts')
{{ $offer->number }}<br>{{ ($offer->sent_at ?? $offer->created_at)->format('j M Y') }}<br>Answer by {{ $offer->valid_until->format('j M Y') }}
@if($offer->status === 'accepted')
<br><strong>ACCEPTED</strong>
@endif
@endsection
@section('content')
<p>Dear {{ $offer->application->name }},</p>
<p>We are pleased to offer you the position of <strong>{{ $offer->job_title }}</strong> at {{ $company['name'] }}. These are the main terms.</p>
<table class="items">
@foreach(array_filter([
    'Position' => $offer->job_title,
    'Department' => $offer->department?->name,
    'Contract' => ucfirst(str_replace('_', ' ', $offer->contract_type)),
    'First day' => $offer->starts_on->format('j F Y'),
    'Last day' => $offer->ends_on?->format('j F Y'),
    'Probation' => $offer->probation_months ? $offer->probation_months.' '.($offer->probation_months === 1 ? 'month' : 'months') : null,
    'Place of work' => $offer->place,
    'Basic salary' => \App\Support\Money::format($offer->salary, 'TZS').' a month, before tax and other deductions',
]) as $name => $value)
<tr><td style="width:30%" class="muted">{{ $name }}</td><td><strong>{{ $value }}</strong></td></tr>
@endforeach
</table>
@if($offer->benefits)
<p><strong>Benefits</strong><br>{!! nl2br(e($offer->benefits)) !!}</p>
@endif
@if($offer->terms)
<p><strong>Terms</strong><br>{!! nl2br(e($offer->terms)) !!}</p>
@endif
<br>
<table style="page-break-inside:avoid"><tr>
<td style="width:50%;vertical-align:bottom"><span class="muted">For {{ $company['name'] }}</span><br><br>
@if($approver)
{{ $approver->name }}
@if($approver->job_title)
<br>{{ $approver->job_title }}
@endif
@else
Name, signature and date
@endif
</td>
<td style="vertical-align:bottom"><span class="muted">I accept this offer</span><br>
@if($offer->status === 'accepted')
@if($offer->strokes)
<img src="{{ (new \App\Models\Signature(['strokes' => $offer->strokes]))->svg() }}" width="150" height="50">
@endif
<br>{{ $offer->decided_name }}, {{ $offer->decided_at->format('j M Y H:i') }}
@else
<br>Name, signature and date
@endif
</td></tr></table>
@endsection

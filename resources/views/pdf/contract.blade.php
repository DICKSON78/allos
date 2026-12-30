@extends('pdf.letter')
@section('title', $contract->number)
@section('heading', 'CONTRACT')
@section('facts')
{{ $contract->number }}<br>{{ ($contract->sent_at ?? $contract->created_at)->format('j M Y') }}
@if($contract->status === 'active')
<br><strong>SIGNED</strong>
@elseif(! in_array($contract->status, ['approved', 'sent'], true))
<br><strong>{{ strtoupper($contract->status) }}</strong>
@endif
@endsection
@section('content')
<h2 style="font-size:16px">{{ $contract->title }}</h2>
<div>{!! nl2br(e($contract->text())) !!}</div>
<br><br>
<table style="page-break-inside:avoid"><tr>
<td style="width:50%;vertical-align:bottom"><span class="muted">For {{ $company['name'] }}</span><br>
@php($sign = $approval?->signatures->first())
@if($sign?->strokes)
<img src="{{ $sign->svg() }}" width="150" height="50">
@endif
<br>
@if($approval)
{{ $approval->decider->name }}@if($approval->decider->job_title), {{ $approval->decider->job_title }}@endif
<br><span class="muted">{{ $approval->created_at->format('j M Y H:i') }}</span>
@else
Name, signature and date
@endif
</td>
<td style="vertical-align:bottom"><span class="muted">For {{ $contract->client->name }}</span><br>
@if($contract->status === 'active')
@if($contract->strokes)
<img src="{{ (new \App\Models\Signature(['strokes' => $contract->strokes]))->svg() }}" width="150" height="50">
@endif
<br>{{ $contract->decided_name }}@if($contract->decided_position), {{ $contract->decided_position }}@endif
<br><span class="muted">{{ $contract->decided_at->format('j M Y H:i') }}</span>
@else
<br>Name, signature and date
@endif
</td></tr></table>
@endsection

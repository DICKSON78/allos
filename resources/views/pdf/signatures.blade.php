<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Signatures</title>
<style>
@page{margin:30px 36px} body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#17233f} h1{color:#2c3892;font-size:18px;margin:0}
table{width:100%;border-collapse:collapse} td{vertical-align:middle} .items th{background:#2c3892;color:#fff;text-align:left;padding:5px 7px} .items td{padding:5px 7px;border-bottom:1px solid #e2e8f0}
.r{text-align:right} .muted{color:#475569}
</style></head><body>
<table><tr><td><img src="{{ public_path('images/logo.png') }}" height="42"></td><td class="r"><h1>SIGNATURES</h1>{{ $document->name }}<br><span class="muted">{{ now()->format('j M Y H:i') }}</span></td></tr></table>
<p>{{ $signers->whereNotNull('signed_at')->count() }} of {{ $signers->count() }} signed. Whoever signed confirmed that they read the document and agree with it.</p>
<table class="items"><tr><th>Name</th><th>Version</th><th>Signature</th><th>Signed</th><th>Check</th></tr>
@foreach($signers as $s)<tr><td><strong>{{ $s->user->name }}</strong><br><span class="muted">{{ $s->user->job_title }}</span></td><td>{{ $s->version }}</td>
@php($sign = $s->signatures->first())
<td>@if($sign?->strokes)<img src="{{ $sign->svg() }}" width="120" height="40">@elseif($sign)<em style="font-size:14px">{{ $sign->name }}</em>@endif</td>
<td>{{ $s->signed_at?->format('j M Y H:i') ?? 'Not signed yet' }}</td><td>@include('pdf.seal', ['signature' => $sign])</td></tr>@endforeach
</table>
</body></html>

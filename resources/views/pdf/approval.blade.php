@php($lines = $item->approvalLines())
@php($payroll = $item instanceof \App\Models\PayrollRun)
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>{{ $item->approvalLabel() }}</title>
<style>
@page{margin:30px 36px} body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#17233f} h1{color:#2c3892;font-size:18px;margin:0} h2{color:#2c3892;font-size:12px;margin:18px 0 6px}
table{width:100%;border-collapse:collapse} td{vertical-align:middle} .items th{background:#2c3892;color:#fff;text-align:left;padding:5px 7px} .items td{padding:5px 7px;border-bottom:1px solid #e2e8f0}
.r{text-align:right!important} .muted{color:#475569} .facts td{padding:4px 7px;border-bottom:1px solid #e2e8f0;vertical-align:top}
</style></head><body>
<table><tr><td><img src="{{ public_path('images/logo.png') }}" height="42"><br><span class="muted">{{ $company['name'] }}</span></td><td class="r"><h1>APPROVAL</h1><strong>{{ $item->approvalLabel() }}</strong><br><span class="muted">Printed {{ now()->format('j M Y H:i') }}</span></td></tr></table>
<h2>Request</h2>
<table class="facts"><tr><td width="25%" class="muted">Requested by</td><td>{{ $requester?->name }}, {{ $item->created_at->format('j M Y H:i') }}</td></tr>
@foreach(array_filter($item->approvalFacts()) as $name => $value)<tr><td class="muted">{{ $name }}</td><td>{!! nl2br(e($value)) !!}</td></tr>@endforeach
</table>
@if($lines)<h2>{{ $payroll ? 'Employees' : 'Items' }}</h2><table class="items"><tr><th>{{ $payroll ? 'Name' : 'Description' }}</th><th class="r">{{ $payroll ? 'Gross pay' : 'Quantity' }}</th><th class="r">{{ $payroll ? 'Net pay' : 'Amount' }}</th></tr>
@foreach($lines as $l)<tr><td>{{ $l['text'] }}</td><td class="r">{{ $l['quantity'] }}</td><td class="r">{{ $l['amount'] }}</td></tr>@endforeach</table>@endif
<h2>Decisions</h2>
<table class="items"><tr><th>Level</th><th>Decided by</th><th>Decision</th><th>Signature</th><th>Check</th></tr>
@foreach($steps as $i => $s)<tr><td>{{ $i + 1 }}. {{ $s['name'] }}</td>
<td>@if($s['by'])<strong>{{ $s['by']['name'] }}</strong><br><span class="muted">{{ $s['by']['job_title'] }}{{ $s['for'] ? ' for '.$s['for'] : '' }}</span>@endif</td>
<td>{{ ['approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Taken back'][$s['status']] ?? 'Not decided' }}<br><span class="muted">{{ $s['at']?->format('j M Y H:i') }}</span>@if($s['comment'])<br>{{ $s['comment'] }}@endif</td>
<td>@if($s['signature']?->strokes)<img src="{{ $s['signature']->svg() }}" width="120" height="40">@elseif($s['signature'])<em style="font-size:14px">{{ $s['signature']->name }}</em>@endif</td>
<td>@include('pdf.seal', ['signature' => $s['signature']])</td></tr>@endforeach
</table>
@if($steps->contains(fn ($s) => $s['signature']?->code))<p class="muted">Scan a code to check a signature. The page tells whether it is genuine and whether the request is still what was signed.</p>@endif
@if($steps->contains(fn ($s) => $s['signature']?->setRelation('signable', $item->approvals()->find($s['signature']->signable_id))->unchanged() === false))<p><strong>WARNING: the request was changed after signing.</strong></p>@endif
</body></html>

@php($h = fn (int $m) => $m ? intdiv($m, 60).':'.str_pad($m % 60, 2, '0', STR_PAD_LEFT) : '')
@php($t = $sheet->content['totals'])
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Timesheet {{ $sheet->month->format('F Y') }}</title>
<style>
@page{margin:26px 34px} body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#17233f} h1{color:#2c3892;font-size:20px;margin:0}
table{width:100%;border-collapse:collapse} td{vertical-align:top} .items th{background:#2c3892;color:#fff;text-align:left;padding:4px 6px} .items td{padding:3px 6px;border-bottom:1px solid #e2e8f0}
.r{text-align:right!important} .muted{color:#475569} .sign td{width:50%;padding-top:10px}
</style></head><body>
<table><tr><td><img src="{{ public_path('images/logo.png') }}" height="42"><br><span class="muted">{{ $company['name'] }}</span></td>
<td class="r"><h1>TIMESHEET</h1>{{ $sheet->month->format('F Y') }}<br><strong>{{ $sheet->user->name }}</strong><br>{{ $sheet->user->job_title }}</td></tr></table>
<table class="items"><tr><th>Day</th><th>Status</th><th class="r">In</th><th class="r">Out</th><th class="r">Worked</th><th class="r">Late</th><th class="r">Extra</th><th>Note</th></tr>
@foreach($sheet->content['days'] as $d)<tr><td>{{ \Carbon\CarbonImmutable::parse($d['date'])->format('D j') }}</td><td>{{ ucfirst(str_replace('_', ' ', $d['status'])) }}</td><td class="r">{{ $d['in'] }}</td><td class="r">{{ $d['out'] }}</td><td class="r">{{ $h($d['worked']) }}</td><td class="r">{{ $h($d['late']) }}</td><td class="r">{{ $h($d['extra']) }}</td><td>{{ $d['text'] }}</td></tr>@endforeach
</table>
<p>Present {{ $t['present'] }} · Late {{ $t['late_days'] }} · Absent {{ $t['absent'] }} · Leave {{ $t['leave'] }} · Holidays {{ $t['holidays'] }} · <strong>Worked {{ $h($t['worked']) ?: '0:00' }} hours</strong> · Extra {{ $h($t['extra']) ?: '0:00' }}</p>
<table class="sign"><tr>
@foreach(['employee' => 'Employee', 'manager' => 'Approved by'] as $purpose => $title)
<td><span class="muted">{{ $title }}</span><br>
@if($s = $sheet->signatures->firstWhere('purpose', $purpose))
@if($s->strokes)<img src="{{ $s->svg() }}" width="150" height="50">@else<br><em style="font-size:15px">{{ $s->name }}</em>@endif
<br><strong>{{ $s->name }}</strong>, {{ $s->created_at->format('j M Y H:i') }}<br>@include('pdf.seal', ['signature' => $s])@else<br><br>Not signed yet @endif</td>
@endforeach
</tr></table>
@unless($sheet->intact())<p><strong>WARNING: the content was changed after signing.</strong></p>@endunless
</body></html>

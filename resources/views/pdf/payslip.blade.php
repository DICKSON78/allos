@php($m = fn (int $v) => number_format($v))
@php($lines = collect($slip->lines))
@php($d = $slip->details ?? [])
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Payslip {{ $run->month->format('F Y') }}</title>
<style>
body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#17233f} h1{color:#2c3892;font-size:22px;margin:0}
table{width:100%;border-collapse:collapse} td{vertical-align:top} .items th{background:#2c3892;color:#fff;text-align:left;padding:7px} .items td{padding:6px 7px;border-bottom:1px solid #e2e8f0}
.r{text-align:right!important} .muted{color:#475569} .net td{background:#eaf2fb;font-size:14px;font-weight:bold;padding:10px 7px}
</style></head><body>
<table><tr>
<td><img src="{{ public_path('images/logo.png') }}" height="56"><p class="muted">{{ $company['name'] }}<br>{!! nl2br(e($company['address'])) !!}@if($company['tin'])<br>TIN {{ $company['tin'] }}@endif</p></td>
<td class="r"><h1>PAYSLIP</h1><p>{{ $run->month->format('F Y') }}@if($run->paid_on)<br>Paid {{ $run->paid_on->format('j M Y') }}@endif</p>@if($run->status !== 'paid')<p><strong>NOT PAID YET</strong></p>@endif</td>
</tr></table>
<table><tr>
<td><strong>{{ $slip->name }}</strong><br>{{ $slip->job_title }}<br>{{ $slip->department }}</td>
<td class="r muted">@if(!empty($d['tin']))TIN {{ $d['tin'] }}<br>@endif @if(!empty($d['nssf_number']))NSSF {{ $d['nssf_number'] }}<br>@endif Days paid {{ $slip->days_paid }} of {{ $slip->days_in_month }}</td>
</tr></table><br>
<table class="items"><tr><th>Earnings</th><th class="r">TZS</th></tr>
<tr><td>Basic salary</td><td class="r">{{ $m($slip->basic) }}</td></tr>
@foreach($lines->where('type', 'earning') as $l)<tr><td>{{ $l['name'] }}</td><td class="r">{{ $m($l['amount']) }}</td></tr>@endforeach
<tr><td><strong>Gross pay</strong></td><td class="r"><strong>{{ $m($slip->gross) }}</strong></td></tr></table><br>
<table class="items"><tr><th>Deductions</th><th class="r">TZS</th></tr>
<tr><td>PAYE (on {{ $m($slip->taxable) }})</td><td class="r">{{ $m($slip->paye) }}</td></tr>
@if($slip->nssf_employee)<tr><td>NSSF</td><td class="r">{{ $m($slip->nssf_employee) }}</td></tr>@endif
@if($slip->heslb)<tr><td>HESLB</td><td class="r">{{ $m($slip->heslb) }}</td></tr>@endif
@foreach($lines->where('type', 'deduction') as $l)<tr><td>{{ $l['name'] }}</td><td class="r">{{ $m($l['amount']) }}</td></tr>@endforeach
<tr><td><strong>Total deductions</strong></td><td class="r"><strong>{{ $m($slip->gross - $slip->net) }}</strong></td></tr></table><br>
<table class="net"><tr><td>Net pay</td><td class="r">TZS {{ $m($slip->net) }}</td></tr></table>
<p class="muted">Paid by the employer on top of this salary: NSSF {{ $m($slip->nssf_employer) }}, WCF {{ $m($slip->wcf) }}.
@if($slip->payment_method === 'bank' && !empty($d['account_number']))<br>Paid to {{ $d['bank_name'] ?? 'bank' }}, account ending {{ substr($d['account_number'], -4) }}.@endif</p>
</body></html>

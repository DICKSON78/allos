<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>@yield('title')</title>
<style>
body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#17233f} h1{color:#2c3892;font-size:22px;margin:0}
table{width:100%;border-collapse:collapse} .items th{background:#2c3892;color:#fff;text-align:left;padding:8px} .items td{padding:8px;border-bottom:1px solid #e2e8f0}
.r{text-align:right!important} .muted{color:#475569} .totals td{padding:4px 8px}
</style></head><body>
<table><tr>
<td><img src="{{ public_path('images/logo.png') }}" height="64">
<p class="muted">{{ $company['name'] }}<br>{!! nl2br(e($company['address'])) !!}<br>{{ $company['email'] }} · {{ $company['phone'] }}
@if($company['tin'])
<br>TIN {{ $company['tin'] }}
@endif
@if($company['vrn'])
<br>VRN {{ $company['vrn'] }}
@endif
</p></td>
<td class="r" style="vertical-align:top"><h1>@yield('heading')</h1><p>@yield('facts')</p></td>
</tr></table>
<p class="muted">@yield('to', 'To')</p>
<p><strong>{{ $client->name }}</strong><br>{{ $client->address }}<br>{{ $client->email }}
@if($client->tax_id)
<br>TIN {{ $client->tax_id }}
@endif
</p>
@yield('content')
</body></html>

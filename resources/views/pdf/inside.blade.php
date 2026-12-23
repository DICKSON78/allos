<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>In the building</title>
<style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#17233f} h1{color:#2c3892;font-size:20px;margin:0} h2{color:#2c3892;font-size:14px;margin:18px 0 6px} table{width:100%;border-collapse:collapse} th{background:#2c3892;color:#fff;text-align:left;padding:7px} td{padding:7px;border-bottom:1px solid #e2e8f0} .box{display:inline-block;width:11px;height:11px;border:1px solid #475569}</style></head><body>
<h1>In the building</h1><p>{{ $company['name'] }} · {{ now()->format('j M Y, H:i') }} · {{ $visitors->sum('people') + $staff->count() }} people</p>
<h2>Visitors ({{ $visitors->sum('people') }})</h2>
<table><tr><th style="width:30px">Safe</th><th>Badge</th><th>Name</th><th>People</th><th>Phone</th><th>Visiting</th></tr>
@forelse($visitors as $v)<tr><td><span class="box"></span></td><td>{{ $v->badge }}</td><td>{{ $v->name }}</td><td>{{ $v->people }}</td><td>{{ $v->phone }}</td><td>{{ $v->host?->name }}</td></tr>@empty<tr><td colspan="6">Nobody</td></tr>@endforelse</table>
<h2>Employees checked in at the office ({{ $staff->count() }})</h2>
<table><tr><th style="width:30px">Safe</th><th>Name</th><th>Department</th><th>Phone</th></tr>
@forelse($staff as $a)<tr><td><span class="box"></span></td><td>{{ $a->user->name }}</td><td>{{ $a->user->department?->name }}</td><td>{{ $a->user->phone }}</td></tr>@empty<tr><td colspan="4">Nobody</td></tr>@endforelse</table>
</body></html>

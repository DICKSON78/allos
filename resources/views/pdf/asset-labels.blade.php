<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Labels</title>
<style>@page{margin:24px} body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#17233f} table{width:100%;border-collapse:separate;border-spacing:8px} td.label{width:33%;border:1px solid #c3cfe0;border-radius:6px;padding:8px;height:74px;vertical-align:middle} .tag{font-size:14px;font-weight:bold;color:#2c3892}</style></head><body>
<table>@foreach($assets->chunk(3) as $row)<tr>@foreach($row as $a)<td class="label"><table style="border-spacing:0"><tr><td style="width:68px"><img src="{{ $a['qr'] }}" width="62" height="62"></td><td><span class="tag">{{ $a['tag'] }}</span><br>{{ Str::limit($a['name'], 34) }}<br><span style="color:#475569">{{ $company['name'] }}</span></td></tr></table></td>@endforeach
@for($i = $row->count(); $i < 3; $i++)<td></td>@endfor</tr>@endforeach</table>
</body></html>

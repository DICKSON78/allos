<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Badge {{ $visitor->badge }}</title>
<style>@page{margin:12px 14px} body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#17233f;margin:0} table{width:100%;border-collapse:collapse} .name{font-size:15px;font-weight:bold;color:#2c3892} .no{font-size:30px;font-weight:bold;color:#0b7cc4;text-align:right} .muted{color:#475569}</style></head><body>
<table><tr><td><img src="{{ public_path('images/logo.png') }}" height="34"></td><td style="text-align:right;font-weight:bold;letter-spacing:2px;color:#2c3892">VISITOR</td></tr></table>
<table style="margin-top:6px"><tr><td style="vertical-align:top"><span class="name">{{ Str::limit($visitor->name, 34) }}</span><br>{{ Str::limit((string) $visitor->organization, 40) }}@if($visitor->people > 1)<br>With {{ $visitor->people - 1 }} more @endif</td><td class="no" style="width:70px;vertical-align:top">{{ $visitor->badge }}</td></tr></table>
<p class="muted" style="margin:6px 0 0">@if($visitor->host)Visiting <strong>{{ $visitor->host->name }}</strong><br>@endif {{ $visitor->checked_in_at->format('j M Y, H:i') }}<br>Please give this badge back when you leave. {{ $company['phone'] }}</p>
</body></html>

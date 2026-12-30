<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
</head>
<body style="margin:0;padding:{{ $campaign ? '24px 12px' : '0' }};background:{{ $campaign ? '#eef4fa' : '#ffffff' }};color:#1b2440;font-family:Outfit,'Segoe UI',Helvetica,Arial,sans-serif;font-size:15px;line-height:1.6">
<div style="max-width:600px;{{ $campaign ? 'margin:0 auto;padding:28px;background:#ffffff;border-radius:16px' : '' }}">
@if($campaign)
<p style="margin:0 0 24px;font-size:18px;font-weight:600;color:#0b1550">{{ $company['name'] }}</p>
@endif
{!! $written !!}
<p style="margin:0 0 16px">@if($sender){{ $sender->name }}<br>@if($sender->job_title){{ $sender->job_title }}<br>@endif @endif{{ $company['name'] }}<br>{{ $company['phone'] }}</p>
@if($unsubscribe)
<p style="margin:24px 0 0;padding-top:16px;border-top:1px solid #dde5ef;font-size:12px;color:#5c6780">{{ str_replace("\n", ' ', (string) $company['address']) }}<br>Do you not want these emails? <a href="{{ $unsubscribe }}" style="color:#5c6780">Unsubscribe</a></p>
@endif
</div>
</body>
</html>

<x-mail::message>
Dear {{ $client->name }},

@if($note)
{!! nl2br(e($note)) !!}
@else
Please find your statement of account attached.
@endif

Balance: **{{ $balance }}**

{{ $company['name'] }}<br>
{{ $company['phone'] }}
</x-mail::message>

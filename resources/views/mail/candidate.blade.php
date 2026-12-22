<x-mail::message>
{!! nl2br(e($text)) !!}

@if($link)
<x-mail::button :url="$link">
{{ $button }}
</x-mail::button>
@endif

{{ $company['name'] }}<br>
{{ $company['phone'] }}
</x-mail::message>

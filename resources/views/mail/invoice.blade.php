<x-mail::message>
Dear {{ $invoice->client->name }},

@if($note)
{!! nl2br(e($note)) !!}
@else
Please find our invoice attached.
@endif

<x-mail::table>
| | |
| :-- | --: |
| Invoice | {{ $invoice->number }} |
| Due | {{ $invoice->due_on->format('j M Y') }} |
| Balance due | **{{ \App\Support\Money::format($invoice->balance(), $invoice->currency) }}** |
</x-mail::table>

{{ $company['name'] }}<br>
{{ $company['phone'] }}
</x-mail::message>

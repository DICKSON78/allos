<x-mail::message>
Dear {{ $quotation->to_name }},

@if($note)
{!! nl2br(e($note)) !!}
@else
Thank you for your interest. Please find our quotation attached. You can read and accept it online.
@endif

<x-mail::table>
| | |
| :-- | --: |
| Quotation | {{ $quotation->number }} |
| For | {{ str_replace('|', '/', $quotation->title) }} |
| Valid until | {{ $quotation->valid_until->format('j M Y') }} |
| Total | **{{ \App\Support\Money::format($quotation->total, $quotation->currency) }}** |
</x-mail::table>

<x-mail::button :url="$quotation->publicUrl()">
Read and accept
</x-mail::button>

{{ $company['name'] }}<br>
{{ $company['phone'] }}
</x-mail::message>

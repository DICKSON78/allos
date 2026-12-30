<x-mail::message>
@if($inbox)
<small style="color:#8a94a6">{{ \App\Mail\TicketMail::LINE }}</small>

@endif
@if($message)
{!! nl2br(e($message->body)) !!}

{{ $message->user?->name }}
@else
Dear {{ $ticket->name }},

We have received your request. Its number is **{{ $ticket->number }}**. We answer as soon as we can.

**{{ $ticket->subject }}**
@endif

@if($ticket->status === 'resolved' && $message)
We think that this is solved. If it is not, just answer. On the page you can also tell us how we did.
@endif

<x-mail::button :url="$ticket->publicUrl()">
See the request
</x-mail::button>

@if($message && $message->attachments->sum('size') > 10 * 1024 * 1024)
The files are on that page.
@endif

{{ $company['name'] }}<br>
{{ $company['phone'] }}
</x-mail::message>

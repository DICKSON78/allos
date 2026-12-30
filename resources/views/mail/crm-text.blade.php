{!! App\Support\MailText::plain($plain ?? $text) !!}

{!! implode("\n", array_filter([$sender?->name, $sender?->job_title, $company['name'], $company['phone']])) !!}
@if($unsubscribe)

--
{!! str_replace("\n", ' ', (string) $company['address']) !!}
Do you not want these emails? {!! $unsubscribe !!}
@endif

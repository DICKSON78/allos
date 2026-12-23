@if($url = $signature?->verifyUrl())<img src="{{ \App\Support\Qr::image($url) }}" width="52" height="52">@endif

<x-mail::message>
# {{ $alertTitle }}

{{ $alertBody }}

@if ($url)
<x-mail::button :url="$url">
Ouvrir
</x-mail::button>
@endif

Alerte envoyée par un de vos agents.
</x-mail::message>

{!! $body !!}
@if ($signature !== '')

{!! $signature !!}
@endif

{!! $agency->name !!}
{!! $agency->support_phone !!}
@foreach ($links as $link)

{{ $link['name'] ?? 'File' }}: {!! $link['url'] !!}
@endforeach

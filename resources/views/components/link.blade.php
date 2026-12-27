@props(['url'])
<a href="{{ $url }}" target="_blank" rel="noopener noreferrer" {{ $attributes->class('wrap') }}>{{ $slot->isEmpty() ? $url : $slot }}</a>

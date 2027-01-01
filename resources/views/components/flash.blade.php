@props(['text' => null, 'failed' => false])
{{-- What an action did: stays where the page shows it. Off screen, resources/js/flash.js shows it at the bottom as well --}}
@if(filled($text))
    <p role="status" data-flash {{ $attributes->class(['rounded-lg px-3 py-2 text-sm', 'bg-red-50 text-red-800' => $failed, 'bg-green-50 text-green-800' => ! $failed]) }}>{{ $text }}</p>
@endif

<!DOCTYPE html>
@php
    // Pages for travellers are always light and carry only their own addresses.
    $isPublic = request()->routeIs('public.*');
    // Chat apps read these to draw a preview of the link. They don't run the page.
    $meta = $page['props']['meta'] ?? null;
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $isPublic ? 'light' : (auth()->user()?->preferences['theme'] ?? 'light') }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#0b3b2f">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @if ($meta)
            <title data-inertia="">{{ $meta['title'] }}</title>
            <meta name="description" content="{{ $meta['description'] ?? '' }}">
            <meta property="og:title" content="{{ $meta['title'] }}">
            <meta property="og:description" content="{{ $meta['description'] ?? '' }}">
            <meta property="og:type" content="website">
            @if ($meta['image'] ?? null)
                <meta property="og:image" content="{{ url($meta['image']) }}">
            @endif
        @endif
        @routes($isPublic ? 'public' : null)
        @vite('resources/js/app.js')
        <x-inertia::head />
    </head>
    <body>
        <x-inertia::app />
    </body>
</html>

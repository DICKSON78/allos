<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        @isset($description)
            <meta name="description" content="{{ $description }}">
            <meta property="og:title" content="{{ $title }}">
            <meta property="og:description" content="{{ $description }}">
            <meta property="og:type" content="website">
            <meta property="og:url" content="{{ url()->current() }}">
            <meta property="og:image" content="{{ asset('images/logo.png') }}">
            <link rel="canonical" href="{{ url()->current() }}">
        @else
            <meta name="robots" content="noindex">
        @endisset

        <meta name="theme-color" content="#0b1147">
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @if (request()->routeIs('login') || (auth()->check() && request()->is('office', 'office/*', 'settings/*')))
            <link rel="manifest" href="/manifest.webmanifest">
            <meta name="live" content="{{ config('broadcasting.default') }}">
        @endif

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ isset($title) ? $title.' - '.config('app.name') : config('app.name') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>

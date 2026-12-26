<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="bg-gray-50">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title data-inertia>{{ config('app.name', 'Laravel') }}</title>
        @php($favicon = asset('favicon.png').'?v=2')
        <link rel="shortcut icon" href="{{ $favicon }}">
        <link rel="icon" href="{{ $favicon }}">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        {{--
            Poppins is the base face, so it carries the full weight range.
            Manrope handles chrome, Geist handles figures, Geist Mono handles
            identifiers — each only requests the weights it actually uses.
            All OFL-1.1.
        --}}
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=Manrope:wght@500;600;700&family=Geist:wght@400;500;700&family=Geist+Mono:wght@500&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

        @vite('resources/js/app.js')
        {{-- Guests get only the public routes (config/ziggy.php). --}}
        @routes(auth()->check() ? null : 'guest')
    </head>
    <body class="font-sans antialiased overflow-x-hidden font-roboto text-sm bg-no-repeat bg-fixed">
        @inertia
    </body>
</html>

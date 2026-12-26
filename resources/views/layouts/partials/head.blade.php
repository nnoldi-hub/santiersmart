<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
{{-- aplicația nu apare în căutări; doar vitrina (prezentarea și paginile legale) se indexează --}}
<meta name="robots" content="noindex, nofollow">

<title>{{ isset($title) && $title ? $title.' · ' : '' }}{{ config('app.name', 'SiteSupply') }}</title>

{{-- PWA --}}
<link rel="manifest" href="/aplicatie.webmanifest">
<meta name="theme-color" content="#ea580c">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ config('app.name', 'SiteSupply') }}">
<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
<link rel="icon" href="/icons/favicon.svg" type="image/svg+xml">

@vite(['resources/css/app.css', 'resources/js/app.js'])
@livewireStyles

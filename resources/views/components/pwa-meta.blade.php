@props(['themeColor' => null])

{{-- dsBilling Enterprise — PWA head meta (manifest, ikon, capability) --}}
<link rel="manifest" href="/manifest.json">

@if ($themeColor)
    <meta name="theme-color" content="{{ $themeColor }}">
@endif

<meta name="application-name" content="dsBilling">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="dsBilling">
<meta name="msapplication-TileColor" content="#0F4C81">

<link rel="apple-touch-icon" sizes="180x180" href="/icons/apple-touch-icon.png">
<link rel="icon" type="image/png" sizes="192x192" href="/icons/dsbilling-icon-192.png">
<link rel="icon" type="image/png" sizes="512x512" href="/icons/dsbilling-icon-512.png">

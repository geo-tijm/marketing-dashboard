<!doctype html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $huisstijl['merknaam'] }}</title>
@if ($huisstijl['logo'])<link rel="icon" href="/logo">@else<link rel="icon" href="/favicon.svg" type="image/svg+xml">@endif
<link rel="preload" href="/fonts/Geist-Variable.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/stijl.css?v=18">
<style>:root { --blauw: {{ \App\Support\Instellingen::leesbareKleur($huisstijl['kleur']) }}; }</style>
</head>
<body>
@yield('inhoud')
</body>
</html>

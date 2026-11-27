@extends('app')

@section('pagina')
<div class="pagina-kop">
  <h1>Posts</h1>
  <p class="sub">Lees een concept, pas de tekst aan en keur goed. Daarna kopieer je hem naar LinkedIn.</p>
</div>

<div class="tabs">
  @foreach (\App\Http\Controllers\DashboardController::STATUS_NAMEN as $sleutel => $naam)
    <a href="/posts?status={{ $sleutel }}" @class(['tab', 'actief' => $status === $sleutel])>{{ $naam }} <span>{{ $tellingen[$sleutel] ?? 0 }}</span></a>
  @endforeach
</div>

<div class="post-lijst">
  @forelse ($posts as $post)
    @include('post-rij', ['post' => $post])
  @empty
    <p class="leeg kaart">
      @switch($status)
        @case('concept') Geen concepten. Zodra Claude er een schrijft, staat hij hier. @break
        @case('goedgekeurd') Nog niets goedgekeurd. @break
        @case('gepland') Niets ingepland. Plan je een post in op LinkedIn, zet dan bij de post wanneer. @break
        @case('gepost') Nog niets gepost. @break
        @default Niets weggezet.
      @endswitch
    </p>
  @endforelse
</div>
@endsection

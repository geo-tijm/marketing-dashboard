@extends('app')

@section('pagina')
<div class="pagina-kop">
  <h1>Instagram &amp; Facebook</h1>
  <p class="sub">Los van LinkedIn. Dit loopt vanzelf: Claude vult de wachtrij, het dashboard plaatst op het geplande moment. Wil je iets niet, druk dan op Overslaan.</p>
</div>

<p class="klein">
  @if ($cronLaatst)
    Laatst gecontroleerd op wat er geplaatst moet worden: {{ $cronLaatst->translatedFormat('j M H:i') }}@if ($cronLaatst->lt(now()->subMinutes(30))) <b class="meta-fout">(langer dan een half uur geleden: kijk de geplande taak op de server na)</b>@endif
  @else
    <b class="meta-fout">De geplande taak op de server heeft nog niet aangeklopt.</b>
  @endif
</p>

@unless ($ingesteld)
  <div class="kaart"><p class="leeg">Instagram en Facebook zijn nog niet gekoppeld. Dat doe je bij <a href="/instellingen#meta">Instellingen</a>.</p></div>
@endunless

<div class="tellers">
  <a href="/meta?filter=wachtrij"><b>{{ $tellers['wachtrij'] }}</b><span>in de wachtrij</span></a>
  <a href="/meta?filter=geplaatst"><b>{{ $dezeWeek }}</b><span>geplaatst deze week</span></a>
  <a href="/meta?filter=wachtrij"><b>{{ $volgende?->geplandLokaal()?->translatedFormat('D j M') ?? '–' }}</b><span>volgende{{ $volgende ? ' om '.$volgende->geplandLokaal()->format('H:i') : '' }}</span></a>
  <a href="/meta?filter=mislukt"><b>{{ $tellers['mislukt'] }}</b><span>mislukt</span></a>
</div>

<div class="tabs">
  @foreach (\App\Http\Controllers\MetaController::FILTERS as $sleutel => $naam)
    <a href="/meta?filter={{ $sleutel }}" @class(['tab', 'actief' => $filter === $sleutel])>{{ $naam }} <span>{{ $tellers[$sleutel] }}</span></a>
  @endforeach
</div>

@if ($posts->isEmpty())
  <div class="kaart"><p class="leeg">Niets in deze lijst.</p></div>
@else
<div class="meta-raster">
  @foreach ($posts as $p)
    @php $eerste = $p->media->first(); $moment = $p->status === 'geplaatst' ? $p->geplaatst_op?->copy()->timezone('Europe/Amsterdam') : $p->geplandLokaal(); @endphp
    <div class="kaart meta-kaart">
      <a href="/meta/{{ $p->id }}" class="meta-beeld">
        @if ($eerste && $eerste->soort === 'video')
          <video src="{{ $eerste->openbareUrl() }}" muted preload="metadata"></video>
        @elseif ($eerste)
          <img src="{{ $eerste->openbareUrl() }}" alt="" loading="lazy">
        @endif
        @if ($p->media->count() > 1)<span class="meta-aantal">{{ $p->media->count() }}</span>@endif
      </a>
      <div class="meta-info">
        <div class="meta-kanalen">
          @if ($p->instagram)<span class="kanaal kanaal-ig">Instagram</span>@endif
          @if ($p->facebook)<span class="kanaal kanaal-fb">Facebook</span>@endif
          <span class="klein">{{ ['afbeelding' => 'foto', 'carrousel' => 'carrousel', 'reel' => 'reel'][$p->soort] ?? $p->soort }}</span>
        </div>
        <a href="/meta/{{ $p->id }}" class="lijst-naam">{{ $p->onderwerp }}</a>
        <div class="klein">
          {{ \App\Models\MetaPost::STATUSSEN[$p->status] }}@if ($moment) · {{ $moment->translatedFormat('D j M H:i') }}@endif
        </div>
        @if ($p->status === 'mislukt')<div class="klein meta-fout">{{ \Illuminate\Support\Str::limit($p->fout, 140) }}</div>@endif
        <div class="meta-knoppen">
          @if ($p->ig_url)<a class="knop knop-licht knop-klein" href="{{ $p->ig_url }}" target="_blank" rel="noopener">Op Instagram</a>@endif
          @if ($p->fb_url)<a class="knop knop-licht knop-klein" href="{{ $p->fb_url }}" target="_blank" rel="noopener">Op Facebook</a>@endif
          @if ($p->status === 'wachtrij')
            <form method="post" action="/meta/{{ $p->id }}/overslaan">@csrf<button class="knop knop-licht knop-klein">Overslaan</button></form>
          @elseif (in_array($p->status, ['mislukt', 'overgeslagen']))
            <form method="post" action="/meta/{{ $p->id }}/terugzetten">@csrf<button class="knop knop-licht knop-klein">Terug in wachtrij</button></form>
          @endif
        </div>
      </div>
    </div>
  @endforeach
</div>
@endif
@endsection

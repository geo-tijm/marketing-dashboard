@extends('app')

@php $soorten = \App\Http\Controllers\IdeeController::SOORT_NAMEN; @endphp

@section('pagina')
<div class="pagina-kop">
  <h1>Ideeën</h1>
  <p class="sub">Posts die er nog aan komen. Claude houdt deze lijst bij en schrijft het concept zodra het moment er is.</p>
</div>

<form method="post" action="/ideeen" class="snel kaart">
  @csrf
  <label for="idee-titel" class="snel-label">Nieuw idee</label>
  <div class="idee-rij">
    <input id="idee-titel" name="titel" required maxlength="255" placeholder="Bijvoorbeeld: nieuwe website gaat volgende week live, dan het verhaal erachter">
    <input name="wacht_op" maxlength="2000" placeholder="Wacht op... (leeg = kan meteen)">
    <input type="date" name="opvolgen_op" aria-label="Terugkoppelen op">
    <button class="knop knop-vol">Bewaren</button>
  </div>
</form>

@foreach ([['Klaar om te schrijven', $klaar, 'Niets klaar. Zet een idee op klaar als het moment er is.'], ['Wacht', $wacht, 'Geen ideeën die wachten.']] as [$kop, $lijst, $leeg])
  <div class="sectie-kop"><h2>{{ $kop }} <span class="klein">{{ $lijst->count() }}</span></h2></div>
  @forelse ($lijst as $idee)
    <div class="kaart idee">
      <div class="idee-hoofd">
        <div class="werk-kop">
          <span class="label">{{ $soorten[$idee->soort] ?? $idee->soort }}</span>
          <strong>{{ $idee->titel }}</strong>
        </div>
        @if ($idee->haak)<p>{{ $idee->haak }}</p>@endif
        <div class="idee-meta">
          @if ($idee->wacht_op)<span><b>Wacht op:</b> {{ $idee->wacht_op }}</span>@endif
          @if ($idee->opvolgen_op)<span @class(['let-op' => $idee->opvolgen_op->isPast() || $idee->opvolgen_op->isToday()])><b>Opvolgen:</b> {{ $idee->opvolgen_op->translatedFormat('j F') }}</span>@endif
        </div>
        @if ($idee->notitie)<p class="klein">{{ $idee->notitie }}</p>@endif
      </div>
      <div class="idee-knoppen">
        @if ($idee->status === 'wacht')
          <form method="post" action="/ideeen/{{ $idee->id }}/status">@csrf<input type="hidden" name="status" value="klaar"><button class="knop knop-vol">Het is zover</button></form>
        @endif
        <form method="post" action="/ideeen/{{ $idee->id }}/status">@csrf<input type="hidden" name="status" value="vervallen"><button class="knop knop-licht">Weg</button></form>
      </div>
    </div>
  @empty
    <p class="leeg kaart">{{ $leeg }}</p>
  @endforelse
@endforeach

@if ($gedaan->isNotEmpty())
  <div class="sectie-kop"><h2>Afgerond</h2></div>
  <ul class="lijst kaart">
    @foreach ($gedaan as $idee)
      <li>
        <span class="lijst-datum">{{ $idee->updated_at->translatedFormat('j M') }}</span>
        <span>
          {{ $idee->titel }}
          @if ($idee->post)<a href="/posts/{{ $idee->post->id }}">naar de post</a>@elseif ($idee->status === 'vervallen')<span class="klein">weggezet</span>@endif
        </span>
      </li>
    @endforeach
  </ul>
@endif
@endsection

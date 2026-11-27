@extends('app')

@section('pagina')
<div class="pagina-kop">
  <h1>Overzicht</h1>
  <p class="sub">{{ ucfirst(now()->translatedFormat('l j F')) }}</p>
</div>

<form method="post" action="/werk" class="snel kaart" enctype="multipart/form-data">
  @csrf
  <label for="snel-titel" class="snel-label">Iets gedaan wat niet op deze pc gebeurde?</label>
  <div class="snel-rij">
    <input id="snel-titel" name="titel" required maxlength="255" placeholder="Bijvoorbeeld: klant bezocht, of een praatje gehouden">
    <input type="date" name="datum" value="{{ now()->toDateString() }}" aria-label="Datum">
    <button class="knop knop-vol">Toevoegen</button>
  </div>
  <label class="foto-kies">
    <input type="file" name="bestanden[]" accept="image/*,video/*" multiple
      onchange="this.nextElementSibling.nextElementSibling.textContent = this.files.length ? (this.files.length === 1 ? this.files[0].name : this.files.length + ' bestanden gekozen') : 'optioneel'">
    <span class="knop knop-licht">Foto of video toevoegen</span>
    <span class="foto-gekozen">optioneel</span>
  </label>
</form>

<div class="tellers">
  <a href="/werk?periode=7"><b>{{ $weekAantal }}</b><span>dingen gedaan deze week</span></a>
  <a href="/werk?periode=30"><b>{{ $maandAantal }}</b><span>in de laatste 30 dagen</span></a>
  <a href="/posts?status=concept"><b>{{ $aantalConcept }}</b><span>concepten om te lezen</span></a>
  <a href="/posts?status=gepost"><b>{{ $gepostMaand }}</b><span>gepost, laatste 30 dagen</span></a>
</div>

<div class="raster-2">
  <section>
    <div class="sectie-kop">
      <h2>Wacht op jou</h2>
      @if ($aantalConcept > 3)<a href="/posts?status=concept">Alle {{ $aantalConcept }} concepten</a>@endif
    </div>
    @forelse ($wachtend as $post)
      @include('post-rij', ['post' => $post])
    @empty
      <p class="leeg kaart">Geen concepten. Zodra Claude er een schrijft, staat hij hier.</p>
    @endforelse

    @if ($klaar->isNotEmpty())
      <div class="sectie-kop"><h2>Klaar om te posten</h2></div>
      @foreach ($klaar as $post)
        @include('post-rij', ['post' => $post])
      @endforeach
    @endif
  </section>

  <section>
    @if ($gepland->isNotEmpty())
      <div class="sectie-kop"><h2>Gepland</h2><a href="/posts?status=gepland">Alles</a></div>
      <ul class="lijst lijst-breed kaart">
        @foreach ($gepland as $post)
          <li><span class="lijst-datum">{{ $post->geplandLokaal()->translatedFormat('D j M') }}<br>{{ $post->geplandLokaal()->format('H:i') }}</span>
            <a href="/posts/{{ $post->id }}">{{ $post->haak ?: \Illuminate\Support\Str::limit($post->tekst, 80) }}</a></li>
        @endforeach
      </ul>
    @endif

    @if ($ideeenKlaar || $opvolgen->isNotEmpty())
      <div class="sectie-kop"><h2>Ideeën</h2><a href="/ideeen">Alle ideeën</a></div>
      <ul class="lijst kaart">
        @if ($ideeenKlaar)<li><span class="lijst-datum">Klaar</span><span>{{ $ideeenKlaar }} idee{{ $ideeenKlaar > 1 ? 'ën' : '' }} klaar om te schrijven</span></li>@endif
        @foreach ($opvolgen as $idee)
          <li><span class="lijst-datum">{{ $idee->opvolgen_op->translatedFormat('j M') }}</span><span>{{ $idee->titel }}</span></li>
        @endforeach
      </ul>
    @endif

    <div class="sectie-kop"><h2>Deze week per project</h2><a href="/werk?periode=7">Bekijk</a></div>
    <div class="kaart">
      @php $max = max(1, $weekProjecten->max() ?? 1); @endphp
      @forelse ($weekProjecten as $naam => $n)
        <a class="balk-rij" href="/werk?periode=7&project={{ urlencode($naam) }}">
          <span class="balk-naam">{{ $naam }}</span>
          <span class="balk"><span style="width: {{ round($n / $max * 100) }}%"></span></span>
          <span class="balk-n">{{ $n }}</span>
        </a>
      @empty
        <p class="leeg">Nog niets deze week.</p>
      @endforelse
    </div>

    <div class="sectie-kop"><h2>Laatst gedaan</h2><a href="/werk">Alles</a></div>
    <ul class="lijst kaart">
      @foreach ($laatste as $w)
        <li>
          <span class="lijst-datum">{{ $w->datum->translatedFormat('j M') }}</span>
          <span>@if ($w->project)<span class="label">{{ $w->project }}</span>@endif {{ $w->titel }}</span>
        </li>
      @endforeach
    </ul>
  </section>
</div>
@endsection

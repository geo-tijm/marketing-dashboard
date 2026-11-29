@extends('app')

@php $namen = \App\Http\Controllers\DashboardController::STATUS_NAMEN; $liKlaar = \App\Support\LinkedIn::klaar(); @endphp

@section('pagina')
<div class="kruimel">
  <a href="/posts?status={{ $post->status }}">&larr; {{ $namen[$post->status] }}</a>
  @if ($plek)
    <span class="kruimel-nav">
      @if ($vorige)<a href="/posts/{{ $vorige }}">Vorige</a>@endif
      <span>{{ $plek }} van {{ $totaal }}</span>
      @if ($volgende)<a href="/posts/{{ $volgende }}">Volgende</a>@endif
    </span>
  @endif
</div>

<div class="detail">
  <section>
    <div class="kaart">
      <div class="detail-meta">
        <span class="status status-{{ $post->status }}">{{ $namen[$post->status] }}</span>
        <span class="kanaal kanaal-li">LinkedIn</span>
        <span class="klein">{{ $post->created_at->translatedFormat('j F Y') }}</span>
      </div>
      @if ($post->haak)<h1 class="detail-haak">{{ $post->haak }}</h1>@endif
      @if ($post->notitie)<div class="notitie"><b>Even nakijken</b>{{ $post->notitie }}</div>@endif
      @if ($post->fout)<div class="notitie notitie-fout"><b>LinkedIn</b>{{ $post->fout }}</div>@endif

      <form method="post" action="/posts/{{ $post->id }}">
        @csrf @method('patch')
        <textarea id="tekst" name="tekst" rows="{{ min(26, max(10, substr_count($post->tekst, "\n") + 4)) }}">{{ $post->tekst }}</textarea>
        <div class="post-knoppen">
          <span class="klein" id="woorden"></span>
          <button type="button" class="knop knop-licht" data-kopieer="tekst">Kopieer tekst</button>
        </div>
        <label for="reactie" class="reactie-kop"><b>Eerste reactie</b> <span class="klein">Zet je direct na het posten onder je eigen post, meestal met de link.</span></label>
        <textarea id="reactie" name="eerste_reactie" rows="{{ min(8, max(3, substr_count((string) $post->eerste_reactie, "\n") + 2)) }}" placeholder="Bijvoorbeeld: Het hele onderzoek lees je hier: https://...">{{ $post->eerste_reactie }}</textarea>
        <div class="post-knoppen">
          <button class="knop knop-licht">Opslaan</button>
          <button type="button" class="knop knop-licht" data-kopieer="reactie">Kopieer reactie</button>
        </div>
      </form>
    </div>

    <div class="kaart actie-balk">
      @if ($post->status === 'concept')
        <form method="post" action="/posts/{{ $post->id }}/status">@csrf<input type="hidden" name="status" value="goedgekeurd"><input type="hidden" name="door" value="1"><button class="knop knop-vol">Goedkeuren</button></form>
        <form method="post" action="/posts/{{ $post->id }}/status">@csrf<input type="hidden" name="status" value="afgewezen"><input type="hidden" name="door" value="1"><button class="knop knop-licht">Niet posten</button></form>
        <span class="klein">Je gaat daarna door naar het volgende concept.</span>
      @elseif ($post->status === 'goedgekeurd')
        @if ($liKlaar)
          <form method="post" action="/posts/{{ $post->id }}/plaatsen" onsubmit="return confirm('Nu op LinkedIn zetten?')">@csrf<button class="knop knop-vol">Nu op LinkedIn zetten</button></form>
        @endif
        <form method="post" action="/posts/{{ $post->id }}/status">@csrf<input type="hidden" name="status" value="gepost"><button class="knop {{ $liKlaar ? 'knop-licht' : 'knop-vol' }}">Ik heb hem zelf gepost</button></form>
        <form method="post" action="/posts/{{ $post->id }}/status">@csrf<input type="hidden" name="status" value="concept"><button class="knop knop-licht">Terug naar concept</button></form>
      @elseif ($post->status === 'gepland')
        <span class="klein">Gepland op <b>{{ $post->geplandLokaal()->translatedFormat('l j F \o\m H:i') }}</b>.
          {{ $post->automatisch ? 'Het dashboard zet hem dan op LinkedIn.' : 'Daarna staat hij vanzelf bij Gepost.' }}</span>
        <form method="post" action="/posts/{{ $post->id }}/status">@csrf<input type="hidden" name="status" value="goedgekeurd"><button class="knop knop-licht">Niet meer gepland</button></form>
      @else
        <form method="post" action="/posts/{{ $post->id }}/status">@csrf<input type="hidden" name="status" value="concept"><button class="knop knop-licht">Terug naar concept</button></form>
        @if ($post->gepost_op)<span class="klein">Gepost op {{ $post->gepost_op->translatedFormat('j F Y') }}</span>@endif
        @if ($post->extern_url)<a class="knop knop-licht" href="{{ $post->extern_url }}" target="_blank" rel="noopener">Bekijk op LinkedIn</a>@endif
      @endif
    </div>

    @if ($post->status === 'gepost')
      @php $cijfers = \App\Models\Resultaat::where('kanaal', 'linkedin')->where('post_id', $post->id)->first(); @endphp
      <form method="post" action="/posts/{{ $post->id }}/resultaat" class="kaart cijfers-balk" id="cijfers">
        @csrf
        <p><b>Cijfers van LinkedIn</b> <span class="klein">Uit de statistieken onder je post.@if ($cijfers) Laatst ingevuld op {{ $cijfers->gemeten_op->timezone('Europe/Amsterdam')->translatedFormat('j M') }}.@endif</span></p>
        <div class="cijfers-velden">
          <label>Weergaven <input type="number" min="0" name="weergaven" value="{{ $cijfers?->weergaven }}"></label>
          <label>Reacties <input type="number" min="0" name="likes" value="{{ $cijfers?->likes }}"></label>
          <label>Opmerkingen <input type="number" min="0" name="opmerkingen" value="{{ $cijfers?->opmerkingen }}"></label>
          <label>Reposts <input type="number" min="0" name="gedeeld" value="{{ $cijfers?->gedeeld }}"></label>
        </div>
        <div><button class="knop knop-licht">Bewaren</button></div>
      </form>
    @endif

    @if (! in_array($post->status, ['afgewezen', 'gepost']))
      <form method="post" action="/posts/{{ $post->id }}/plan" class="kaart plan-balk">
        @csrf
        @if ($liKlaar)
          <label for="gepland_op"><b>{{ $post->status === 'gepland' ? 'Ander moment' : 'Inplannen' }}</b>
            <span class="klein">Kies wanneer hij live gaat.</span></label>
          <label class="vinkje"><input type="checkbox" name="automatisch" value="1" @checked($post->status !== 'gepland' || $post->automatisch)> <span>Het dashboard plaatst hem</span></label>
        @else
          <label for="gepland_op"><b>{{ $post->status === 'gepland' ? 'Ander moment' : 'Ingepland op LinkedIn?' }}</b>
            <span class="klein">Zet hier wanneer hij live gaat.</span></label>
        @endif
        <input type="datetime-local" id="gepland_op" name="gepland_op" required
          value="{{ ($post->geplandLokaal() ?? now('Europe/Amsterdam')->addDay()->setTime(8, 30))->format('Y-m-d\TH:i') }}">
        <button class="knop {{ $post->status === 'goedgekeurd' ? 'knop-vol' : 'knop-licht' }}">{{ $post->status === 'gepland' ? 'Wijzig' : 'Gepland' }}</button>
      </form>
    @endif
  </section>

  <aside>
    @if ($post->media->isNotEmpty())
      <div class="kaart">
        <div class="sectie-kop"><h2>Beelden</h2>
          @if ($post->media->count() > 1)<span class="klein">{{ $post->media->where('soort', 'afbeelding')->count() }} slides</span>@endif
        </div>
        <div class="detail-beelden">
          @foreach ($post->media as $m)
            @if ($m->soort === 'afbeelding')
              <a href="/media/{{ $m->id }}" target="_blank"><img src="/media/{{ $m->id }}" alt="Slide {{ $loop->iteration }}"></a>
            @elseif ($m->soort === 'video')
              <video src="/media/{{ $m->id }}" controls preload="metadata"></video>
            @endif
          @endforeach
        </div>
        <div class="post-knoppen">
          @php
            // Bij een carrousel is de PDF wat je op LinkedIn zet; de losse slides zijn alleen voorbeeld
            $pdf = $post->media->firstWhere('soort', 'document');
            $knoppen = $pdf ? collect([$pdf]) : $post->media;
          @endphp
          @foreach ($knoppen as $m)
            <a class="knop {{ $loop->first ? 'knop-vol' : 'knop-licht' }}" href="/media/{{ $m->id }}/download">
              {{ $m->soort === 'document' ? 'Carrousel (PDF) downloaden' : ($m->soort === 'video' ? 'Video downloaden' : ($knoppen->count() > 1 ? 'Beeld '.$loop->iteration.' downloaden' : 'Beeld downloaden')) }}
            </a>
          @endforeach
          @if ($pdf)<span class="klein">Op LinkedIn: Document toevoegen, dan zie je hem als carrousel.</span>@endif
        </div>
        @php
          $naarMap = $knoppen->values()->map(fn ($m) => [
            'url' => '/media/'.$m->id.'/download',
            'naam' => 'post-'.$post->id.'-'.($m->volgorde + 1).'.'.pathinfo($m->pad, PATHINFO_EXTENSION),
          ]);
        @endphp
        <div class="post-knoppen naar-map">
          <button type="button" class="knop knop-vol" id="naar-map" data-bestanden='@json($naarMap)'>In mijn map zetten</button>
          <button type="button" class="knop knop-licht knop-klein" id="andere-map">Andere map</button>
          <span class="klein" id="map-melding">Zet de bestanden in je vaste map, klaar om naar LinkedIn te slepen.</span>
        </div>
      </div>
    @endif

    @if ($post->werkItem)
      <div class="kaart">
        <div class="sectie-kop"><h2>Waar het over gaat</h2></div>
        <p class="klein">{{ ucfirst($post->werkItem->datum->translatedFormat('l j F')) }}</p>
        <p>@if ($post->werkItem->project)<span class="label">{{ $post->werkItem->project }}</span>@endif <strong>{{ $post->werkItem->titel }}</strong></p>
        @if ($post->werkItem->samenvatting)<p class="klein">{{ $post->werkItem->samenvatting }}</p>@endif
      </div>
    @endif
  </aside>
</div>

<script>
(function () {
  var t = document.getElementById('tekst'), w = document.getElementById('woorden');
  function tel() { var n = t.value.trim().split(/\s+/).filter(Boolean).length; w.textContent = n + ' woorden · ' + t.value.length + ' tekens'; }
  t.addEventListener('input', tel); tel();
})();

// Bestanden van deze post in een vaste map op deze pc zetten (Chrome/Edge: File System Access).
// De map kies je één keer; de keuze wordt in deze browser onthouden. Eerdere post-bestanden
// (namen die met "post-" beginnen) gaan eerst weg, andere bestanden in de map blijven staan.
(function () {
  var knop = document.getElementById('naar-map');
  if (!knop) return;
  var melding = document.getElementById('map-melding');
  if (!window.showDirectoryPicker) {
    knop.disabled = true;
    melding.textContent = 'Dit werkt in Chrome of Edge.';
    return;
  }
  function db() {
    return new Promise(function (ok, fout) {
      var r = indexedDB.open('marketing', 1);
      r.onupgradeneeded = function () { r.result.createObjectStore('instellingen'); };
      r.onsuccess = function () { ok(r.result); };
      r.onerror = function () { fout(r.error); };
    });
  }
  async function bewaar(map) {
    var d = await db();
    await new Promise(function (ok) { var tx = d.transaction('instellingen', 'readwrite'); tx.objectStore('instellingen').put(map, 'map'); tx.oncomplete = ok; });
  }
  async function lees() {
    try {
      var d = await db();
      return await new Promise(function (ok) { var r = d.transaction('instellingen').objectStore('instellingen').get('map'); r.onsuccess = function () { ok(r.result || null); }; r.onerror = function () { ok(null); }; });
    } catch (e) { return null; }
  }
  async function kiesMap() {
    var map = await window.showDirectoryPicker({ id: 'linkedin', mode: 'readwrite', startIn: 'pictures' });
    await bewaar(map);
    return map;
  }
  async function zetInMap(nieuweMap) {
    var map = nieuweMap ? null : await lees();
    if (map && (await map.requestPermission({ mode: 'readwrite' })) !== 'granted') map = null;
    if (!map) map = await kiesMap();
    melding.textContent = 'Bezig...';
    var weg = [];
    for await (var [naam, item] of map.entries()) {
      if (item.kind === 'file' && /^post-/.test(naam)) weg.push(naam);
    }
    for (var n of weg) await map.removeEntry(n);
    var bestanden = JSON.parse(knop.dataset.bestanden);
    for (var b of bestanden) {
      var antwoord = await fetch(b.url, { credentials: 'same-origin' });
      if (!antwoord.ok) throw new Error('Kon ' + b.naam + ' niet ophalen');
      var bestand = await map.getFileHandle(b.naam, { create: true });
      var schrijf = await bestand.createWritable();
      await schrijf.write(await antwoord.blob());
      await schrijf.close();
    }
    melding.textContent = bestanden.length + (bestanden.length === 1 ? ' bestand staat' : ' bestanden staan') + ' in de map "' + map.name + '". Sleep ze naar LinkedIn.';
  }
  function fout(e) { if (e && e.name === 'AbortError') { melding.textContent = 'Geen map gekozen.'; return; } melding.textContent = 'Mislukt: ' + (e && e.message || e); }
  knop.addEventListener('click', function () { zetInMap(false).catch(fout); });
  document.getElementById('andere-map').addEventListener('click', function () { zetInMap(true).catch(fout); });
})();
</script>
@endsection

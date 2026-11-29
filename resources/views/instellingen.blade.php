@extends('app')

@section('pagina')
<h1>Instellingen</h1>

<form method="post" action="/instellingen" enctype="multipart/form-data" class="instellingen">
  @csrf
  @if ($welkom)
    <div class="kaart welkom">
      <h2>Welkom</h2>
      <p>Nog één stap. Vertel wie je bent en hoe je schrijft. Claude leest dit voordat het een post voor je maakt. Alles kun je later hier aanpassen.</p>
    </div>
  @endif
  @if ($errors->any())<p class="fout">{{ $errors->first() }}</p>@endif

  <section class="kaart">
    <h2>Naam en huisstijl</h2>
    <label>Je naam <input name="naam" value="{{ old('naam', auth()->user()->name) }}" required maxlength="100" autocomplete="name"></label>
    <label>Naam van het dashboard <span class="klein">(bijvoorbeeld je bedrijfsnaam)</span>
      <input name="merknaam" value="{{ old('merknaam', $i['merknaam']) }}" required maxlength="60"></label>
    <label>Hoofdkleur
      <span class="kleur-rij">
        <input type="color" id="kleur-kiezer" value="{{ old('kleur', $i['kleur']) }}" aria-label="Kies een kleur">
        <input type="text" id="kleur" name="kleur" value="{{ old('kleur', $i['kleur']) }}" required pattern="#[0-9a-fA-F]{6}" maxlength="7">
      </span>
      <span class="klein">Is de kleur te licht voor leesbare tekst, dan maakt het dashboard hem iets donkerder.</span>
    </label>
    <label>Logo <span class="klein">(PNG, JPG of WebP, hoogstens 1 MB)</span>
      @if ($i['logo'])<img class="logo-voorbeeld" src="/logo?v={{ md5($i['logo']) }}" alt="Huidig logo">@endif
      <input type="file" name="logo" accept="image/png,image/jpeg,image/webp">
    </label>
    @if ($i['logo'])<label class="vinkje"><input type="checkbox" name="logo_weg" value="1"> <span>Logo weghalen</span></label>@endif
  </section>

  <section class="kaart">
    <h2>Zo schrijf je</h2>
    <label>Wie ben je en wat doe je?
      <textarea name="over" maxlength="3000" placeholder="Bijvoorbeeld: installatiebedrijf met acht monteurs. We plaatsen warmtepompen, zonnepanelen en cv-ketels.">{{ old('over', $i['over']) }}</textarea></label>
    <label>Voor wie schrijf je?
      <textarea name="doelgroep" maxlength="1000" placeholder="Bijvoorbeeld: huiseigenaren in de regio die willen verduurzamen, en bedrijven met een eigen pand.">{{ old('doelgroep', $i['doelgroep']) }}</textarea></label>
    <label>Schrijfregels <span class="klein">(toon, wat wel en wat niet)</span>
      <textarea name="schrijfregels" maxlength="5000" placeholder="Bijvoorbeeld: korte zinnen. Je en jij. Geen emoji's en geen hashtags. Nooit klantnamen noemen zonder toestemming.">{{ old('schrijfregels', $i['schrijfregels']) }}</textarea></label>
    <label>Een post die goed bij je past <span class="klein">(mag leeg)</span>
      <textarea name="voorbeeld" maxlength="5000">{{ old('voorbeeld', $i['voorbeeld']) }}</textarea></label>
  </section>

  <div><button class="knop knop-vol">{{ $welkom ? 'Klaar, naar mijn dashboard' : 'Bewaren' }}</button></div>
</form>

@php $li = \App\Support\LinkedIn::koppeling(); @endphp
<section class="kaart instellingen-los" id="linkedin">
  <h2>LinkedIn</h2>
  @error('linkedin')<p class="fout">{{ $message }}</p>@enderror
  @if (! \App\Support\LinkedIn::ingesteld())
    <p>Om vanuit het dashboard op LinkedIn te plaatsen, maak je een eigen app op developer.linkedin.com met de producten <b>Share on LinkedIn</b> en <b>Sign In with LinkedIn using OpenID Connect</b>.</p>
    <p>Zet bij de app deze redirect-URL: <code>{{ \App\Support\LinkedIn::terugUrl() }}</code></p>
    <p class="klein">Zet daarna LINKEDIN_CLIENT_ID en LINKEDIN_CLIENT_SECRET in .env. Zonder koppeling werkt alles ook: dan kopieer je de tekst en plaats je zelf.</p>
  @elseif (! $li)
    <p>Nog niet gekoppeld. Na het koppelen kan het dashboard (en Claude) posts op je profiel zetten, meteen of op een gepland moment.</p>
    <p><a class="knop knop-vol" href="/linkedin/koppelen">Koppel LinkedIn</a></p>
  @else
    <p>Gekoppeld met <b>{{ $li->naam ?: 'je profiel' }}</b>.
      @if ($li->verlopen()) <b class="fout">De koppeling is verlopen.</b>
      @else Geldig tot {{ $li->verloopt_op->timezone('Europe/Amsterdam')->translatedFormat('j F Y') }} (nog {{ $li->dagenGeldig() }} dagen).
      @endif</p>
    <p class="klein">LinkedIn geeft een koppeling van 60 dagen. Daarna koppel je opnieuw; het dashboard waarschuwt je een week van tevoren.</p>
    <div class="post-knoppen">
      <a class="knop {{ $li->verlopen() || $li->dagenGeldig() <= config('marketing.linkedin.waarschuw_dagen') ? 'knop-vol' : 'knop-licht' }}" href="/linkedin/koppelen">Opnieuw koppelen</a>
      <form method="post" action="/linkedin/ontkoppelen">@csrf<button class="knop knop-licht">Ontkoppelen</button></form>
    </div>
  @endif
</section>

@php
  $meta = \App\Support\Meta::koppeling();
  $metaEnv = ! $meta && config('marketing.meta.token') && config('marketing.meta.page_id');
  $keuze = session('meta_keuze');
  $controle = session('meta_controle');
@endphp
<section class="kaart instellingen-los" id="meta">
  <h2>Instagram en Facebook</h2>
  @error('meta')<p class="fout">{{ $message }}</p>@enderror

  @if ($meta)
    <p>Gekoppeld met de Facebookpagina <b>{{ $meta->naam }}</b>@if ($meta->extra['instagram'] ?? null) en Instagram <b>{{ '@'.$meta->extra['instagram'] }}</b>@endif.</p>
    @unless ($meta->extra['instagram'] ?? null)<p class="fout">Aan deze pagina hangt geen Instagram-account. Plaatsen op Facebook werkt wel; voor Instagram koppel je eerst een zakelijk Instagram-account aan de pagina.</p>@endunless
  @elseif ($metaEnv)
    <p>Gekoppeld via .env (META_TOKEN en META_PAGE_ID). Je kunt hieronder ook een koppeling maken; die gaat dan voor.</p>
  @endif

  @if ($controle)
    <div class="notitie {{ $controle['ok'] ? '' : 'notitie-fout' }}">
      <b>{{ $controle['ok'] ? 'Alles in orde' : 'Niet alles in orde' }}</b>
      Pagina: {{ $controle['pagina'] ?? 'onbekend' }} · Instagram: {{ $controle['instagram'] ? '@'.$controle['instagram'] : 'geen' }}
      @if (! empty($controle['ontbreekt']))<br>Ontbrekende rechten: {{ implode(', ', $controle['ontbreekt']) }}@endif
    </div>
  @endif

  @if ($keuze)
    <form method="post" action="/meta-koppeling/pagina" class="meta-keuze">
      @csrf
      <p><b>Kies je pagina</b></p>
      @foreach ($keuze as $p)
        <label class="vinkje"><input type="radio" name="pagina" value="{{ $p['id'] }}" @checked($loop->first) required>
          <span>{{ $p['naam'] }} <span class="klein">{{ $p['instagram'] ? 'Instagram @'.$p['instagram'] : 'geen Instagram' }}</span></span></label>
      @endforeach
      <div><button class="knop knop-vol">Deze pagina koppelen</button></div>
    </form>
  @elseif (! $meta)
    <details @if (! $metaEnv) open @endif>
      <summary><b>Zo koppel je</b></summary>
      <ol class="stappen">
        <li>Ga naar business.facebook.com, Instellingen, Gebruikers, <b>Systeemgebruikers</b>, en maak er een aan (rol: medewerker).</li>
        <li>Geef hem bij <b>Items toewijzen</b> je Facebookpagina, met volledige controle.</li>
        <li>Klik op <b>Token genereren</b>, kies je app (of maak er eerst een op developers.facebook.com, type Zakelijk) en vink aan:
          pages_show_list, pages_read_engagement, pages_manage_posts, instagram_basic, instagram_content_publish, en voor de resultaten ook instagram_manage_insights en read_insights. Kies "Nooit verlopen".</li>
        <li>Plak de sleutel hieronder.</li>
      </ol>
    </details>
    <form method="post" action="/meta-koppeling" class="meta-sleutel">
      @csrf
      <label>Sleutel van de systeemgebruiker <input type="password" name="token" required autocomplete="off" spellcheck="false"></label>
      <label>Pagina-ID <span class="klein">(alleen nodig als je pagina niet in de lijst verschijnt)</span> <input name="pagina" inputmode="numeric" pattern="[0-9]+" autocomplete="off"></label>
      <div><button class="knop knop-vol">Controleren en koppelen</button></div>
    </form>
  @endif

  @if ($meta || $metaEnv)
    <div class="post-knoppen">
      <form method="post" action="/meta-koppeling/controleer">@csrf<button class="knop knop-licht">Koppeling controleren</button></form>
      @if ($meta)<form method="post" action="/meta-koppeling/ontkoppelen" onsubmit="return confirm('Meta ontkoppelen? De wachtrij wordt dan niet meer geplaatst.')">@csrf<button class="knop knop-licht">Ontkoppelen</button></form>@endif
    </div>
    <p class="klein">Geplaatst wordt er door de geplande taak op de server, elke 10 minuten (zie de README).</p>
  @endif
</section>

@php
  $mcpUrl = url('/api/mcp');
  $desktop = json_encode(['mcpServers' => ['marketing' => [
      'command' => 'npx',
      'args' => ['-y', 'mcp-remote', $mcpUrl, '--header', 'Authorization:${AUTH}'],
      'env' => ['AUTH' => 'Bearer JOUW_SLEUTEL'],
  ]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
@endphp
<section class="kaart instellingen-los" id="claude">
  <h2>Claude koppelen</h2>
  <p>Met deze koppeling (MCP) leest Claude je schrijfregels, zet het posts klaar en plaatst het op LinkedIn, Instagram en Facebook als jij dat zegt.</p>
  <p class="klein">JOUW_SLEUTEL is de MARKETING_API_TOKEN uit .env op de server. Deel hem met niemand: wie hem heeft, kan namens jou plaatsen.</p>

  <p><b>Claude Code</b> <span class="klein">(in een terminal)</span></p>
  <pre class="code-blok">claude mcp add --transport http --scope user marketing {{ $mcpUrl }} --header "Authorization: Bearer JOUW_SLEUTEL"</pre>

  <p><b>Claude Desktop</b> <span class="klein">(Instellingen, Ontwikkelaar, Config bewerken; Node.js nodig)</span></p>
  <pre class="code-blok">{{ $desktop }}</pre>
  <p class="klein">Start Claude daarna opnieuw en vraag bijvoorbeeld: "Lees over_mij en schrijf een LinkedIn-post over wat ik deze week deed."</p>
</section>

<script>
  (() => {
    const kiezer = document.getElementById('kleur-kiezer');
    const veld = document.getElementById('kleur');
    kiezer.addEventListener('input', () => { veld.value = kiezer.value; });
    veld.addEventListener('input', () => { if (/^#[0-9a-fA-F]{6}$/.test(veld.value)) kiezer.value = veld.value; });
  })();
</script>
@endsection

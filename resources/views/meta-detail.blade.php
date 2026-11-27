@extends('app')

@section('pagina')
<div class="kruimel"><a href="/meta?filter={{ in_array($post->status, ['wachtrij', 'bezig']) ? 'wachtrij' : $post->status }}">&larr; Instagram &amp; Facebook</a></div>

<div class="detail">
  <section>
    <div class="kaart">
      <div class="detail-meta">
        @if ($post->instagram)<span class="kanaal kanaal-ig">Instagram</span>@endif
        @if ($post->facebook)<span class="kanaal kanaal-fb">Facebook</span>@endif
        <span class="label">{{ \App\Models\MetaPost::STATUSSEN[$post->status] }}</span>
        <span class="klein">{{ $post->soort }}</span>
      </div>
      <h1 class="detail-haak">{{ $post->onderwerp }}</h1>
      @if ($post->fout)<div class="notitie"><b>Wat er misging</b>{{ $post->fout }}</div>@endif

      <form method="post" action="/meta/{{ $post->id }}">
        @csrf @method('patch')
        <textarea name="tekst" rows="{{ min(18, max(8, substr_count($post->tekst, "\n") + 3)) }}">{{ $post->tekst }}</textarea>
        <div class="meta-opties">
          <label><input type="checkbox" name="instagram" value="1" @checked($post->instagram)> Instagram</label>
          <label><input type="checkbox" name="facebook" value="1" @checked($post->facebook)> Facebook</label>
          <label>Moment <input type="datetime-local" name="gepland_op" value="{{ $post->geplandLokaal()?->format('Y-m-d\TH:i') }}"></label>
        </div>
        <div class="post-knoppen"><button class="knop knop-licht">Opslaan</button></div>
      </form>
    </div>

    <div class="kaart actie-balk">
      @if ($post->status === 'wachtrij')
        <form method="post" action="/meta/{{ $post->id }}/overslaan">@csrf<button class="knop knop-licht">Overslaan</button></form>
        <form method="post" action="/meta/{{ $post->id }}/nu" onsubmit="return confirm('Nu meteen plaatsen?')">@csrf<button class="knop knop-vol">Nu plaatsen</button></form>
        <span class="klein">Anders gaat hij vanzelf op {{ $post->geplandLokaal()?->translatedFormat('l j F \o\m H:i') }}.</span>
      @elseif ($post->status === 'mislukt')
        <form method="post" action="/meta/{{ $post->id }}/nu">@csrf<button class="knop knop-vol">Opnieuw proberen</button></form>
        <form method="post" action="/meta/{{ $post->id }}/overslaan">@csrf<button class="knop knop-licht">Overslaan</button></form>
      @elseif ($post->status === 'overgeslagen')
        <form method="post" action="/meta/{{ $post->id }}/terugzetten">@csrf<button class="knop knop-licht">Terug in de wachtrij</button></form>
      @elseif ($post->status === 'geplaatst')
        <span class="klein">Geplaatst op {{ $post->geplaatst_op?->copy()->timezone('Europe/Amsterdam')->translatedFormat('j F Y \o\m H:i') }}</span>
        @if ($post->ig_url)<a class="knop knop-licht" href="{{ $post->ig_url }}" target="_blank" rel="noopener">Bekijk op Instagram</a>@endif
        @if ($post->fb_url)<a class="knop knop-licht" href="{{ $post->fb_url }}" target="_blank" rel="noopener">Bekijk op Facebook</a>@endif
      @else
        <span class="klein">Wordt geplaatst...</span>
      @endif
    </div>
  </section>

  <aside>
    <div class="kaart">
      <div class="sectie-kop"><h2>Beelden</h2><span class="klein">{{ $post->media->count() }}</span></div>
      <div class="detail-beelden">
        @foreach ($post->media as $m)
          @if ($m->soort === 'video')
            <video src="{{ $m->openbareUrl() }}" controls preload="metadata"></video>
          @else
            <a href="{{ $m->openbareUrl() }}" target="_blank"><img src="{{ $m->openbareUrl() }}" alt="Beeld {{ $loop->iteration }}"></a>
          @endif
        @endforeach
      </div>
    </div>
  </aside>
</div>
@endsection

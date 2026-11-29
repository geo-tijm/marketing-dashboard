@extends('layout')

@php
  $pad = request()->path();
  $nav = [
    ['/', 'Overzicht', $pad === '/', null],
    ['/werk', 'Wat ik deed', str_starts_with($pad, 'werk'), null],
    ['/ideeen', 'Ideeën', str_starts_with($pad, 'ideeen'), \App\Models\Idee::where('status', 'klaar')->count() ?: null],
    ['/posts', 'LinkedIn', str_starts_with($pad, 'posts'), \App\Models\Post::where('status', 'concept')->count() ?: null],
    ['/resultaten', 'Resultaten', str_starts_with($pad, 'resultaten'), null],
    ['/meta', 'Instagram & Facebook', str_starts_with($pad, 'meta'), \App\Models\MetaPost::where('status', 'mislukt')->count() ?: null],
    ['/instellingen', 'Instellingen', str_starts_with($pad, 'instellingen'), null],
  ];
@endphp

@section('inhoud')
<div class="schil">
  <aside class="zij">
    <div class="zij-merk">
      @if ($huisstijl['logo'])<img class="zij-logo" src="/logo" alt="">@else<span class="merkteken" aria-hidden="true">{{ mb_strtoupper(mb_substr($huisstijl['merknaam'], 0, 1)) }}</span>@endif
      <span class="zij-namen"><span class="kop-naam">{{ $huisstijl['merknaam'] }}</span>
      <span class="zij-sub">Marketing</span></span>
    </div>
    <nav class="menu">
      @foreach ($nav as [$href, $naam, $actief, $badge])
        <a href="{{ $href }}" @class(['menu-item', 'actief' => $actief])>
          <span class="menu-naam">@include('icoon', ['naam' => $href])<span>{{ $naam }}</span></span>
          @if ($badge)<span class="badge" title="Concepten die op je wachten">{{ $badge }}</span>@endif
        </a>
      @endforeach
    </nav>
    <div class="zij-uit zij-onder">
      <a href="/account" class="link-knop">Account</a>
      <form method="post" action="/uitloggen">@csrf<button class="link-knop">Uitloggen</button></form>
    </div>
  </aside>

  <main class="hoofd">
    @if (session('melding'))<p class="melding">{{ session('melding') }}</p>@endif
    @php $liK = \App\Support\LinkedIn::koppeling(); @endphp
    @if ($liK && $liK->dagenGeldig() <= config('marketing.linkedin.waarschuw_dagen') && ! request()->is('instellingen'))
      <p class="melding melding-let-op">
        @if ($liK->verlopen()) De koppeling met LinkedIn is verlopen. Geplande posts worden niet geplaatst.
        @else De koppeling met LinkedIn verloopt over {{ $liK->dagenGeldig() }} {{ $liK->dagenGeldig() === 1 ? 'dag' : 'dagen' }}.
        @endif
        <a href="/linkedin/koppelen">Opnieuw koppelen</a>
      </p>
    @endif
    @yield('pagina')
  </main>
</div>

<script>
document.querySelectorAll('[data-kopieer]').forEach(function (knop) {
  knop.addEventListener('click', function () {
    var tekst = document.getElementById(knop.dataset.kopieer).value;
    navigator.clipboard.writeText(tekst).then(function () {
      var oud = knop.textContent; knop.textContent = 'Gekopieerd';
      setTimeout(function () { knop.textContent = oud; }, 1500);
    });
  });
});
</script>
@endsection

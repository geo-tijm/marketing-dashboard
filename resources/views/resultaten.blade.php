@extends('app')

@php
  $getal = fn ($v) => $v === null ? '–' : number_format($v, 0, ',', '.');
  $kanaalLabel = ['linkedin' => 'LinkedIn', 'instagram' => 'Instagram', 'facebook' => 'Facebook'];
@endphp

@section('pagina')
<div class="pagina-kop">
  <h1>Resultaten</h1>
  <p class="sub">Wat je posts deden. Instagram en Facebook worden een paar keer per dag vanzelf bijgewerkt; de cijfers van LinkedIn vul je bij de post zelf in.</p>
</div>

<div class="chips resultaat-chips">
  @foreach (\App\Http\Controllers\ResultatenController::PERIODES as $sleutel => $naam)
    <a href="/resultaten?periode={{ $sleutel }}" @class(['chip', 'actief' => $periode === (string) $sleutel])>{{ $naam }}</a>
  @endforeach
</div>

<div class="tellers resultaat-tellers">
  @foreach ($kanalen as $kanaal => $k)
    <div class="resultaat-kanaal">
      <span class="kanaal kanaal-{{ ['linkedin' => 'li', 'instagram' => 'ig', 'facebook' => 'fb'][$kanaal] }}">{{ $k['naam'] }}</span>
      <b>{{ $getal($k['interacties']) }}</b>
      <span>likes, opmerkingen, gedeeld en bewaard</span>
      <span class="klein">
        {{ $k['posts'] }} {{ $k['posts'] === 1 ? 'post' : 'posts' }}@if ($k['heeftWeergaven']) · {{ $getal($k['weergaven']) }} weergaven @endif
        @if ($k['posts'] > $k['gemeten']) · {{ $k['posts'] - $k['gemeten'] }} zonder cijfers @endif
      </span>
    </div>
  @endforeach
</div>

@if ($teMeten)
  <p class="melding melding-let-op">Bij {{ $teMeten }} LinkedIn-{{ $teMeten === 1 ? 'post' : 'posts' }} staan nog geen cijfers. Open de post en vul ze in vanuit de statistieken op LinkedIn.</p>
@endif

@if ($best->isNotEmpty())
  <div class="sectie-kop"><h2>Best gelopen</h2></div>
  <ol class="kaart lijst resultaat-best">
    @foreach ($best as $r)
      <li>
        <span class="kanaal kanaal-{{ ['linkedin' => 'li', 'instagram' => 'ig', 'facebook' => 'fb'][$r['kanaal']] }}">{{ $kanaalLabel[$r['kanaal']] }}</span>
        <a href="{{ $r['link'] }}">{{ $r['titel'] }}</a>
        <b>{{ $getal($r['resultaat']->interacties()) }}</b>
      </li>
    @endforeach
  </ol>
@endif

<div class="sectie-kop"><h2>Alle posts</h2>
  <form method="post" action="/resultaten/nu">@csrf<button class="link-knop">Nu bijwerken</button></form>
</div>
@if ($rijen->isEmpty())
  <p class="leeg kaart">In deze periode is er nog niets geplaatst.</p>
@else
  <div class="kaart resultaat-tabel-kaart">
    <table class="resultaat-tabel">
      <thead><tr><th>Datum</th><th>Kanaal</th><th>Post</th><th class="rechts">Weergaven</th><th class="rechts">Bereik</th><th class="rechts">Likes</th><th class="rechts">Opmerkingen</th><th class="rechts">Gedeeld</th><th class="rechts">Bewaard</th></tr></thead>
      <tbody>
        @foreach ($rijen as $r)
          @php $c = $r['resultaat']; @endphp
          <tr>
            <td>{{ $r['op']?->timezone('Europe/Amsterdam')->translatedFormat('j M') }}</td>
            <td><span class="kanaal kanaal-{{ ['linkedin' => 'li', 'instagram' => 'ig', 'facebook' => 'fb'][$r['kanaal']] }}">{{ $kanaalLabel[$r['kanaal']] }}</span></td>
            <td><a href="{{ $r['link'] }}">{{ $r['titel'] }}</a>
              @if (! $c && $r['kanaal'] === 'linkedin') <span class="klein">· <a href="{{ $r['link'] }}#cijfers">cijfers invullen</a></span>@endif</td>
            @foreach (\App\Models\Resultaat::CIJFERS as $veld)
              <td class="rechts">{{ $c ? $getal($c->$veld) : '' }}</td>
            @endforeach
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
  <p class="klein">@if ($laatst) Instagram en Facebook laatst bijgewerkt op {{ $laatst->translatedFormat('j M H:i') }}. @endif Weergaven en bereik van Instagram komen mee als de sleutel van Meta het recht instagram_manage_insights heeft.</p>
@endif
@endsection

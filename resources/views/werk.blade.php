@extends('app')

@section('pagina')
<div class="pagina-kop">
  <h1>Wat ik deed</h1>
  <p class="sub">Aangevuld door Claude, en door jou met Snel toevoegen op het overzicht.</p>
</div>

<div class="filters">
  <div class="tabs">
    @foreach (\App\Http\Controllers\DashboardController::PERIODES as $sleutel => $naam)
      <a href="/werk?periode={{ $sleutel }}{{ $project ? '&project='.urlencode($project) : '' }}" @class(['tab', 'actief' => $periode === (string) $sleutel])>{{ $naam }}</a>
    @endforeach
  </div>
  <div class="chips">
    <a href="/werk?periode={{ $periode }}" @class(['chip', 'actief' => ! $project])>Alle projecten <span>{{ $projecten->sum() }}</span></a>
    @foreach ($projecten as $naam => $n)
      <a href="/werk?periode={{ $periode }}&project={{ urlencode($naam) }}" @class(['chip', 'actief' => $project === $naam])>{{ $naam }} <span>{{ $n }}</span></a>
    @endforeach
  </div>
</div>

@forelse ($werk as $dag => $items)
  <div class="dag">
    <h3>{{ ucfirst(\Illuminate\Support\Carbon::parse($dag)->translatedFormat('l j F')) }}</h3>
    <ul>
      @foreach ($items as $w)
        <li class="kaart werk-item">
          <div class="werk-kop">
            @if ($w->project)<span class="label">{{ $w->project }}</span>@endif
            <strong>{{ $w->titel }}</strong>
            @if ($w->bron === 'handmatig')<span class="klein">zelf toegevoegd</span>@endif
          </div>
          @if ($w->samenvatting)<p>{{ $w->samenvatting }}</p>@endif
          @if ($w->bijlagen->isNotEmpty())
            <div class="bijlagen">
              @foreach ($w->bijlagen as $b)
                <a href="/bijlagen/{{ $b->id }}" target="_blank">
                  @if ($b->soort === 'video')<video src="/bijlagen/{{ $b->id }}" muted preload="metadata"></video>@else<img src="/bijlagen/{{ $b->id }}" alt="">@endif
                </a>
              @endforeach
            </div>
          @endif
          @foreach ($w->posts as $p)
            <a class="werk-post" href="/posts/{{ $p->id }}">Post: {{ \Illuminate\Support\Str::limit($p->haak, 80) }} <span class="status status-{{ $p->status }}">{{ \App\Http\Controllers\DashboardController::STATUS_NAMEN[$p->status] }}</span></a>
          @endforeach
        </li>
      @endforeach
    </ul>
  </div>
@empty
  <p class="leeg kaart">Niets in deze periode.</p>
@endforelse
@endsection

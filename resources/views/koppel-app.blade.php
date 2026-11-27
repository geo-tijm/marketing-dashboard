@extends('layout')

@section('inhoud')
<main class="inlog">
  <form method="post" action="/inloggen/app" class="kaart inlog-kaart">
    @csrf
    <h1>App koppelen</h1>
    <p class="leeg">Inloggen gaat voortaan met je wachtwoord en een code uit een authenticator-app op je telefoon.</p>
    @error('code')<p class="fout">{{ $message }}</p>@enderror
    <ol class="stappen">
      <li>Voeg in de app een account toe en kies voor <strong>sleutel invoeren</strong>.</li>
      <li>Vul bij de naam <strong>{{ \App\Support\Totp::UITGEVER }}</strong> in en neem deze sleutel over:
        <code class="sleutel" id="sleutel">{{ $sleutel }}</code>
        Kies bij het soort sleutel voor <strong>op tijd gebaseerd</strong>, als de app daarnaar vraagt.</li>
      <li>Typ hieronder de zes cijfers die de app nu laat zien.</li>
    </ol>
    <p class="klein">Doe je dit op je telefoon? Dan kan het ook met deze link: <a href="{{ $link }}">open in je authenticator-app</a>.</p>
    <label>Code uit de app <input class="code-veld" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required></label>
    <button class="knop knop-vol">Koppelen</button>
  </form>
</main>
@endsection

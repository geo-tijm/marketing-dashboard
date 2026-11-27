@extends('layout')

@section('inhoud')
<main class="inlog">
  <form method="post" action="/inloggen/code" class="kaart inlog-kaart">
    @csrf
    <h1>Code uit je app</h1>
    <p class="leeg">Open je authenticator-app en typ de zes cijfers bij Marketingdashboard.</p>
    @error('code')<p class="fout">{{ $message }}</p>@enderror
    <label>Code <input class="code-veld" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus></label>
    <button class="knop knop-vol">Inloggen</button>
    <p class="klein"><a href="/inloggen">Opnieuw beginnen</a></p>
  </form>
</main>
@endsection

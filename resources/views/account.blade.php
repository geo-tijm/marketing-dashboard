@extends('app')

@section('pagina')
<h1>Account</h1>
<p class="leeg">{{ auth()->user()->email }}</p>

<form method="post" action="/account/wachtwoord" class="kaart account-kaart">
  @csrf
  <h2>Wachtwoord wijzigen</h2>
  <p class="klein">Je blijft hier ingelogd. Op andere apparaten word je uitgelogd.</p>
  @if ($errors->any())<p class="fout">{{ $errors->first() }}</p>@endif
  <label>Huidig wachtwoord <input type="password" name="huidig" required autocomplete="current-password"></label>
  <label>Nieuw wachtwoord (minstens 12 tekens) <input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
  <label>Nieuw wachtwoord nog een keer <input type="password" name="password_confirmation" required minlength="12" autocomplete="new-password"></label>
  <label>Code uit je app <input class="code-veld" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required></label>
  <div><button class="knop knop-vol">Wachtwoord wijzigen</button></div>
</form>
@endsection

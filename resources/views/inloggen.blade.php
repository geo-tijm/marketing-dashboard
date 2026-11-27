@extends('layout')

@section('inhoud')
<main class="inlog">
  <form method="post" action="/inloggen" class="kaart inlog-kaart">
    @csrf
    @if ($huisstijl['logo'])<img class="inlog-logo" src="/logo" alt="">@endif
    <h1>{{ $huisstijl['merknaam'] }}</h1>
    @error('email')<p class="fout">{{ $message }}</p>@enderror
    <label>E-mail <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"></label>
    <label>Wachtwoord <input type="password" name="password" required autocomplete="current-password"></label>
    <label class="vinkje"><input type="checkbox" name="onthoud" value="1"> <span>Onthoud mij op dit apparaat</span></label>
    <button class="knop knop-vol">Inloggen</button>
  </form>
</main>
@endsection

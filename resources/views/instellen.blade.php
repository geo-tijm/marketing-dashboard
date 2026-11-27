@extends('layout')

@section('inhoud')
<main class="inlog">
  <form method="post" action="/instellen" class="kaart inlog-kaart">
    @csrf
    <h1>Account aanmaken</h1>
    <p class="leeg">Eenmalig. Daarna verdwijnt deze pagina. Na het koppelen van je authenticator-app stel je de naam, het logo en je schrijfstijl in.</p>
    @if ($errors->any())<p class="fout">{{ $errors->first() }}</p>@endif
    <label>Code (MARKETING_API_TOKEN uit .env) <input type="password" name="code" required autocomplete="off"></label>
    <label>Je naam <input name="naam" value="{{ old('naam') }}" required maxlength="100" autocomplete="name"></label>
    <label>E-mail <input type="email" name="email" value="{{ old('email') }}" required autocomplete="username"></label>
    <label>Wachtwoord (minstens 12 tekens) <input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
    <label>Nog een keer <input type="password" name="password_confirmation" required minlength="12" autocomplete="new-password"></label>
    <button class="knop knop-vol">Aanmaken</button>
  </form>
</main>
@endsection

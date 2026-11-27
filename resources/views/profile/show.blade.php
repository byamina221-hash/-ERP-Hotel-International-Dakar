@extends('layouts.app')
@section('title', 'Mon compte')
@section('content')
<div class="page-heading"><div><span class="eyebrow">Compte sécurisé</span><h1>Mon compte</h1><p class="page-subtitle">Mettez à jour vos informations d’accès.</p></div></div>
<section class="card" style="max-width:680px"><div class="card-header"><h2>Changer le mot de passe</h2></div><div class="card-body">
    <form method="post" action="{{ route('profile.password') }}">@csrf @method('PUT')
        <div class="form-grid"><div class="field full"><label>Mot de passe actuel</label><input name="current_password" type="password" autocomplete="current-password" required></div><div class="field"><label>Nouveau mot de passe (12 caractères min.)</label><input name="password" type="password" minlength="12" autocomplete="new-password" required></div><div class="field"><label>Confirmation</label><input name="password_confirmation" type="password" minlength="12" autocomplete="new-password" required></div></div>
        <div class="form-actions"><button class="button">Mettre à jour mon mot de passe</button></div>
    </form>
</div></section>
@endsection

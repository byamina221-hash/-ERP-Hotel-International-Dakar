@extends('layouts.app')
@section('title', 'Paramètres hôtel')
@section('content')
<div class="page-heading"><div><span class="eyebrow">Configuration</span><h1>Paramètres de l’hôtel</h1><p class="page-subtitle">Les valeurs de gestion sont modifiables sans toucher au code.</p></div></div>
<section class="card" style="max-width:760px"><div class="card-header"><h2>Tarification & devises</h2></div><div class="card-body">
    <form method="post" action="{{ route('settings.update') }}">@csrf @method('PUT')
        <div class="form-grid">
            <div class="field"><label>Supplément pour arrivée avant 14 h (XOF)</label><input name="early_checkin_fee" type="number" min="0" step="0.01" value="{{ $settings['early_checkin_fee'] ?? 0 }}" required><small>Estimé à la réservation selon l’heure prévue, puis recalculé au check-in selon l’heure réelle.</small></div>
            <div class="field"><label>1 EUR vaut combien de XOF ?</label><input name="eur_exchange_rate" type="number" min="0.0001" step="0.0001" value="{{ $settings['eur_exchange_rate'] ?? 655.957 }}" required><small>Le taux utilisé est conservé sur chaque paiement.</small></div>
        </div><div class="form-actions"><button class="button">Enregistrer les paramètres</button></div>
    </form>
</div></section>
<section class="card" style="max-width:760px;margin-top:17px"><div class="card-header"><h2>Repères métier</h2></div><div class="card-body"><div class="list-row"><span>Heure standard d’arrivée</span><strong>14 h</strong></div><div class="list-row"><span>Arrivée attendue</span><span class="pill red">Rouge</span></div><div class="list-row"><span>Séjour en cours</span><span class="pill green">Vert</span></div><div class="list-row"><span>Départ / historique</span><span class="pill gray">Gris foncé</span></div></div></section>
@endsection

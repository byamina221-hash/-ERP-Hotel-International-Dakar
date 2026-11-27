@extends('layouts.app')
@section('title', 'Document '.$document->number)
@section('content')
@php
    $reservation = $document->reservation;
    $labels = ['devis' => 'Devis', 'confirmation' => 'Confirmation de réservation', 'facture' => 'Facture', 'fiche_arrivee' => 'Fiche d’arrivée'];
    $paid = (float) $reservation->payments->sum('amount_xof');
    $balance = (float) $reservation->total_amount - $paid;
@endphp
<div class="document-toolbar"><a class="button secondary" href="{{ route('reservations.index') }}">← Retour</a><button class="button" type="button" onclick="window.print()">{{ $document->type === 'fiche_arrivee' && auth()->user()->hasRole('reception', 'chef_reception') ? 'Imprimer la fiche d’arrivée' : 'Imprimer / Enregistrer PDF' }}</button></div>
<article class="document-page">
    <header style="display:flex;justify-content:space-between;gap:24px;padding-bottom:24px;border-bottom:2px solid #183a43">
        <div><div class="brand" style="padding:0"><span class="brand-mark">HI</span><span><span class="brand-title" style="color:#183a43">Hôtel International</span><span class="brand-caption" style="color:#738090">Dakar · VDN</span></span></div></div>
        <div style="text-align:right"><div class="eyebrow">{{ $labels[$document->type] ?? ucfirst($document->type) }}</div><h2 style="margin-top:8px">{{ $document->number }}</h2><p class="list-secondary">Émis le {{ $document->issued_on->format('d/m/Y') }}</p></div>
    </header>
    @if($document->type === 'fiche_arrivee')
        <h2 style="margin-top:28px">Fiche d’arrivée / informations client</h2>
        <p class="page-subtitle">Document à vérifier, compléter si nécessaire et faire signer conformément aux procédures de l’établissement.</p>
        <div class="form-grid" style="margin-top:24px">
            <div class="field"><label>Nom</label><div>{{ $reservation->client->last_name }}</div></div>
            <div class="field"><label>Prénom</label><div>{{ $reservation->client->first_name }}</div></div>
            <div class="field"><label>Téléphone</label><div>{{ $reservation->client->phone ?: 'À renseigner' }}</div></div>
            <div class="field"><label>E-mail</label><div>{{ $reservation->client->email ?: 'À renseigner' }}</div></div>
            <div class="field"><label>Nationalité</label><div>{{ $reservation->client->nationality ?: 'À renseigner' }}</div></div>
            <div class="field"><label>Date de naissance</label><div>{{ $reservation->client->birth_date?->format('d/m/Y') ?: 'À renseigner' }}</div></div>
            <div class="field"><label>Type de pièce</label><div>{{ $reservation->client->id_document_type ?: 'À renseigner' }}</div></div>
            <div class="field"><label>Numéro de pièce</label><div>{{ $reservation->client->id_document_number ?: 'À renseigner' }}</div></div>
        </div>
        <div style="margin-top:29px;padding:18px;border:1px solid var(--line);border-radius:8px">
            <h3>Séjour</h3>            <div class="list-row"><span>Référence</span><strong>{{ $reservation->reference }}</strong></div><div class="list-row"><span>Chambre</span><strong>{{ $reservation->room->number }} · {{ $reservation->room->type->name }}</strong></div><div class="list-row"><span>Arrivée prévue</span><strong>{{ $reservation->arrival_date->format('d/m/Y') }}{{ $reservation->arrival_time ? ' à '.substr($reservation->arrival_time, 0, 5) : '' }}</strong></div><div class="list-row"><span>Arrivée réelle</span><strong>@if($reservation->checked_in_at)<time data-local-datetime datetime="{{ $reservation->checked_in_at->toIso8601String() }}">{{ $reservation->checked_in_at->format('d/m/Y à H:i') }}</time>@else—@endif</strong></div><div class="list-row"><span>Départ</span><strong>{{ $reservation->departure_date->format('d/m/Y') }}</strong></div>
            <div class="list-row"><span>Entretien léger accepté</span><strong>{{ $reservation->light_housekeeping_consent ? 'Oui' : 'Non' }}</strong></div>
        </div>
        <div style="margin-top:40px;display:grid;grid-template-columns:1fr 1fr;gap:50px"><div style="padding-top:30px;border-top:1px solid #849099">Signature du client</div><div style="padding-top:30px;border-top:1px solid #849099">Signature / cachet de l’hôtel</div></div>
    @else
        <div style="margin-top:30px"><span class="eyebrow">Destinataire</span><h2 style="margin-top:8px">{{ $reservation->client->first_name }} {{ $reservation->client->last_name }}</h2><p class="page-subtitle">{{ $reservation->client->email }} · {{ $reservation->client->phone }}</p></div>
        <div class="dashboard-grid" style="margin-top:24px;grid-template-columns:1fr 1fr">
            <div><div class="list-secondary">Référence du séjour</div><strong>{{ $reservation->reference }}</strong></div><div><div class="list-secondary">Canal</div><strong>{{ ucfirst(str_replace('_',' ', $reservation->channel)) }}</strong></div>
            <div><div class="list-secondary">Chambre</div><strong>{{ $reservation->room->number }} · {{ $reservation->room->type->name }}</strong></div><div><div class="list-secondary">Dates</div><strong>{{ $reservation->arrival_date->format('d/m/Y') }} – {{ $reservation->departure_date->format('d/m/Y') }}</strong></div>
        </div>
        <table class="document-lines"><thead><tr><th>Prestation</th><th>Quantité</th><th>Prix unitaire</th><th>Total</th></tr></thead><tbody>
            @php($nights = max(1,$reservation->arrival_date->diffInDays($reservation->departure_date)))
            <tr><td>Hébergement · {{ $reservation->room->type->name }}</td><td>{{ $nights }} nuit(s)</td><td>{{ number_format((float)$reservation->nightly_rate,0,',',' ') }} XOF</td><td>{{ number_format($nights*(float)$reservation->nightly_rate,0,',',' ') }} XOF</td></tr>
            @if((float)$reservation->early_checkin_fee > 0)<tr><td>Supplément arrivée anticipée</td><td>1</td><td>{{ number_format((float)$reservation->early_checkin_fee,0,',',' ') }} XOF</td><td>{{ number_format((float)$reservation->early_checkin_fee,0,',',' ') }} XOF</td></tr>@endif
        </tbody></table>
        <div class="document-total"><div><span>Total du séjour</span><strong>{{ number_format((float)$reservation->total_amount,0,',',' ') }} XOF</strong></div><div><span>Règlements enregistrés</span><strong>{{ number_format($paid,0,',',' ') }} XOF</strong></div>@if($balance > 0.01)<div><span>Solde dû</span><strong>{{ number_format($balance,0,',',' ') }} XOF</strong></div>@elseif($balance < -0.01)<div><span>Avoir à régulariser</span><strong>{{ number_format(abs($balance),0,',',' ') }} XOF</strong></div>@else<div><span>Solde</span><strong>0 XOF</strong></div>@endif</div>
        @if($document->type === 'confirmation')<p style="margin-top:35px;color:#56636d;line-height:1.7">Nous vous remercions d’avoir choisi l’Hôtel International Dakar. Veuillez présenter cette confirmation à votre arrivée.</p>@endif
        @if($document->type === 'devis')<p style="margin-top:35px;color:#56636d;line-height:1.7">Ce devis est établi à titre indicatif. Le séjour n’est confirmé qu’après validation par la réception.</p>@endif
    @endif
    <footer style="margin-top:45px;padding-top:13px;border-top:1px solid var(--line);color:#78838d;font-size:10px">Hôtel International Dakar · Document {{ $document->number }} · Généré par l’ERP hôtelier</footer>
</article>
@endsection

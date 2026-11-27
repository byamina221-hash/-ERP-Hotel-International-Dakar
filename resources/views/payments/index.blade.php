@extends('layouts.app')
@section('title', 'Paiements')
@section('content')
<div class="page-heading"><div><span class="eyebrow">Finances</span><h1>Paiements & soldes</h1><p class="page-subtitle">Saisissez les acomptes et règlements, en FCFA ou en euros.</p></div></div>
<details class="details-form" open style="margin-bottom:17px"><summary>＋ Enregistrer un paiement</summary><div class="details-content">
    <form method="post" action="{{ route('payments.store') }}">@csrf
        <div class="form-grid">
            <div class="field full"><label>Réservation</label><select name="reservation_id" required><option value="">Sélectionner un séjour…</option>@foreach($reservations as $reservation)@php($balance = (float)$reservation->total_amount - (float)$reservation->payments->sum('amount_xof'))<option value="{{ $reservation->id }}" @selected(request('reservation') == $reservation->id)>{{ $reservation->reference }} · {{ $reservation->client->first_name }} {{ $reservation->client->last_name }} · chambre {{ $reservation->room->number }} · Solde {{ number_format(max(0,$balance),0,',',' ') }} XOF</option>@endforeach</select></div>
            <div class="field"><label>Montant</label><input name="amount" type="number" step="0.01" min="0.01" required></div>
            <div class="field"><label>Devise</label><select name="currency"><option value="XOF">Franc CFA (XOF)</option><option value="EUR">Euro (EUR)</option></select><small>Taux configuré : 1 EUR = {{ number_format($exchangeRate, 3, ',', ' ') }} XOF.</small></div>
            <div class="field"><label>Mode de paiement</label><select name="method"><option value="carte">Carte sur place</option><option value="virement">Virement</option><option value="cheque">Chèque</option><option value="especes">Espèces</option><option value="autre">Autre</option></select></div>
            <div class="field"><label>Date et heure (heure locale)</label><input name="paid_at" type="datetime-local" value="{{ old('paid_at', now()->format('Y-m-d\TH:i')) }}" data-local-datetime-input data-use-local-time="{{ old('paid_at') ? 'false' : 'true' }}" required><input type="hidden" name="client_timezone" value="{{ old('client_timezone', 'Africa/Dakar') }}" data-client-timezone data-use-browser-zone="{{ old('client_timezone') ? 'false' : 'true' }}"></div>
            <div class="field"><label>Référence (facultative)</label><input name="reference" maxlength="100"></div>
            <div class="field" style="align-content:end"><label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="is_deposit" value="1"> Acompte</label></div>
        </div><div class="form-actions"><button class="button" type="submit">Enregistrer le règlement</button></div>
    </form>
</div></details>
<section class="card">
    <div class="card-header"><div><h2>Journal des paiements</h2><p class="list-secondary">Équivalent XOF conservé pour consolider les encaissements multi-devises.</p></div></div>
    <div class="table-wrap"><table><thead><tr><th>Date</th><th>Client / séjour</th><th>Montant reçu</th><th>Équivalent</th><th>Mode</th><th>Enregistré par</th></tr></thead><tbody>
        @forelse($payments as $payment)<tr><td><time data-local-datetime datetime="{{ $payment->paid_at->toIso8601String() }}">{{ $payment->paid_at->format('d/m/Y H:i') }}</time></td><td><strong>{{ $payment->reservation->client->first_name }} {{ $payment->reservation->client->last_name }}</strong><div class="list-secondary">{{ $payment->reservation->reference }} · ch. {{ $payment->reservation->room->number }}</div></td><td><strong>{{ number_format((float)$payment->amount, 2, ',', ' ') }} {{ $payment->currency }}</strong>@if($payment->is_deposit)<div><span class="pill gold">Acompte</span></div>@endif</td><td>{{ number_format((float)$payment->amount_xof, 0, ',', ' ') }} XOF</td><td>{{ $payment->method === 'wave' ? 'Wave' : ucfirst($payment->method) }}</td><td>{{ $payment->method === 'wave' ? 'Paiement en ligne' : $payment->recorder->name }}</td></tr>@empty<tr><td colspan="6" class="empty">Aucun paiement enregistré.</td></tr>@endforelse
    </tbody></table></div>
    <div class="pagination"><span>{{ $payments->total() }} paiement(s)</span><span>@if($payments->previousPageUrl())<a href="{{ $payments->previousPageUrl() }}">← Précédent</a>@endif &nbsp; @if($payments->nextPageUrl())<a href="{{ $payments->nextPageUrl() }}">Suivant →</a>@endif</span></div>
</section>
@endsection

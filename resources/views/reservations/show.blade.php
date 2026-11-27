@extends('layouts.app')
@section('title', 'Réservation '.$reservation->reference)
@section('content')
@php
    $canManageReservations = auth()->user()->hasRole('reception', 'chef_reception');
    $isReception = auth()->user()->hasRole('reception');
    $paid = (float) $reservation->payments->sum('amount_xof');
    $balance = (float) $reservation->total_amount - $paid;
    $statusLabels = ['attendue' => 'Attendue', 'en_cours' => 'Installée', 'terminee' => 'Partie', 'annulee' => 'Annulée'];
    $paymentLinkStatuses = ['creating' => 'Création en cours', 'pending' => 'En attente', 'paid' => 'Payé', 'failed' => 'Échec', 'expired' => 'Expiré'];
@endphp
<div class="page-heading reservation-toolbar">
    <div><a class="list-secondary" href="{{ route('reservations.index') }}">← Retour au planning</a><span class="eyebrow" style="display:block;margin-top:12px">Fiche de réservation</span><h1>{{ $reservation->reference }}</h1><p class="page-subtitle">Créée le <time data-local-datetime datetime="{{ $reservation->created_at->toIso8601String() }}">{{ $reservation->created_at->format('d/m/Y à H:i') }}</time></p></div>
    <div class="table-actions"><button class="button" type="button" onclick="window.print()">Imprimer la réservation</button></div>
</div>
<article class="document-page reservation-sheet">
    <header style="display:flex;justify-content:space-between;align-items:flex-start;gap:24px;padding-bottom:22px;border-bottom:2px solid #183a43">
        <div class="brand" style="padding:0"><span class="brand-mark">HI</span><span><span class="brand-title" style="color:#183a43">Hôtel International</span><span class="brand-caption" style="color:#738090">Dakar · VDN</span></span></div>
        <div style="text-align:right"><span class="eyebrow">Fiche de réservation</span><h2 style="margin-top:7px">{{ $reservation->reference }}</h2><span class="pill {{ $reservation->status === 'attendue' ? 'red' : ($reservation->status === 'en_cours' ? 'green' : 'gray') }}">{{ $statusLabels[$reservation->status] ?? ucfirst($reservation->status) }}</span></div>
    </header>
    <section style="margin-top:24px">
        <h2>Client</h2>
        <div class="reservation-fields" style="margin-top:12px">
            <div><span class="list-secondary">Nom complet</span><strong>{{ $reservation->client->first_name }} {{ $reservation->client->last_name }}</strong></div>
            <div><span class="list-secondary">Téléphone</span><strong>{{ $reservation->client->phone ?: '—' }}</strong></div>
            <div><span class="list-secondary">Adresse e-mail</span><strong>{{ $reservation->client->email ?: '—' }}</strong></div>
            <div><span class="list-secondary">Nationalité</span><strong>{{ $reservation->client->nationality ?: '—' }}</strong></div>
            <div><span class="list-secondary">Pièce d’identité</span><strong>{{ $reservation->client->id_document_type ?: '—' }} {{ $reservation->client->id_document_number }}</strong></div>
            <div><span class="list-secondary">Historique des séjours</span><a class="reservation-screen-only" href="{{ route('clients.show', $reservation->client) }}">Consulter la fiche client</a><strong class="reservation-print-only">{{ $reservation->client->reservations()->count() }} séjour(s)</strong></div>
        </div>
    </section>
    <section style="margin-top:24px">
        <h2>Séjour</h2>
        <div class="reservation-fields" style="margin-top:12px">
            <div><span class="list-secondary">Chambre</span><strong>{{ $reservation->room->number }} · {{ $reservation->room->type->name }}</strong></div>
            <div><span class="list-secondary">Canal de réservation</span><strong>{{ ucfirst(str_replace('_', ' ', $reservation->channel)) }}</strong></div>
            <div><span class="list-secondary">Arrivée prévue</span><strong>{{ $reservation->arrival_date->format('d/m/Y') }}{{ $reservation->arrival_time ? ' à '.substr($reservation->arrival_time, 0, 5) : '' }}</strong></div>
            <div><span class="list-secondary">Arrivée réelle</span><strong>@if($reservation->checked_in_at)<time data-local-datetime datetime="{{ $reservation->checked_in_at->toIso8601String() }}">{{ $reservation->checked_in_at->format('d/m/Y à H:i') }}</time>@else—@endif</strong></div>
            <div><span class="list-secondary">Départ prévu</span><strong>{{ $reservation->departure_date->format('d/m/Y') }}</strong></div>
            <div><span class="list-secondary">Entretien léger accepté</span><strong>{{ $reservation->light_housekeeping_consent ? 'Oui' : 'Non' }}</strong></div>
        </div>
        @if($reservation->notes)<div style="margin-top:14px"><span class="list-secondary">Notes pour l’équipe</span><p style="margin:5px 0 0;white-space:pre-line">{{ $reservation->notes }}</p></div>@endif
    </section>
    <section style="margin-top:24px">
        <h2>Montant et règlements</h2>
        <div class="reservation-fields" style="margin-top:12px">
            <div><span class="list-secondary">Tarif par nuit</span><strong>{{ number_format((float)$reservation->nightly_rate, 0, ',', ' ') }} XOF</strong></div>
            <div><span class="list-secondary">Supplément arrivée anticipée</span><strong>{{ number_format((float)$reservation->early_checkin_fee, 0, ',', ' ') }} XOF</strong></div>
            <div><span class="list-secondary">Total du séjour</span><strong>{{ number_format((float)$reservation->total_amount, 0, ',', ' ') }} XOF</strong></div>
            <div><span class="list-secondary">Règlements enregistrés</span><strong>{{ number_format($paid, 0, ',', ' ') }} XOF</strong></div>
            <div><span class="list-secondary">{{ $balance > 0.01 ? 'Solde dû' : ($balance < -0.01 ? 'Avoir à régulariser' : 'Solde') }}</span><strong>{{ number_format(abs($balance) < 0.01 ? 0 : abs($balance), 0, ',', ' ') }} XOF</strong></div>
        </div>
        @if($reservation->payments->isNotEmpty())
            <div class="table-wrap" style="margin-top:14px"><table><thead><tr><th>Date</th><th>Reçu</th><th>Équivalent XOF</th><th>Mode</th><th>Enregistré par</th></tr></thead><tbody>
                @foreach($reservation->payments as $payment)<tr><td><time data-local-datetime datetime="{{ $payment->paid_at->toIso8601String() }}">{{ $payment->paid_at->format('d/m/Y H:i') }}</time></td><td>{{ number_format((float)$payment->amount, 2, ',', ' ') }} {{ $payment->currency }}{{ $payment->is_deposit ? ' · Acompte' : '' }}</td><td>{{ number_format((float)$payment->amount_xof, 0, ',', ' ') }} XOF</td><td>{{ $payment->method === 'wave' ? 'Wave' : ucfirst($payment->method) }}</td><td>{{ $payment->method === 'wave' ? 'Paiement en ligne' : $payment->recorder->name }}</td></tr>@endforeach
            </tbody></table></div>
        @endif
    </section>
    <footer style="margin-top:32px;padding-top:12px;border-top:1px solid var(--line);color:#78838d;font-size:10px">Hôtel International Dakar · Fiche {{ $reservation->reference }} · Imprimée le <time data-local-datetime datetime="{{ now()->toIso8601String() }}">{{ now()->format('d/m/Y à H:i') }}</time></footer>
</article>
@if(request()->boolean('print'))
    <script>window.addEventListener('load', () => window.print(), { once: true });</script>
@endif
@if($canManageReservations)
    <section class="card reservation-actions" style="margin-top:17px">
        <div class="card-header"><h2>Actions sur le séjour</h2><span class="pill teal">{{ $statusLabels[$reservation->status] ?? ucfirst($reservation->status) }}</span></div>
        <div class="card-body">
            @if($reservation->status !== 'annulee')
                <section class="reservation-screen-only" style="padding-bottom:18px;margin-bottom:18px;border-bottom:1px solid var(--line)">
                    <h3 style="margin:0 0 6px">Paiement en ligne</h3>
                    <p class="page-subtitle">Générez un lien Wave correspondant au solde de {{ number_format(max(0, $balance), 0, ',', ' ') }} XOF et envoyez-le au client.</p>
                    @if($balance > 0.01)
                        @if($wavePaymentReadiness === 'ready')
                            <form method="post" action="{{ route('online-payments.store', $reservation) }}" class="form-actions">@csrf
                                <input type="hidden" name="provider" value="wave">
                                <button class="button" type="submit">Créer / récupérer le lien Wave</button>
                            </form>
                            <p class="list-secondary" style="margin-top:8px">Orange Money sera activé après validation de la documentation officielle du compte marchand sénégalais.</p>
                        @else
                            <div class="payment-setup-note">
                                <span class="payment-setup-icon" aria-hidden="true">i</span>
                                <div>
                                    <strong>Paiement Wave indisponible</strong>
                                    <p>
                                        @if($wavePaymentReadiness === 'missing_api_key_and_https')
                                            Ajoutez WAVE_API_KEY dans le fichier .env et configurez APP_URL avec l’adresse publique HTTPS du site. localhost ne permet pas le retour sécurisé de Wave.
                                        @elseif($wavePaymentReadiness === 'missing_api_key')
                                            Ajoutez WAVE_API_KEY dans le fichier .env du serveur.
                                        @else
                                            Configurez APP_URL avec le domaine public HTTPS du site. localhost ne permet pas le retour sécurisé de Wave.
                                        @endif
                                    </p>
                                    <small>Ne partagez pas la clé API dans l’application ou dans le chat.</small>
                                </div>
                            </div>
                        @endif
                    @else
                        <p class="list-secondary">Aucun solde à régler en ligne.</p>
                    @endif
                    @if($reservation->onlinePaymentLinks->isNotEmpty())
                        <div class="table-wrap" style="margin-top:12px">
                            <table>
                                <thead><tr><th>Prestataire</th><th>Montant</th><th>Statut</th><th>Lien et vérification</th></tr></thead>
                                <tbody>
                                    @foreach($reservation->onlinePaymentLinks->sortByDesc('id') as $paymentLink)
                                        <tr>
                                            <td>Wave</td>
                                            <td>{{ number_format((float) $paymentLink->amount_xof, 0, ',', ' ') }} XOF</td>
                                            <td>{{ $paymentLinkStatuses[$paymentLink->status] ?? ucfirst($paymentLink->status) }}</td>
                                            <td>
                                                <div class="table-actions">
                                                    @if($paymentLink->status === 'pending' && $paymentLink->checkout_url)
                                                        <a class="button secondary small" href="{{ $paymentLink->checkout_url }}" target="_blank" rel="noopener noreferrer">Ouvrir</a>
                                                        <button class="button secondary small" type="button" data-copy-value="{{ $paymentLink->checkout_url }}">Copier le lien</button>
                                                    @endif
                                                    @if($paymentLink->status === 'pending')
                                                        <form method="post" action="{{ route('online-payments.refresh', $paymentLink) }}">@csrf<button class="button secondary small" type="submit">Vérifier le statut</button></form>
                                                    @endif
                                                </div>
                                                <span class="list-secondary" data-copy-feedback aria-live="polite"></span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            @endif
            @if($reservation->status === 'attendue' && $reservation->arrival_date->isToday())
                <form method="post" action="{{ route('reservations.transition', [$reservation, 'check-in']) }}">@csrf
                    <div class="form-grid">
                        <div class="field"><label for="check-in-time">Heure locale de l’arrivée (cet appareil)</label><input id="check-in-time" type="time" name="check_in_time" value="{{ old('check_in_time', now('Africa/Dakar')->format('H:i')) }}" data-local-check-in-time data-use-local-time="{{ old('check_in_time') ? 'false' : 'true' }}" required><input type="hidden" name="client_timezone" value="{{ old('client_timezone', 'Africa/Dakar') }}" data-client-timezone data-use-browser-zone="{{ old('client_timezone') ? 'false' : 'true' }}"></div>
                        <label style="display:flex;align-items:center;gap:8px;color:var(--ink);font-size:12px"><input type="checkbox" name="light_housekeeping_consent" value="1" @checked(old('light_housekeeping_consent'))> Le client accepte l’entretien léger quotidien</label>
                    </div>
                    <div class="form-actions"><button class="button" type="submit">Confirmer le check-in</button></div>
                </form>
            @elseif($reservation->status === 'attendue')
                <p class="page-subtitle">Le check-in sera disponible le {{ $reservation->arrival_date->format('d/m/Y') }}.</p>
            @elseif($reservation->status === 'en_cours')
                @if($balance > 0.01)<div class="flash warning">Solde restant : {{ number_format($balance, 0, ',', ' ') }} XOF. Enregistrez le paiement ou confirmez explicitement la clôture avec ce solde dû.</div>@if(!$isReception)<a class="button secondary" href="{{ route('payments.index', ['reservation' => $reservation->id]) }}">Enregistrer le paiement</a>@endif @endif
                <form method="post" action="{{ route('reservations.transition', [$reservation, 'check-out']) }}" style="margin-top:12px">@csrf
                    @if($balance > 0.01)<label style="display:flex;align-items:center;gap:8px;color:#9c3d35;font-size:12px"><input type="checkbox" name="confirm_unpaid_balance" value="1" @checked(old('confirm_unpaid_balance'))> Je confirme le départ avec {{ number_format($balance, 0, ',', ' ') }} XOF restant dû</label>@endif
                    <button class="button secondary" type="submit" style="margin-top:10px">Check-out et générer la facture</button>
                </form>
            @endif
            @if(in_array($reservation->status, ['attendue', 'en_cours', 'terminee']))
                <div class="table-actions" style="margin-top:14px">@if(!$isReception)<a class="button secondary small" href="{{ route('payments.index', ['reservation' => $reservation->id]) }}">Paiements</a>@endif
                    <form method="post" action="{{ route('documents.create', [$reservation, 'devis']) }}">@csrf<button class="button secondary small">Créer un devis</button></form>
                </div>
            @endif
        </div>
    </section>
@endif
@endsection

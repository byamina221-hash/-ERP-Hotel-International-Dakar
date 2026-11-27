@extends('layouts.app')
@section('title', 'Planning & réservations')
@section('content')
@php
    $canManageReservations = auth()->user()->hasRole('reception', 'chef_reception');
    $canEditReservations = auth()->user()->hasRole('chef_reception');
    $isReception = auth()->user()->hasRole('reception');
    $reservationFormHasErrors = $errors->has('client_id')
        || $errors->has('room_id')
        || $errors->has('channel')
        || $errors->has('arrival_date')
        || $errors->has('arrival_time')
        || $errors->has('departure_date')
        || $errors->has('notes');
@endphp
<div class="page-heading">
    <div><span class="eyebrow">{{ $canManageReservations ? 'Réception' : 'Direction' }}</span><h1>Planning des séjours</h1><p class="page-subtitle">Toutes les réservations, chambres et arrivées en un seul endroit.</p></div>
    @if($canManageReservations)<button class="button" type="button" data-open-dialog="reservation-dialog">＋ Nouvelle réservation</button>@endif
</div>
@if($canManageReservations)
<dialog class="app-dialog" id="reservation-dialog" aria-labelledby="reservation-dialog-title" data-open-on-load="{{ request()->boolean('new') || $reservationFormHasErrors ? 'true' : 'false' }}">
    <div class="dialog-header">
        <div><span class="eyebrow">Nouvelle réservation</span><h2 id="reservation-dialog-title">Organiser un séjour</h2><p class="page-subtitle">Renseignez le client, la chambre et les dates souhaitées.</p></div>
        <button class="icon-button dialog-close" type="button" data-close-dialog aria-label="Fermer">×</button>
    </div>
    <div class="dialog-content">
        <form method="post" action="{{ route('reservations.store') }}">
            @csrf
            <div class="form-grid">
                <div class="field"><label for="reservation-client">Client</label><select id="reservation-client" name="client_id" required><option value="">Choisir un client…</option>@foreach($clients as $client)<option value="{{ $client->id }}" @selected(old('client_id') == $client->id)>{{ $client->last_name }} {{ $client->first_name }}{{ $client->phone ? ' · '.$client->phone : '' }}</option>@endforeach</select><small>Client absent ? <a href="{{ route('clients.index') }}" class="inline-link">Créer sa fiche et consulter ses séjours</a>.</small></div>
                <div class="field"><label for="reservation-room">Chambre</label><select id="reservation-room" name="room_id" required><option value="">Choisir une chambre…</option>@foreach($rooms as $room)<option value="{{ $room->id }}" @selected(old('room_id') == $room->id)>N° {{ $room->number }} · {{ $room->type->name }} · {{ number_format((float)$room->type->nightly_rate, 0, ',', ' ') }} XOF/nuit</option>@endforeach</select>@if($rooms->isEmpty())<small>Ajoutez d’abord des chambres dans « Chambres & tarifs ».</small>@endif</div>
                <div class="field"><label for="reservation-channel">Canal</label><select id="reservation-channel" name="channel" required>@foreach(['telephone' => 'Téléphone', 'sur_place' => 'Sur place', 'booking' => 'Booking (saisie manuelle)', 'site_web' => 'Site web', 'whatsapp' => 'WhatsApp'] as $value => $label)<option value="{{ $value }}" @selected(old('channel', 'telephone') === $value)>{{ $label }}</option>@endforeach</select></div>
                <div class="field"><label for="reservation-arrival-time">Heure d’arrivée souhaitée (facultative)</label><input id="reservation-arrival-time" type="time" name="arrival_time" value="{{ old('arrival_time') }}"></div>
                <div class="field"><label for="reservation-arrival-date">Date d’arrivée</label><input id="reservation-arrival-date" type="date" name="arrival_date" value="{{ old('arrival_date', today()->toDateString()) }}" min="{{ today()->toDateString() }}" required></div>
                <div class="field"><label for="reservation-departure-date">Date de départ</label><input id="reservation-departure-date" type="date" name="departure_date" value="{{ old('departure_date', today()->addDay()->toDateString()) }}" min="{{ today()->addDay()->toDateString() }}" required></div>
                <div class="field full"><label for="reservation-notes">Notes utiles pour l’équipe</label><textarea id="reservation-notes" name="notes" placeholder="Demandes particulières, consignes…">{{ old('notes') }}</textarea></div>
            </div>
            @if($clients->isEmpty())<p class="flash warning" style="margin-top:14px">Créez une fiche client avant d’enregistrer une réservation.</p>@endif
            <div class="form-actions dialog-actions"><button class="button secondary" type="button" data-close-dialog>Annuler</button><button class="button" type="submit" @disabled($clients->isEmpty() || $rooms->isEmpty())>Enregistrer la réservation</button></div>
        </form>
    </div>
</dialog>
@endif
<section class="card" style="margin-bottom:17px">
    <form class="toolbar" method="get" action="{{ route('reservations.index') }}">
        @if($viewAll)<input type="hidden" name="all" value="1">@endif
        <input type="date" name="from" value="{{ $start->toDateString() }}" aria-label="Début de période">
        <span style="color:var(--muted)">au</span>
        <input type="date" name="to" value="{{ $end->toDateString() }}" aria-label="Fin de période">
        <input type="search" name="search" value="{{ request('search') }}" placeholder="Client, téléphone, chambre…">
        <select name="channel"><option value="">Tous les canaux</option>@foreach(['telephone' => 'Téléphone', 'sur_place' => 'Sur place', 'booking' => 'Booking', 'site_web' => 'Site web', 'whatsapp' => 'WhatsApp'] as $value => $label)<option value="{{ $value }}" @selected(request('channel') === $value)>{{ $label }}</option>@endforeach</select>
        <button class="button secondary small" type="submit">Filtrer</button>
    </form>
    <div class="timeline-wrap">
        @php
            $days = max(1, (int) $start->diffInDays($end) + 1);
            $gridStyle = 'grid-template-columns:repeat('.$days.', minmax(42px, 1fr))';
        @endphp
        <div class="timeline">
            <div class="timeline-head"><div class="timeline-room">CHAMBRE</div><div class="day-head" style="{{ $gridStyle }}">@for($day = 0; $day < $days; $day++)<span>{{ $start->copy()->addDays($day)->format('d/m') }}</span>@endfor</div></div>
            @forelse($rooms as $room)
                @php $roomReservations = $timelineReservations->where('room_id', $room->id); @endphp
                <div class="timeline-row">
                    <div class="timeline-room"><strong>{{ $room->number }}</strong><small>{{ $room->type->name }}</small></div>
                    <div class="day-cells" style="{{ $gridStyle }}">
                        @for($day = 0; $day < $days; $day++)<i></i>@endfor
                        @foreach($roomReservations as $reservation)
                            @php
                                $startOffset = max(0, (int) $start->diffInDays($reservation->arrival_date, false));
                                $endOffset = min($days, (int) $start->diffInDays($reservation->departure_date, false));
                                $span = max(1, $endOffset - $startOffset);
                                $left = $startOffset * 100 / $days;
                                $width = $span * 100 / $days;
                            @endphp
                            <a class="booking-bar {{ $reservation->status }}" href="#reservation-{{ $reservation->id }}" style="left:{{ $left }}%;width:{{ $width }}%" title="{{ $reservation->client->first_name }} {{ $reservation->client->last_name }} · {{ $reservation->reference }}">
                                {{ $reservation->client->first_name }} {{ $reservation->client->last_name }}
                            </a>
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="empty">Ajoutez vos chambres pour commencer à utiliser le planning.</div>
            @endforelse
        </div>
    </div>
    <div class="card-body" style="padding-top:13px"><span class="pill red">Attendue</span> <span class="pill green">En séjour</span> <span class="pill gray">Terminée / annulée</span><span class="list-secondary" style="display:inline;margin-left:8px">Le départ est le premier jour où la chambre peut être réservée à nouveau.</span></div>
</section>
<section class="card">
    <div class="card-header"><h2>{{ $viewAll ? 'Tous les séjours' : 'Séjours de la période' }}</h2><span class="pill teal">{{ $reservations->count() }} résultat(s)</span></div>
    <div class="table-wrap"><table><thead><tr><th>Référence / client</th><th>Chambre</th><th>Dates</th><th>Canal</th><th>Montant</th><th>État</th><th>Fiche</th>@if($canManageReservations)<th>Actions</th>@endif</tr></thead><tbody>
        @forelse($reservations as $reservation)
            <tr id="reservation-{{ $reservation->id }}">
                <td><strong>{{ $reservation->client->first_name }} {{ $reservation->client->last_name }}</strong><div class="list-secondary">{{ $reservation->reference }}</div></td>
                <td>{{ $reservation->room->number }} · {{ $reservation->room->type->name }}</td>
                <td>{{ $reservation->arrival_date->format('d/m/Y') }}<div class="list-secondary">au {{ $reservation->departure_date->format('d/m/Y') }}</div></td>
                <td>{{ str_replace('_', ' ', ucfirst($reservation->channel)) }}</td>
                <td>{{ number_format((float)$reservation->total_amount, 0, ',', ' ') }} XOF</td>
                <td><span class="pill {{ $reservation->status === 'attendue' ? 'red' : ($reservation->status === 'en_cours' ? 'green' : 'gray') }}">{{ ['attendue' => 'Attendue', 'en_cours' => 'Installée', 'terminee' => 'Partie', 'annulee' => 'Annulée'][$reservation->status] ?? ucfirst($reservation->status) }}</span></td>
                <td><div class="table-actions"><a class="button secondary small" href="{{ route('reservations.show', $reservation) }}">Ouvrir</a>@if($canManageReservations && !$isReception)<a class="button secondary small" href="{{ route('reservations.show', $reservation) }}?print=1" target="_blank" rel="noopener">Imprimer</a>@endif</div></td>
                @if($canManageReservations)<td><div class="table-actions">
                    @if($reservation->status === 'attendue' && $reservation->arrival_date->isToday())
                        <details class="checkin-menu"><summary class="button small">Check-in</summary><form method="post" action="{{ route('reservations.transition', [$reservation, 'check-in']) }}" class="checkin-popover">@csrf<div class="field"><label>Heure locale de l’arrivée (cet appareil)</label><input type="time" name="check_in_time" value="{{ old('check_in_time', now('Africa/Dakar')->format('H:i')) }}" data-local-check-in-time data-use-local-time="{{ old('check_in_time') ? 'false' : 'true' }}" required><input type="hidden" name="client_timezone" value="{{ old('client_timezone', 'Africa/Dakar') }}" data-client-timezone data-use-browser-zone="{{ old('client_timezone') ? 'false' : 'true' }}"></div><label class="consent-option"><input type="checkbox" name="light_housekeeping_consent" value="1" @checked(old('light_housekeeping_consent'))>Le client accepte l’entretien léger quotidien</label><button class="button small" type="submit" style="margin-top:12px">Confirmer l’arrivée</button></form></details>
                    @endif
                    @if($reservation->status === 'en_cours')
                        @php
                            $remainingBalance = max(0, (float) $reservation->total_amount - (float) $reservation->payments->sum('amount_xof'));
                        @endphp
                        @if($remainingBalance > 0.01 && !$isReception)<a class="button secondary small" href="{{ route('payments.index', ['reservation' => $reservation->id]) }}">Payer {{ number_format($remainingBalance, 0, ',', ' ') }} XOF</a>@endif
                        <form method="post" action="{{ route('reservations.transition', [$reservation, 'check-out']) }}">@csrf
                            @if($remainingBalance > 0.01)<label style="display:flex;align-items:flex-start;gap:6px;max-width:210px;color:#9c3d35;font-size:10px"><input type="checkbox" name="confirm_unpaid_balance" value="1" @checked(old('confirm_unpaid_balance'))>Clôturer en laissant {{ number_format($remainingBalance, 0, ',', ' ') }} XOF dû(s)</label>@endif
                            <button class="button secondary small" type="submit">Check-out</button>
                        </form>
                    @endif
                    <button class="button secondary small" type="button" data-client-dialog data-client-url="{{ route('clients.show', ['client' => $reservation->client, 'modal' => 1]) }}" aria-label="Ouvrir la fiche de {{ $reservation->client->first_name }} {{ $reservation->client->last_name }}" aria-haspopup="dialog">Fiche client</button>
                    @if($reservation->status === 'attendue' && $canEditReservations)
                        <details><summary class="button secondary small">Modifier</summary><div class="details-content" style="position:absolute;z-index:5;right:20px;max-width:470px;border:1px solid var(--line);border-radius:10px;background:#fff;box-shadow:var(--shadow)">
                            <form method="post" action="{{ route('reservations.update', $reservation) }}">@csrf @method('PUT')
                                <div class="form-grid">
                                    <div class="field"><label>Client</label><select name="client_id">@foreach($clients as $client)<option value="{{ $client->id }}" @selected($client->id === $reservation->client_id)>{{ $client->last_name }} {{ $client->first_name }}</option>@endforeach</select></div>
                                    <div class="field"><label>Chambre</label><select name="room_id">@foreach($rooms as $room)<option value="{{ $room->id }}" @selected($room->id === $reservation->room_id)>{{ $room->number }} · {{ $room->type->name }}</option>@endforeach</select></div>
                                    <div class="field"><label>Canal</label><select name="channel">@foreach(['telephone', 'sur_place', 'booking', 'site_web', 'whatsapp'] as $channel)<option value="{{ $channel }}" @selected($channel === $reservation->channel)>{{ ucfirst(str_replace('_',' ', $channel)) }}</option>@endforeach</select></div>
                                    <div class="field"><label>Arrivée</label><input type="date" name="arrival_date" value="{{ $reservation->arrival_date->toDateString() }}" required></div>
                                    <div class="field"><label>Heure d’arrivée</label><input type="time" name="arrival_time" value="{{ $reservation->arrival_time ? substr($reservation->arrival_time,0,5) : '' }}"></div>
                                    <div class="field"><label>Départ</label><input type="date" name="departure_date" value="{{ $reservation->departure_date->toDateString() }}" required></div>
                                </div><div class="form-actions"><button class="button small">Enregistrer</button></div>
                            </form>
                        </div></details>
                        <form method="post" action="{{ route('reservations.transition', [$reservation, 'annuler']) }}">@csrf<button class="button danger small" type="submit">Annuler</button></form>
                    @endif
                    @if(in_array($reservation->status, ['attendue', 'en_cours', 'terminee']))
                        @if(!$isReception)<a class="button secondary small" href="{{ route('payments.index', ['reservation' => $reservation->id]) }}">Paiement</a>@endif
                        <form method="post" action="{{ route('documents.create', [$reservation, 'devis']) }}">@csrf<button class="button secondary small" type="submit">Devis</button></form>
                    @endif
                </div></td>@endif
            </tr>
        @empty<tr><td colspan="{{ $canManageReservations ? 8 : 7 }}" class="empty">Aucune réservation ne correspond à cette période ou à ces filtres.</td></tr>@endforelse
    </tbody></table></div>
</section>
@if($canManageReservations)
    <dialog class="app-dialog client-dialog" id="client-dialog" aria-label="Fiche client">
        <div class="dialog-header">
            <div><span class="eyebrow">Dossier client</span><h2>Fiche client</h2></div>
            <button class="icon-button dialog-close" type="button" data-close-dialog aria-label="Fermer">×</button>
        </div>
        <div class="dialog-content" id="client-dialog-content" aria-live="polite"></div>
    </dialog>
@endif
@endsection

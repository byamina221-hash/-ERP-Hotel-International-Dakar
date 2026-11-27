@extends('layouts.app')
@section('title', 'Tableau de bord')
@section('content')
<section class="dashboard-hero">
    <div class="dashboard-hero-copy">
        <span class="dashboard-kicker">Hôtel International Dakar <span>·</span> Pilotage</span>
        <h1>Bonjour, {{ explode(' ', auth()->user()->name)[0] }}</h1>
        <p>Retrouvez l’essentiel de l’activité et les priorités de l’équipe.</p>
        <div class="dashboard-today"><span class="dashboard-live-dot"></span><span data-local-date>{{ now()->translatedFormat('l d F Y') }}</span><span class="dashboard-today-divider">·</span><time data-local-clock>{{ now()->format('H:i:s') }}</time></div>
    </div>
    <div class="dashboard-hero-actions">
        <form class="dashboard-period-form" method="get" action="{{ route('dashboard') }}">
            <label for="dashboard-period">Période</label>
            <select id="dashboard-period" name="period" aria-label="Période du tableau de bord">
                <option value="day" @selected($period === 'day')>Aujourd’hui</option>
                <option value="week" @selected($period === 'week')>Cette semaine</option>
                <option value="month" @selected($period === 'month')>Ce mois</option>
            </select>
            <button class="button secondary" type="submit">Appliquer</button>
        </form>
        @if(auth()->user()->hasRole('chef_reception'))
            <a class="button dashboard-new-reservation" href="{{ route('reservations.index', ['new' => 1]) }}">＋ Nouvelle réservation</a>
        @endif
    </div>
</section>

<section class="dashboard-metrics" aria-label="Indicateurs de l’hôtel">
    <article class="card dashboard-metric metric-occupancy">
        <div class="metric-heading"><span>Occupation</span><span class="metric-icon">▦</span></div>
        <div class="metric-value">{{ $occupancy }}<small>%</small></div>
        <div class="metric-note">{{ $periodLabel }} · {{ $occupiedRoomNights }} nuit(s)-chambre occupée(s) sur {{ $roomCount * ($period === 'day' ? 1 : ($period === 'week' ? 7 : now()->daysInMonth)) }}</div>
        <div class="metric-progress"><span style="width:{{ $occupancy }}%"></span></div>
    </article>
    <article class="card dashboard-metric metric-arrivals">
        <div class="metric-heading"><span>Arrivées attendues</span><span class="metric-icon">↘</span></div>
        <div class="metric-value">{{ $arrivals->count() }}</div>
        <div class="metric-note">Aujourd’hui · {{ $arrivals->whereNotNull('arrival_time')->count() }} avec heure prévue</div>
        <div class="metric-foot"><span class="metric-status-dot red"></span>À accueillir</div>
    </article>
    <article class="card dashboard-metric metric-departures">
        <div class="metric-heading"><span>Départs à préparer</span><span class="metric-icon">↗</span></div>
        <div class="metric-value">{{ $departures->count() }}</div>
        <div class="metric-note">{{ $tasks->count() }} chambre(s) à nettoyer</div>
        <div class="metric-foot"><span class="metric-status-dot gold"></span>Suivi ménage</div>
    </article>
    <article class="card dashboard-metric metric-revenue">
        <div class="metric-heading"><span>Encaissements</span><span class="metric-icon">◉</span></div>
        <div class="metric-value metric-money">{{ number_format((float)$revenue, 0, ',', ' ') }}<small> XOF</small></div>
        <div class="metric-note">{{ $periodLabel }} · équivalent consolidé</div>
        <div class="metric-currencies">@forelse($revenueByCurrency as $currency => $amount)<span>{{ number_format((float)$amount, 0, ',', ' ') }} {{ $currency }}</span>@if(!$loop->last)<i>·</i>@endif @empty<span>Aucun règlement</span>@endforelse</div>
    </article>
</section>

<div class="dashboard-grid dashboard-content-grid">
    <div class="stack">
        <section class="card dashboard-panel">
            <div class="card-header">
                <div><span class="panel-kicker">Réception</span><div class="section-title"><span class="section-dot red"></span><h2>Arrivées du jour</h2></div></div>
                <a class="button secondary small" href="{{ route('reservations.index', ['from' => today()->toDateString(), 'to' => today()->addDays(13)->toDateString()]) }}">Voir le planning <span aria-hidden="true">→</span></a>
            </div>
            <div class="card-body">
                @forelse($arrivals as $reservation)
                    <div class="list-row dashboard-arrival-row">
                        <div class="arrival-avatar">{{ mb_strtoupper(mb_substr($reservation->client->first_name, 0, 1)) }}</div>
                        <div class="arrival-guest"><div class="list-primary">{{ $reservation->client->first_name }} {{ $reservation->client->last_name }}</div><div class="list-secondary">Chambre {{ $reservation->room->number }} · {{ $reservation->reference }}</div></div>
                        <div class="arrival-time">{{ $reservation->arrival_time ? substr($reservation->arrival_time, 0, 5) : 'À confirmer' }}<span class="pill red">Attendue</span></div>
                    </div>
                @empty
                    <div class="empty"><div class="empty-mark">✓</div>Aucune arrivée prévue aujourd’hui.</div>
                @endforelse
            </div>
        </section>
        <section class="card dashboard-panel">
            <div class="card-header">
                <div><span class="panel-kicker">Activité</span><div class="section-title"><span class="section-dot"></span><h2>Réservations récentes</h2></div></div>
                <a class="button secondary small" href="{{ route('reservations.index', ['all' => 1]) }}">Tout voir <span aria-hidden="true">→</span></a>
            </div>
            <div class="table-wrap"><table><thead><tr><th>Client</th><th>Chambre</th><th>Séjour</th><th>État</th></tr></thead><tbody>
                @forelse($recentReservations as $reservation)
                    <tr><td><strong>{{ $reservation->client->first_name }} {{ $reservation->client->last_name }}</strong><div class="list-secondary">{{ $reservation->reference }}</div></td><td>{{ $reservation->room->number }}</td><td>{{ $reservation->arrival_date->format('d/m') }} – {{ $reservation->departure_date->format('d/m') }}</td><td><span class="pill {{ $reservation->status === 'en_cours' ? 'green' : ($reservation->status === 'terminee' || $reservation->status === 'annulee' ? 'gray' : 'red') }}">{{ str_replace('_', ' ', ucfirst($reservation->status)) }}</span></td></tr>
                @empty
                    <tr><td colspan="4" class="empty">Vos réservations apparaîtront ici.</td></tr>
                @endforelse
            </tbody></table></div>
        </section>
    </div>
    <div class="stack">
        <section class="card dashboard-panel">
            <div class="card-header">
                <div><span class="panel-kicker">Opérations</span><div class="section-title"><span class="section-dot gold"></span><h2>Ménage prioritaire</h2></div></div>
                <a class="button secondary small" href="{{ route('housekeeping.index') }}">Ouvrir <span aria-hidden="true">→</span></a>
            </div>
            <div class="card-body">
                @forelse($tasks as $task)
                    <div class="list-row"><div><div class="list-primary">Chambre {{ $task->room->number }}</div><div class="list-secondary">{{ $task->task_type === 'entretien_leger' ? 'Entretien léger · accord du client' : 'Départ du jour · remise en état' }}</div></div><span class="pill {{ $task->task_type === 'entretien_leger' ? 'teal' : 'gold' }}">{{ $task->task_type === 'entretien_leger' ? 'Entretien' : 'Prioritaire' }}</span></div>
                @empty
                    <div class="empty"><div class="empty-mark">✳</div>Aucune chambre en attente de nettoyage.</div>
                @endforelse
            </div>
        </section>
        <section class="card dashboard-panel">
            <div class="card-header"><div><span class="panel-kicker">Aujourd’hui</span><div class="section-title"><span class="section-dot"></span><h2>Départs du jour</h2></div></div><span class="pill gray">{{ $departures->count() }} prévus</span></div>
            <div class="card-body">
                @forelse($departures as $reservation)
                    <div class="list-row"><div><div class="list-primary">{{ $reservation->client->first_name }} {{ $reservation->client->last_name }}</div><div class="list-secondary">Chambre {{ $reservation->room->number }}</div></div><span class="pill green">En séjour</span></div>
                @empty
                    <div class="empty">Aucun départ prévu aujourd’hui.</div>
                @endforelse
            </div>
        </section>
    </div>
</div>
@endsection

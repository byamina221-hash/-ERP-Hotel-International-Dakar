@if($showHeader ?? true)
    <div class="client-modal-summary">
        <span class="client-modal-avatar">{{ mb_strtoupper(mb_substr($client->first_name, 0, 1).mb_substr($client->last_name, 0, 1)) }}</span>
        <div><span class="eyebrow">Fiche client</span><h2>{{ $client->first_name }} {{ $client->last_name }}</h2><p class="page-subtitle">{{ $client->phone ?: 'Téléphone non renseigné' }} · {{ $client->email ?: 'E-mail non renseigné' }}</p></div>
        <span class="pill teal">{{ $client->reservations->count() }} séjour(s)</span>
    </div>
@endif
<div class="dashboard-grid client-details-grid">
    <section class="card">
        <div class="card-header"><h2>Historique des séjours</h2><span class="pill teal">{{ $client->reservations->count() }}</span></div>
        <div class="table-wrap"><table><thead><tr><th>Référence</th><th>Chambre</th><th>Dates</th><th>Montant</th><th>Statut</th></tr></thead><tbody>
            @forelse($client->reservations->sortByDesc('arrival_date') as $reservation)
                <tr><td><strong>{{ $reservation->reference }}</strong></td><td>{{ $reservation->room->number }} · {{ $reservation->room->type->name }}</td><td>{{ $reservation->arrival_date->format('d/m/Y') }} – {{ $reservation->departure_date->format('d/m/Y') }}</td><td>{{ number_format((float)$reservation->total_amount, 0, ',', ' ') }} XOF</td><td><span class="pill {{ $reservation->status === 'en_cours' ? 'green' : ($reservation->status === 'attendue' ? 'red' : 'gray') }}">{{ ucfirst(str_replace('_',' ', $reservation->status)) }}</span></td></tr>
            @empty
                <tr><td colspan="5" class="empty">Aucun séjour associé à cette fiche.</td></tr>
            @endforelse
        </tbody></table></div>
    </section>
    <div class="stack">
        <section class="card">
            <div class="card-header"><h2>Informations</h2></div>
            <div class="card-body">
                <div class="list-row"><span class="list-secondary">Téléphone</span><strong>{{ $client->phone ?: '—' }}</strong></div>
                <div class="list-row"><span class="list-secondary">E-mail</span><strong>{{ $client->email ?: '—' }}</strong></div>
                <div class="list-row"><span class="list-secondary">Nationalité</span><strong>{{ $client->nationality ?: '—' }}</strong></div>
                <div class="list-row"><span class="list-secondary">Naissance</span><strong>{{ $client->birth_date?->format('d/m/Y') ?: '—' }}</strong></div>
                <div class="list-row"><span class="list-secondary">Pièce</span><strong>{{ $client->id_document_type ?: '—' }} {{ $client->id_document_number }}</strong></div>
            </div>
        </section>
        <section class="card"><div class="card-header"><h2>Notes internes</h2></div><div class="card-body">{{ $client->notes ?: 'Aucune note.' }}</div></section>
    </div>
</div>

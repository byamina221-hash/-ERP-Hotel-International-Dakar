@extends('layouts.app')
@section('title', 'Clients')
@section('content')
<div class="page-heading">
    <div><span class="eyebrow">Relation client</span><h1>Fiches clients</h1><p class="page-subtitle">Retrouvez les coordonnées et l’historique des séjours de vos clients.</p></div>
    <a class="button" href="#nouveau-client" onclick="document.getElementById('nouveau-client').open=true">＋ Ajouter un client</a>
</div>
<details class="details-form" id="nouveau-client" style="margin-bottom:17px" @if($errors->any() || session('duplicateClients')) open @endif>
    <summary>＋ Créer une fiche client</summary>
    <div class="details-content"><form method="post" action="{{ route('clients.store') }}">@csrf
        <div class="form-grid">
            <div class="field"><label>Prénom</label><input name="first_name" value="{{ old('first_name') }}" required maxlength="100"></div>
            <div class="field"><label>Nom</label><input name="last_name" value="{{ old('last_name') }}" required maxlength="100"></div>
            <div class="field"><label>Téléphone</label><input name="phone" value="{{ old('phone') }}" type="tel" maxlength="30"></div>
            <div class="field"><label>E-mail</label><input name="email" value="{{ old('email') }}" type="email" maxlength="150"></div>
            <div class="field"><label>Nationalité</label><input name="nationality" maxlength="60"></div>
            <div class="field"><label>Date de naissance</label><input name="birth_date" type="date" max="{{ today()->subDay()->toDateString() }}"></div>
            <div class="field"><label>Type de pièce</label><select name="id_document_type"><option value="">Non renseigné</option><option>Carte d’identité</option><option>Passeport</option><option>Carte consulaire</option><option>Autre</option></select></div>
            <div class="field"><label>Numéro de pièce</label><input name="id_document_number" maxlength="80"></div>
            <div class="field full"><label>Notes internes</label><textarea name="notes" maxlength="2000"></textarea></div>
        </div>
        @if(session('duplicateClients'))
            <div class="flash warning" style="margin-top:14px"><strong>Vérifiez les fiches similaires avant de continuer :</strong>
                <ul style="margin:8px 0 0;padding-left:20px">@foreach(session('duplicateClients') as $similarClient)<li><a href="{{ route('clients.show', $similarClient['id']) }}" style="font-weight:650;text-decoration:underline">{{ $similarClient['first_name'] }} {{ $similarClient['last_name'] }}</a>{{ $similarClient['phone'] ? ' · '.$similarClient['phone'] : '' }}</li>@endforeach</ul>
                <label style="display:flex;align-items:flex-start;gap:8px;margin-top:12px"><input type="checkbox" name="confirm_duplicate" value="1" required><span>J’ai vérifié ces fiches et confirme qu’il s’agit d’un nouveau client.</span></label>
            </div>
        @endif
        <div class="form-actions"><button class="button" type="submit">{{ session('duplicateClients') ? 'Confirmer la création' : 'Enregistrer la fiche' }}</button></div>
    </form></div>
</details>
<section class="card">
    <form class="toolbar" method="get" action="{{ route('clients.index') }}"><input type="search" name="search" value="{{ request('search') }}" placeholder="Nom, prénom ou téléphone…"><button class="button secondary small">Rechercher</button><span class="list-secondary">{{ $clients->total() }} client(s) enregistré(s)</span></form>
    <div class="table-wrap"><table><thead><tr><th>Client</th><th>Contact</th><th>Nationalité</th><th>Séjours</th><th>Pièce d’identité</th><th></th></tr></thead><tbody>
        @forelse($clients as $client)<tr>
            <td><strong>{{ $client->first_name }} {{ $client->last_name }}</strong><div class="list-secondary">Fiche n° {{ str_pad((string)$client->id, 5, '0', STR_PAD_LEFT) }}</div></td>
            <td>{{ $client->phone ?: '—' }}<div class="list-secondary">{{ $client->email ?: '' }}</div></td>
            <td>{{ $client->nationality ?: '—' }}</td>
            <td><span class="pill teal">{{ $client->reservations_count }}</span></td>
            <td>{{ $client->id_document_type ?: '—' }}<div class="list-secondary">{{ $client->id_document_number ?: '' }}</div></td>
            <td><a class="button secondary small" href="{{ route('clients.show', $client) }}">Historique →</a></td>
        </tr>@empty<tr><td colspan="6" class="empty">Aucun client enregistré. Créez une fiche pour préparer une réservation.</td></tr>@endforelse
    </tbody></table></div>
    <div class="pagination"><span>Page {{ $clients->currentPage() }} sur {{ max(1,$clients->lastPage()) }}</span><span>@if($clients->previousPageUrl())<a href="{{ $clients->previousPageUrl() }}">← Précédent</a>@endif &nbsp; @if($clients->nextPageUrl())<a href="{{ $clients->nextPageUrl() }}">Suivant →</a>@endif</span></div>
</section>
@endsection

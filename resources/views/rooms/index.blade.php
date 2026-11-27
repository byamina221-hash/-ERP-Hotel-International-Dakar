@extends('layouts.app')
@php($canManageRooms = auth()->user()->hasRole('chef_reception', 'direction'))
@section('title', $canManageRooms ? 'Chambres & tarifs' : 'État des chambres')
@section('content')
<div class="page-heading"><div><span class="eyebrow">Hébergement</span><h1>{{ $canManageRooms ? 'Chambres & tarifs' : 'État des chambres' }}</h1><p class="page-subtitle">{{ $canManageRooms ? 'Configurez les types de chambres et les tarifs de base en XOF.' : 'Consultez en lecture seule l’état des chambres.' }}</p></div></div>
@if($canManageRooms)
<div class="dashboard-grid" style="margin-bottom:17px">
    <details class="details-form" open><summary>＋ Ajouter un type de chambre</summary><div class="details-content"><form method="post" action="{{ route('rooms.types.store') }}">@csrf
        <div class="form-grid"><div class="field"><label>Nom du type</label><input name="name" required maxlength="80" placeholder="Ex. Standard"></div><div class="field"><label>Tarif par nuit (XOF)</label><input name="nightly_rate" type="number" step="0.01" min="0" value="0" required></div><div class="field"><label>Capacité maximale</label><input name="capacity" type="number" min="1" max="20" value="2" required></div><div class="field"><label>Description (facultative)</label><input name="description" maxlength="255"></div></div><div class="form-actions"><button class="button">Créer le type</button></div>
    </form></div></details>
    <details class="details-form" open><summary>＋ Ajouter une chambre</summary><div class="details-content"><form method="post" action="{{ route('rooms.store') }}">@csrf
        <div class="form-grid"><div class="field"><label>Numéro de chambre</label><input name="number" required maxlength="20"></div><div class="field"><label>Type</label><select name="room_type_id" required><option value="">Choisir…</option>@foreach($types as $type)<option value="{{ $type->id }}">{{ $type->name }} · {{ number_format((float)$type->nightly_rate,0,',',' ') }} XOF</option>@endforeach</select></div><div class="field"><label>Étage (facultatif)</label><input name="floor" type="number" min="0"></div></div><div class="form-actions"><button class="button" @disabled($types->isEmpty())>Ajouter la chambre</button></div>@if($types->isEmpty())<p class="list-secondary">Créez un type avant d’ajouter une chambre.</p>@endif
    </form></div></details>
</div>
@endif
<section class="card" style="margin-bottom:17px"><div class="card-header"><h2>Parc de chambres</h2><span class="pill teal">{{ $rooms->where('is_active',true)->count() }} active(s)</span></div>
    <div class="table-wrap"><table><thead><tr><th>Chambre</th><th>Type</th><th>Étage</th>@if($canManageRooms)<th>Tarif / nuit</th>@endif<th>État actuel</th><th>Disponibilité</th></tr></thead><tbody>
        @forelse($rooms as $room)<tr><td><strong>{{ $room->number }}</strong></td><td>{{ $room->type->name }}</td><td>{{ $room->floor ?? '—' }}</td>@if($canManageRooms)<td>{{ number_format((float)$room->type->nightly_rate,0,',',' ') }} XOF</td>@endif<td><span class="pill {{ $room->state === 'libre' ? 'green' : ($room->state === 'occupee' ? 'red' : 'gold') }}">{{ ['libre' => 'Libre', 'reservee' => 'Réservée', 'occupee' => 'Occupée', 'a_nettoyer' => 'À nettoyer'][$room->state] ?? ucfirst($room->state) }}</span></td><td>{{ $room->is_active ? 'Active' : 'Désactivée' }}</td></tr>@empty<tr><td colspan="{{ $canManageRooms ? 6 : 5 }}" class="empty">Aucune chambre configurée.</td></tr>@endforelse
    </tbody></table></div>
</section>
@if($canManageRooms)
<section class="card"><div class="card-header"><div><h2>Types & tarifs</h2><p class="list-secondary">Modifier un tarif ne change pas les séjours déjà enregistrés.</p></div></div>
    <div class="table-wrap"><table><thead><tr><th>Type</th><th>Capacité</th><th>Tarif actuel</th><th>Nouveau tarif (XOF)</th></tr></thead><tbody>
        @forelse($types as $type)<tr><td><strong>{{ $type->name }}</strong><div class="list-secondary">{{ $type->description }}</div></td><td>{{ $type->capacity }} personne(s)</td><td>{{ number_format((float)$type->nightly_rate,0,',',' ') }} XOF</td><td><form method="post" action="{{ route('rooms.types.rate', $type) }}" style="display:flex;gap:7px;align-items:center">@csrf @method('PUT')<input style="width:140px;min-height:31px;padding:5px 8px;border:1px solid var(--line);border-radius:6px" type="number" name="nightly_rate" step="0.01" min="0" value="{{ $type->nightly_rate }}" required><button class="button secondary small">Mettre à jour</button></form></td></tr>@empty<tr><td colspan="4" class="empty">Aucun type configuré.</td></tr>@endforelse
    </tbody></table></div>
</section>
@endif
@endsection

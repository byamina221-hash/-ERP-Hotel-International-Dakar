@extends('layouts.app')
@section('title', 'Chambres et ménage')
@section('content')
@php
    $canCompleteTasks = auth()->user()->hasRole('chef_reception', 'etage');
@endphp
<div class="housekeeping-page">
    <div class="page-heading">
        <div>
            <span class="eyebrow">Service d’étage</span>
            <h1>Liste de ménage · {{ $date->translatedFormat('l d F') }}</h1>
        </div>
        <div class="housekeeping-page-actions">
            <form class="housekeeping-date-filter" method="get" action="{{ route('housekeeping.index') }}">
                <label for="housekeeping-date">Date de service</label>
                <input id="housekeeping-date" type="date" name="date" value="{{ $date->toDateString() }}" required>
                <button class="button secondary small" type="submit">Afficher</button>
            </form>
            <button class="button" type="button" onclick="window.print()">Imprimer</button>
        </div>
    </div>
    <section class="card housekeeping-list">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>Chambre</th><th>Statut</th><th>Consigne</th><th>Agent</th><th>Action</th></tr>
                </thead>
                <tbody>
                    @forelse($tasks as $task)
                        @php
                            $isCheckout = $task->task_type === 'remise_en_etat';
                            $isArrival = $task->task_type === 'preparation_arrivee';
                            $isLight = $task->task_type === 'entretien_leger';
                            $canCompleteTask = $canCompleteTasks && $task->status === 'a_faire'
                                && (! $isArrival || $task->task_date->isToday());
                        @endphp
                        <tr>
                            <td><strong>{{ $task->room->number }}</strong><div class="list-secondary">{{ $task->room->type->name }}</div></td>
                            <td>
                                @if($isCheckout && $task->status === 'a_faire')
                                    <span class="pill departed">Parti</span>
                                @elseif($isArrival)
                                    <span class="pill expected">Attendu le {{ $task->task_date->translatedFormat('d M') }}</span>
                                @elseif($isLight)
                                    <span class="pill installed">Installé</span>
                                @else
                                    <span class="pill green">Propre</span>
                                @endif
                            </td>
                            <td>
                                @if($isCheckout)
                                    {{ $task->status === 'a_faire' ? 'À nettoyer en priorité' : 'Nettoyage terminé' }}
                                @elseif($isArrival)
                                    {{ $task->status === 'a_faire' ? 'Prête avant 14 h' : 'Chambre prête pour l’arrivée' }}
                                @elseif($isLight)
                                    {{ $task->status === 'a_faire' ? 'Entretien léger si le client est d’accord' : 'Entretien léger effectué' }}
                                    <div class="list-secondary">Accord du client confirmé</div>
                                @else
                                    Chambre propre
                                @endif
                            </td>
                            <td>{{ $task->assignee?->name ?? 'À attribuer' }}</td>
                            <td>
                                @if($canCompleteTask)
                                    <form method="post" action="{{ route('housekeeping.complete', $task) }}">
                                        @csrf
                                        <button class="button small" type="submit">{{ $isLight ? 'Marquer effectué' : 'Marquer propre' }}</button>
                                    </form>
                                @else
                                    <span aria-label="Aucune action">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty">Aucune tâche de ménage pour cette date.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <p class="housekeeping-help">Les départs sont prioritaires. Une chambre propre pour une arrivée reste réservée ; un entretien léger ne libère jamais une chambre occupée.</p>
</div>
@endsection

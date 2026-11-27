@extends('layouts.app')
@section('title', 'Notes d’équipe')
@section('content')
<div class="page-heading"><div><span class="eyebrow">Transmission</span><h1>Cahier d’équipe</h1><p class="page-subtitle">Les informations utiles sont datées et signées automatiquement.</p></div></div>
<details class="details-form" open style="margin-bottom:17px"><summary>＋ Ajouter une note</summary><div class="details-content"><form method="post" action="{{ route('notes.store') }}">@csrf
    <div class="field"><label>Message de transmission</label><textarea name="content" required minlength="3" maxlength="5000" placeholder="Consignes, suivi client, incident à traiter…">{{ old('content') }}</textarea></div>
    <div class="form-actions"><button class="button">Publier la note</button><span class="list-secondary" style="align-self:center">Votre nom et l’heure sont enregistrés automatiquement.</span></div>
</form></div></details>
<section class="card">
    <form class="toolbar" method="get" action="{{ route('notes.index') }}"><label style="color:var(--muted);font-size:12px">Notes du</label><input type="date" name="date" value="{{ $date->toDateString() }}"><button class="button secondary small">Filtrer</button></form>
    <div class="card-body">
        @forelse($notes as $note)<article style="padding:17px 0;border-bottom:1px solid var(--line)">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:10px"><div style="display:flex;align-items:center;gap:10px"><span class="avatar">{{ mb_strtoupper(mb_substr($note->author->name, 0, 1)) }}</span><div><strong style="font-size:12px">{{ $note->author->name }}</strong><div class="list-secondary"><time data-local-datetime datetime="{{ $note->created_at->toIso8601String() }}">{{ $note->created_at->format('d/m/Y à H:i') }}</time></div></div></div><span class="pill teal">Transmission</span></div>
            <p style="margin:0 0 0 46px;line-height:1.7;color:#42515d;white-space:pre-line">{{ $note->content }}</p>
        </article>@empty<div class="empty"><div class="empty-mark">▤</div>Aucune note à cette date.</div>@endforelse
    </div>
    <div class="pagination"><span>{{ $notes->total() }} note(s)</span><span>@if($notes->previousPageUrl())<a href="{{ $notes->previousPageUrl() }}">← Précédent</a>@endif &nbsp; @if($notes->nextPageUrl())<a href="{{ $notes->nextPageUrl() }}">Suivant →</a>@endif</span></div>
</section>
@endsection

@extends('layouts.app')
@section('title', 'Historique client')
@section('content')
<div class="page-heading"><div><a href="{{ route('clients.index') }}" class="list-secondary">← Retour aux clients</a><span class="eyebrow" style="display:block;margin-top:12px">Historique client</span><h1>{{ $client->first_name }} {{ $client->last_name }}</h1></div></div>
@include('clients.partials.details', ['showHeader' => false])
@endsection

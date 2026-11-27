<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Accueil') · Hôtel International Dakar</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<input class="mobile-toggle" type="checkbox" id="mobile-nav">
<div class="app-shell">
    <aside class="sidebar">
        <a class="brand" href="{{ route(auth()->user()->hasRole('etage') ? 'housekeeping.index' : (auth()->user()->hasRole('reception') ? 'reservations.index' : 'dashboard')) }}">
            <span class="brand-mark">HI</span>
            <span><span class="brand-title">Hôtel International</span><span class="brand-caption">Dakar · Gestion hôtelière</span></span>
        </a>
        <label class="sidebar-close" for="mobile-nav" aria-label="Fermer le menu">×</label>
        <nav>
            <p class="nav-caption">Espace de travail</p>
            <div class="nav-list">
                @if(auth()->user()->hasRole('chef_reception', 'direction'))
                    <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}"><span class="nav-icon">◫</span> Tableau de bord</a>
                @endif
                @if(auth()->user()->hasRole('reception', 'chef_reception', 'direction'))
                    <a class="nav-link {{ request()->routeIs('reservations.*') ? 'active' : '' }}" href="{{ route('reservations.index') }}"><span class="nav-icon">▦</span> Planning & réservations</a>
                @endif
                @if(auth()->user()->hasRole('reception', 'chef_reception'))
                    <a class="nav-link {{ request()->routeIs('clients.*') ? 'active' : '' }}" href="{{ route('clients.index') }}"><span class="nav-icon">♙</span> Clients</a>
                    <a class="nav-link {{ request()->routeIs('payments.*') ? 'active' : '' }}" href="{{ route('payments.index') }}"><span class="nav-icon">◉</span> Paiements</a>
                    <a class="nav-link {{ request()->routeIs('notes.*') ? 'active' : '' }}" href="{{ route('notes.index') }}"><span class="nav-icon">▤</span> Notes d’équipe</a>
                @endif
                @if(auth()->user()->hasRole('etage', 'reception', 'chef_reception', 'direction'))
                    <a class="nav-link {{ request()->routeIs('housekeeping.*') ? 'active' : '' }}" href="{{ route('housekeeping.index') }}"><span class="nav-icon">✳</span> Chambres et ménage</a>
                @endif
                @if(auth()->user()->hasRole('reception'))
                    <a class="nav-link {{ request()->routeIs('rooms.*') ? 'active' : '' }}" href="{{ route('rooms.index') }}"><span class="nav-icon">⌂</span> État des chambres</a>
                @endif
                @if(auth()->user()->hasRole('chef_reception', 'direction'))
                    <p class="nav-caption" style="margin-top:22px">Administration</p>
                    <a class="nav-link {{ request()->routeIs('rooms.*') ? 'active' : '' }}" href="{{ route('rooms.index') }}"><span class="nav-icon">⌂</span> Chambres & tarifs</a>
                    <a class="nav-link {{ request()->routeIs('settings.*') ? 'active' : '' }}" href="{{ route('settings.index') }}"><span class="nav-icon">⚙</span> Paramètres hôtel</a>
                @endif
                @if(auth()->user()->hasRole('direction'))
                    <a class="nav-link {{ request()->routeIs('users.*') ? 'active' : '' }}" href="{{ route('users.index') }}"><span class="nav-icon">♧</span> Utilisateurs</a>
                @endif
            </div>
        </nav>
        <div class="sidebar-bottom">
            <div class="user-mini">
                <span class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                <span><span class="user-name">{{ auth()->user()->name }}</span><span class="user-role">{{ auth()->user()->role?->name ?? 'Équipe' }}</span></span>
            </div>
            <a class="logout-button" style="display:inline-block" href="{{ route('profile.show') }}">⚙ &nbsp; Mon compte</a>
            <form method="post" action="{{ route('logout') }}">@csrf<button class="logout-button" type="submit">↪ &nbsp; Se déconnecter</button></form>
        </div>
    </aside>
    <div class="main-column">
        <header class="topbar">
            <div style="display:flex;align-items:center;gap:12px">
                <label class="mobile-trigger" for="mobile-nav" aria-label="Ouvrir le menu">☰</label>
                <span class="breadcrumb">Hôtel International Dakar <span style="padding:0 6px;color:#c5cdd2">/</span> @yield('title', 'Accueil')</span>
            </div>
            <div class="topbar-actions"><span class="role-badge"><span class="role-indicator"></span>{{ auth()->user()->role?->name ?? 'Collaborateur' }}</span><span class="today-label"><span class="today-date" data-local-date>{{ now()->translatedFormat('l d F Y') }}</span><time class="local-clock" data-local-clock>{{ now()->format('H:i:s') }}</time></span><a class="avatar topbar-avatar" href="{{ route('profile.show') }}" aria-label="Ouvrir mon compte">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</a></div>
        </header>
        <main class="main-content">
            @if(session('success'))<div class="flash">{{ session('success') }}</div>@endif
            @if(session('warning'))<div class="flash warning">{{ session('warning') }}</div>@endif
            @if($errors->any())<div class="flash error">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>

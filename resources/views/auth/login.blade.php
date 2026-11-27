<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Connexion · Hôtel International Dakar</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<div class="login-screen">
    <section class="login-art" aria-label="Hôtel International Dakar">
        <div class="login-message">
            <a class="brand" href="{{ route('login') }}"><span class="brand-mark">HI</span><span><span class="brand-title">Hôtel International</span><span class="brand-caption">Dakar · VDN</span></span></a>
            <div class="login-copy">
                <span class="login-kicker">Hôtel International Dakar</span>
                <h1>L’hospitalité,<br>en toute maîtrise.</h1>
                <p>Les réservations, les équipes et les opérations de votre hôtel réunies dans un seul espace.</p>
            </div>
        </div>
        <div class="login-foot">ERP Hôtel International Dakar <span>·</span> Accès réservé aux collaborateurs</div>
    </section>
    <section class="login-form-side">
        <form class="login-box" method="post" action="{{ route('login.store') }}">
            @csrf
            <span class="login-form-mark">HI <span>·</span> DAKAR</span>
            <h2>Bienvenue<br>à nouveau</h2>
            <p>Connectez-vous à votre espace professionnel.</p>
            @if($errors->any())<div class="flash error">{{ $errors->first() }}</div>@endif
            <div class="field"><label for="email">Adresse e-mail</label><input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus></div>
            <div class="field"><label for="password">Mot de passe</label><div class="password-field"><input id="password" name="password" type="password" autocomplete="current-password" required><button class="password-toggle" type="button" aria-label="Afficher le mot de passe" aria-controls="password" aria-pressed="false" data-password-toggle><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.8"/></svg></button></div></div>
            <label class="remember-option"><input type="checkbox" name="remember" value="1"> Rester connecté</label>
            <button class="button login-submit" type="submit">Se connecter <span>→</span></button>
            <p class="login-help">Besoin d’un accès ? Contactez la direction.</p>
        </form>
    </section>
</div>
</body>
</html>

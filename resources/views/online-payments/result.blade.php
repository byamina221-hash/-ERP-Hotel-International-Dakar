<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Résultat du paiement · Hôtel International Dakar</title>
    @vite(['resources/css/app.css'])
</head>
<body style="min-height:100vh;display:grid;place-items:center;padding:24px;background:#f4f7f6">
    @php
        $statusCopy = [
            'paid' => ['Paiement confirmé', 'Le règlement Wave a été vérifié et enregistré pour votre réservation.', 'green'],
            'expired' => ['Lien expiré', 'Ce lien de paiement Wave a expiré. Contactez la réception pour obtenir un nouveau lien.', 'gray'],
            'failed' => ['Paiement non abouti', 'Wave n’a pas confirmé le règlement. Vous pouvez réessayer ou contacter la réception.', 'red'],
        ];
        [$heading, $message, $tone] = $statusCopy[$link->status] ?? [
            'Vérification en cours',
            $verificationError
                ? 'La confirmation Wave est momentanément indisponible. Aucun paiement n’a été enregistré ; la réception pourra vérifier le statut.'
                : 'Le paiement n’est pas encore confirmé. La réception pourra vérifier son statut si nécessaire.',
            'gold',
        ];
    @endphp
    <main class="card" style="width:min(520px,100%);padding:30px">
        <div class="brand" style="padding:0 0 22px">
            <span class="brand-mark">HI</span>
            <span><span class="brand-title">Hôtel International</span><span class="brand-caption">Dakar · Paiement sécurisé</span></span>
        </div>
        <span class="pill {{ $tone }}">Wave</span>
        <h1 style="margin:14px 0 8px">{{ $heading }}</h1>
        <p class="page-subtitle">{{ $message }}</p>
        <p class="list-secondary" style="margin-top:18px">Référence de paiement : {{ $link->order_id }}</p>
    </main>
</body>
</html>

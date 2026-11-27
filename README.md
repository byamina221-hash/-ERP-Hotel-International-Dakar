# ERP Hôtel International Dakar

ERP hôtelier Laravel, en français et adapté aux usages de l’Hôtel International Dakar. Cette version couvre le périmètre **phase 1** des spécifications : réservations et planning coloré, clients, paiements multi-devises, documents imprimables, ménage, notes d’équipe, tableau de bord, comptes et rôles.

Le paiement Wave en ligne est disponible avec un lien dynamique par réservation. L’intégration Orange Money reste désactivée tant que la documentation Web Payment officielle pour le Sénégal n’est pas confirmée. La liaison automatique avec Booking et l’interface tablette sont prévues en phase 2. La liaison avec Cinque Stella reste à confirmer : le tableau BF-70 du document la classe en phase 1, tandis que son introduction la place en phase 2 ; aucun accès ni format d’échange n’a été fourni.

## Installation locale (SQLite)

Prérequis : PHP 8.2+, Composer, Node.js et npm.

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate --seed
npm.cmd install
npm.cmd run build
php artisan serve
```

Ouvrez `http://127.0.0.1:8000`.

Pour activer les paiements Wave en production, configurez `WAVE_API_KEY` et `APP_URL` avec l’URL publique HTTPS du site. Les clés restent uniquement sur le serveur; n’inscrivez jamais de clé dans le dépôt. Les paiements sont enregistrés après vérification de la session auprès de Wave, à l’arrivée du client sur le lien de retour ou lors d’une vérification depuis la réservation.

Le compte local de démonstration créé par le seeder est :

- E-mail : `direction@hotel.local`
- Mot de passe initial : `Hotel2026!`

Changez-le dès la première connexion dans **Mon compte**. Ce compte est prévu pour le développement local et ne doit pas être utilisé en production. La base est fournie sans chambres ni tarifs inventés : la direction doit configurer les types de chambres, les tarifs et les numéros réels avant l’exploitation.

Pour développer les styles en direct, lancez `npm.cmd run dev` dans un second terminal.

## Import MySQL avec phpMyAdmin

1. Créez une base vide (par exemple `erp_hotel`) dans phpMyAdmin.
2. Sélectionnez-la, puis importez [`database/erp_hotel_phpmyadmin.sql`](database/erp_hotel_phpmyadmin.sql).
3. Configurez les variables de connexion MySQL dans `.env` (`DB_CONNECTION=mysql`, hôte, base, utilisateur et mot de passe).
4. Lancez `php artisan config:clear`, puis `php artisan serve`.

Le script SQL autonome crée les tables Laravel nécessaires, les tables métier, les rôles, les permissions, les paramètres de départ et un compte local de démonstration. Il inscrit aussi les migrations comme déjà appliquées ; **ne créez pas une seconde base par les migrations**. Après avoir configuré `.env`, `php artisan migrate --force` peut être utilisé pour appliquer d’éventuelles migrations futures.

Identifiants de démonstration MySQL : `direction@hotel.local` / `Hotel2026!` (à changer immédiatement).

## Règles opérationnelles

- Les séjours se chevauchant sur une même chambre sont refusés ; le jour de départ est disponible pour le prochain séjour.
- Les chambres sont disponibles à partir de 14 h. Le supplément d’arrivée anticipée est configurable ; il est estimé à la réservation puis recalculé d’après l’heure réelle au check-in.
- L’horloge et les horodatages affichés suivent le fuseau local du navigateur ; les heures de check-in et de paiement sont converties vers `Africa/Dakar` avant validation des règles métier.
- Les paiements conservent devise, taux utilisé et équivalent XOF. Les règlements supérieurs au solde sont refusés.
- Le check-out refuse une clôture avec solde dû, sauf confirmation explicite, génère la facture et crée une tâche de remise en état prioritaire. La chambre ne redevient disponible qu’après avoir été marquée propre.
- Avec l’accord du client au check-in, des tâches d’entretien léger sont planifiées pendant le séjour ; leur clôture ne libère pas la chambre.
- La création d’une fiche client s’interrompt devant un nom ou téléphone déjà enregistré : la réception vérifie l’historique avant de confirmer un éventuel doublon.
- Les réservations annulées restent dans l’historique ; les notes d’équipe sont signées automatiquement et ne sont pas modifiables.
- Les comptes sont séparés par rôle, les comptes désactivés sont refusés, les actions métier sont journalisées et les sessions expirent après 30 minutes d’inactivité.
- Les confirmations, devis, factures et fiches d’arrivée sont des pages imprimables (Imprimer / Enregistrer en PDF depuis le navigateur).

## Rôles fournis

- **Réceptionniste** : réservations, clients, paiements et notes d’équipe ; état des chambres et liste de ménage en lecture seule.
- **Cheffe de réception** : fonctions de réception, ménage, tableau de bord, chambres et paramètres.
- **Service d’étage** : liste du ménage et mise à jour des chambres nettoyées.
- **Direction** : tableau de bord, chambres, paramètres et administration des utilisateurs (création, désactivation et réinitialisation de mot de passe).

Le projet reste une base ERP à valider et à sécuriser avant une mise en production : comptes nominatifs, secrets de déploiement, sauvegardes, HTTPS, politiques de conservation des données et configuration conforme aux obligations applicables doivent être traités pour l’environnement réel.

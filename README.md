# Terrain TN

Application Laravel de recherche, réservation et gestion de terrains sportifs en Tunisie. Toutes les pages sont rendues avec Laravel Blade.

## Prérequis

- PHP 8.4.1+
- Composer 2
- MySQL 8+ ou SQLite pour une démonstration locale

## Installation

```powershell
cd backend
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

Ouvrez `http://localhost:8000`. Configurez la base de données dans `backend/.env`.

## E-mail et tâches planifiées

Pour les tests locaux, le mode `MAIL_MAILER=log` écrit les e-mails dans les journaux Laravel. Pour un SMTP réel, renseignez :

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=127.0.0.1
MAIL_PORT=2525
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_ENCRYPTION=null
MAIL_FROM_ADDRESS="hello@example.tn"
MAIL_FROM_NAME="Terrain TN"
```

Dans un terminal séparé, lancez les tâches planifiées Laravel :

```powershell
cd backend
php artisan schedule:work
```

Cette commande expire les invitations et traite les tâches de matchs configurées dans `routes/console.php`.

## Espace joueur

- Terrains, filtres, promotions et créneaux disponibles.
- Réservations, déplacements, annulations, favoris et avis 1 à 5 étoiles.
- Matchs ouverts ou fermés sur invitation.
- Page des invitations pour accepter ou refuser.

## Espace propriétaire

- CRUD des clubs et des terrains.
- Publication du club après les informations obligatoires.
- Consultation et filtrage des réservations reçues; annulation d'une réservation confirmée avec motif.
- Réponses aux avis des joueurs.

## Démonstration

Les seeders créent uniquement des données de démonstration fictives. Ils ne sont pas destinés aux environnements de production.

```powershell
cd backend
php artisan migrate:fresh --seed
php artisan db:seed --class=PlayerScenarioSeeder
php artisan test
```

Comptes de démonstration, mot de passe commun : `password` :

| Rôle | Adresse |
| --- | --- |
| Joueur | `player1@terrain.tn` |
| Joueur | `player2@terrain.tn` |
| Propriétaire | `owner1@terrain.tn` |


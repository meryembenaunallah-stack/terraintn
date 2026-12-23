# Terrain TN — application Laravel

Application Laravel 12 de réservation de terrains sportifs en Tunisie, entièrement rendue avec Blade. Le paiement est simulé : aucune donnée bancaire n’est collectée.

## Prérequis

- PHP 8.4.1 ou supérieur avec OpenSSL, PDO MySQL, Mbstring, Fileinfo et Ctype
- Composer 2
- MySQL 8 ou compatible

## Installation locale

1. Créez une base de données MySQL nommée `terrain_tn`.
2. Copiez `.env.example` vers `.env`, puis renseignez `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD`.
3. Dans un terminal ouvert dans le dossier `backend`, exécutez :

```powershell
composer install
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

L’application est accessible sur `http://localhost:8000`. Les formulaires utilisent la session Laravel, CSRF, la validation côté serveur et le middleware de rôles.

## E-mail

Le fichier `.env.example` utilise `MAIL_MAILER=log`. Pour envoyer réellement les invitations par e-mail, configurez SMTP :

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.tn
MAIL_PORT=587
MAIL_USERNAME=votre-utilisateur
MAIL_PASSWORD=votre-mot-de-passe
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS="reservations@terrain.tn"
MAIL_FROM_NAME="Terrain TN"
```

Gardez `MAIL_MAILER=log` pour les démonstrations locales sans serveur SMTP.

## Tâches planifiées

Dans un second terminal, lancez :

```powershell
php artisan schedule:work
```

La planification expire les invitations en attente et exécute les rappels et expirations des matchs toutes les dix minutes.

## API propriétaire et notifications

Toutes les routes ci-dessous sont préfixées par `/api/v1`, utilisent la session authentifiée et renvoient du JSON. Les routes `/owner/*` sont réservées au rôle `owner`; les ressources sont limitées aux clubs et terrains de l'utilisateur connecté.

| Méthode | Route | Description |
| --- | --- | --- |
| `GET` | `/notifications` | Notifications de l'utilisateur et nombre de notifications non lues. |
| `POST` | `/notifications/read` | Marquer comme lues les notifications fournies (`ids`) ou toutes (`all: true`). |
| `GET` | `/owner/onboarding` | État de reprise de l’assistant, club brouillon, terrains et champs obligatoires manquants. |
| `PUT` | `/owner/onboarding/step/{n}` | Enregistrer l’étape 1 à 5 de l’assistant. |
| `POST` | `/owner/onboarding/photos` | Envoyer un logo ou une photo (`kind=logo|photo`, `file` multipart; JPG/PNG/WEBP, 2 Mo maximum; 5 photos). |
| `DELETE` | `/owner/onboarding/photos/{photo}` | Supprimer une photo de galerie appartenant au club brouillon du propriétaire. |
| `POST` | `/owner/onboarding/publish` | Publier le club si les coordonnées obligatoires et un terrain actif sont présents. |
| `GET` | `/owner/dashboard?club=&from=&to=` | Indicateurs, nouvelles réservations des dernières 24 h, série journalière et agenda. |
| `GET` | `/owner/planning?date=&club=` | Créneaux des terrains avec état libre, réservé, match ouvert, bloqué ou passé. |
| `POST` | `/owner/bookings/{booking}/mark-paid` | Enregistrer un paiement simulé. |
| `POST` | `/owner/bookings/{booking}/mark-no-show` | Signaler une absence après la fin du créneau. |
| `GET` | `/owner/bookings?status=&from=&to=&club=&q=&per_page=&page=` | Réservations filtrées, coordonnées et détails des matchs. |
| `POST` | `/owner/bookings` | Créer une réservation sur place (`court_id`, `date`, `start_time`, `customer_name`, `customer_phone`). |
| `POST` | `/owner/courts/{court}/blocks` | Bloquer un créneau (`date`, `start_time`, `end_time`, `reason`). Refusé si une réservation active chevauche la plage. |
| `DELETE` | `/owner/courts/{court}/blocks` | Supprimer un blocage avec `block_id` dans le corps. |
| `DELETE` | `/owner/courts/{court}/blocks/{block}` | Supprimer un blocage appartenant à un terrain du propriétaire. |
| `PATCH` | `/owner/clubs/{club}/courts/{court}/active` | Activer ou désactiver un terrain (`is_active`); une réservation confirmée à venir empêche la désactivation. |
| `GET` | `/owner/reviews?club=&court=&page=&per_page=` | Avis, moyenne et répartition des notes. |
| `PUT` | `/owner/reviews/{review}/reply` | Publier ou modifier une réponse à un avis; le joueur en est notifié. |
| `GET` | `/owner/clubs` | Liste des clubs du propriétaire. |
| `POST`, `PUT`, `DELETE` | `/owner/clubs[/{club}]` | Créer, modifier ou supprimer un club appartenant au propriétaire. |
| `GET` | `/owner/clubs/{club}/courts` | Liste des terrains d'un club appartenant au propriétaire. |
| `POST`, `PUT`, `DELETE` | `/owner/clubs/{club}/courts[/{court}]` | Gérer les terrains du club; les accès croisés sont refusés. |
| `POST` | `/owner/clubs/{club}/courts/{court}/photo` | Téléverser/remplacer la photo d'un terrain (JPG, PNG ou WEBP, 2 Mo maximum). |

Toute réservation est confirmée immédiatement (`confirmed`). Le propriétaire ne peut ni accepter ni refuser une réservation; il peut uniquement annuler une réservation confirmée avec un motif obligatoire. Le joueur reçoit une notification de l'annulation et voit l'auteur et le motif. Les paiements et remboursements restent simulés et aucune donnée bancaire n'est collectée. Le mode de paiement sur place laisse la réservation confirmée et à régler; le propriétaire peut ensuite la marquer payée ou no-show. Les réservations sur place peuvent être associées à un nom et à un numéro de téléphone à 8 chiffres sans compte joueur.

Les routes d’onboarding sont réservées au rôle `owner` mais restent accessibles avant la fin du parcours. Les autres routes propriétaire nécessitent un onboarding terminé (`users.onboarding_completed_at` renseigné); les routes de profil restent accessibles.

Les nouveaux propriétaires sont guidés par l’assistant après leur inscription. Pour servir les fichiers envoyés sur le disque public, configurez le lien de stockage une fois avec `php artisan storage:link`.

Pour réinitialiser la base locale et recharger les données de démonstration, utilisez `php artisan migrate:fresh --seed`. Cette commande efface les données existantes de la base sélectionnée.

## Comptes de démonstration

Le seeder crée trois propriétaires (`owner1@terrain.tn` à `owner3@terrain.tn`) et dix joueurs (`player1@terrain.tn` à `player10@terrain.tn`). Le mot de passe de démonstration est `password` pour chacun. Ces comptes servent uniquement aux démonstrations locales ; ne les utilisez pas en production.

## Fonctionnalités

- Inscription, connexion et profil avec rôles joueur et propriétaire.
- Recherche et pagination des terrains avec filtres combinables, tri, disponibilités et promotions.
- Gestion des clubs et des terrains par leur propriétaire.
- Calcul des créneaux à la volée ; réservation transactionnelle avec verrouillage du terrain et paiement fictif.
- Planning et tableau de bord propriétaire, réservations sur place, blocage de créneaux, avis et réponses.
- Déplacement et annulation des réservations, matchs ouverts, favoris, notifications et avis.
- Seeders pour les villes, sports, clubs, terrains, réservations passées et futures, annulations, matchs, blocages, favoris et avis tunisiens.

## Parcours de bout en bout à vérifier

1. Connectez-vous comme `player1@terrain.tn`, réservez un créneau et vérifiez que le joueur voit immédiatement « Réservation confirmée » et que le propriétaire reçoit une notification.
2. Depuis le planning propriétaire, annulez une réservation confirmée en saisissant un motif. Le joueur doit recevoir une notification et voir « Annulée par le club » avec le motif.
4. Bloquez un créneau ou créez une réservation sur place dans le planning propriétaire; le créneau ne doit plus être proposé dans la recherche/disponibilité joueur.
5. Après un créneau terminé, publiez un avis comme joueur, répondez-y depuis l’espace propriétaire, puis vérifiez la réponse dans « Mes avis » et sur la fiche du terrain.
6. Inscrivez un nouveau compte avec le rôle propriétaire, complétez les cinq étapes et publiez le club. Il doit alors apparaître dans les résultats côté joueur; les clubs brouillons et terrains désactivés doivent rester invisibles.

## Validation

```powershell
php artisan test
vendor/bin/pint --test
```

La suite utilise SQLite en mémoire pour ses tests. L’application de démonstration est configurée pour MySQL dans `.env.example`.

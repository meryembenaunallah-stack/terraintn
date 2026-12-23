# TerrainTN : instructions pour Copilot
- Les pages de l'application sont rendues avec Laravel Blade ; ne pas créer de pages Vue.
- Les textes d'interface et messages utilisateur sont en français ; les identifiants de code sont en anglais.
- Ne pas modifier frontend/ pour le moment.
- Garder la logique métier dans app/Services. Toute écriture sur une réservation ou un match passe par App\Services\BookingService ou App\Services\MatchService, dans une transaction DB::transaction avec lockForUpdate ; un contrôleur n'écrit jamais directement.
- Tout changement d'état concernant l'autre partie (joueur ou club) appelle NotificationService::notify avec 'booking_id' dans data.
- Montants au format 60.000 TND (3 décimales). Afficher les dates selon la locale fr-TN.
- Chaque tâche se termine par l'exécution de php artisan test depuis backend/.

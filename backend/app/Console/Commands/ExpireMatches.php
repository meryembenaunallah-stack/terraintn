<?php

namespace App\Console\Commands;

use App\Services\MatchService;
use Illuminate\Console\Command;

class ExpireMatches extends Command
{
    protected $signature = 'matches:expire';

    protected $description = 'Rappelle les organisateurs et annule les matchs insuffisamment remplis.';

    public function handle(MatchService $matches): int
    {
        $reminders = $matches->sendUnderfilledMatchReminders();
        $expired = $matches->expireUnderfilledMatches();
        $this->info("{$reminders} rappel(s) envoyé(s), {$expired} match(s) annulé(s).");

        return self::SUCCESS;
    }
}

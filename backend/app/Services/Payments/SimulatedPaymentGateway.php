<?php

namespace App\Services\Payments;

use App\Models\User;
use Illuminate\Support\Str;

class SimulatedPaymentGateway implements PaymentGateway
{
    public function charge(User $user, float $amount, string $reference): string
    {
        return 'SIM-'.Str::upper(Str::random(12));
    }

    public function refund(string $paymentRef, float $amount): void
    {
    }
}

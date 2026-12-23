<?php

namespace App\Services\Payments;

use App\Models\User;

interface PaymentGateway
{
    public function charge(User $user, float $amount, string $reference): string;

    public function refund(string $paymentRef, float $amount): void;
}

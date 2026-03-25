<?php

declare(strict_types=1);

interface PaymentGatewayInterface
{
    public function charge(int $amount): bool;
    public function refund(int $amount): bool;
    public function createCustomer(string $email): string;
}

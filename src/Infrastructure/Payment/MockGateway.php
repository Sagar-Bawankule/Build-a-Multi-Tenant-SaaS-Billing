<?php

declare(strict_types=1);

require_once __DIR__ . '/PaymentGatewayInterface.php';

class MockGateway implements PaymentGatewayInterface
{
    private float $failureRate;
    private int $failFirstN;
    private int $callCount = 0;

    public array $attemptLog = [];

    private const MAX_ATTEMPTS = 3;
    private const RETRY_DELAYS = [60, 300, 900]; // 1 min, 5 min, 15 min

    public function __construct(float $failureRate = 0.0, int $failFirstN = 0)
    {
        $this->failureRate = max(0.0, min(1.0, $failureRate));
        $this->failFirstN  = $failFirstN;
    }

    public function charge(int $amount): bool
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Charge amount must be greater than zero.');
        }

        $this->attemptLog = [];

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $ok = $this->attemptCharge($amount);

            $delayLabel = self::RETRY_DELAYS[$attempt - 1] ?? 900;

            $this->attemptLog[] = [
                'attempt' => $attempt,
                'success' => $ok,
                'delay'   => $ok ? 0 : $delayLabel,
            ];

            if ($ok) {
                return true;
            }
        }

        return false;
    }

    private function attemptCharge(int $amount): bool
    {
        $this->callCount++;

        if ($this->callCount <= $this->failFirstN) {
            return false;
        }

        return (lcg_value() >= $this->failureRate);
    }

    public function refund(int $amount): bool
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Refund amount must be greater than zero.');
        }
        return true;
    }

    public function createCustomer(string $email): string
    {
        return 'cus_' . bin2hex(random_bytes(8));
    }
}

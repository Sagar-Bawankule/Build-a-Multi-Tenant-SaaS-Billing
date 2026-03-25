<?php

declare(strict_types=1);

require_once __DIR__ . '/../Domain/SubscriptionStatus.php';
require_once __DIR__ . '/../Infrastructure/Repositories/SubscriptionRepositoryInterface.php';

class SubscriptionStateMachine
{
    private const TRIAL_DAYS = 14;
    private const GRACE_DAYS = 3;

    public function __construct(
        private readonly SubscriptionRepositoryInterface $subRepo
    ) {}

    /**
     * Activate a trial subscription (TRIAL → ACTIVE).
     * Called when a tenant adds a valid payment method during trial.
     */
    public function activateFromTrial(array $subscription): void
    {
        $this->assertCurrentStatus($subscription, SubscriptionStatus::TRIAL);
        $this->subRepo->updateStatus((int) $subscription['id'], SubscriptionStatus::ACTIVE);
    }

    /**
     * Mark subscription as in grace period after payment failure (ACTIVE → GRACE).
     */
    public function enterGrace(array $subscription): void
    {
        $this->assertCurrentStatus($subscription, SubscriptionStatus::ACTIVE);
        $this->subRepo->updateStatus((int) $subscription['id'], SubscriptionStatus::GRACE);
    }

    /**
     * Recover from grace back to active after successful retry payment.
     */
    public function recoverFromGrace(array $subscription): void
    {
        $this->assertCurrentStatus($subscription, SubscriptionStatus::GRACE);
        $this->subRepo->updateStatus((int) $subscription['id'], SubscriptionStatus::ACTIVE);
    }

    /**
     * Cancel a subscription. Allowed from GRACE or ACTIVE.
     */
    public function cancel(array $subscription): void
    {
        $current = SubscriptionStatus::from($subscription['status']);

        $allowed = [SubscriptionStatus::ACTIVE, SubscriptionStatus::GRACE];

        if (!in_array($current, $allowed, true)) {
            throw new RuntimeException(
                "Cannot cancel from status: {$current->value}"
            );
        }

        $this->subRepo->updateStatus((int) $subscription['id'], SubscriptionStatus::CANCELLED);
    }

    /**
     * Returns the date the trial expires (started_at + 14 days).
     */
    public function getTrialExpiryDate(array $subscription): DateTimeImmutable
    {
        $started = new DateTimeImmutable($subscription['started_at']);
        return $started->modify('+' . self::TRIAL_DAYS . ' days');
    }

    /**
     * Returns the date the grace period expires (renews_at + 3 days).
     */
    public function getGraceExpiryDate(array $subscription): DateTimeImmutable
    {
        $renewsAt = new DateTimeImmutable($subscription['renews_at']);
        return $renewsAt->modify('+' . self::GRACE_DAYS . ' days');
    }

    public function isTrialExpired(array $subscription): bool
    {
        return new DateTimeImmutable() > $this->getTrialExpiryDate($subscription);
    }

    public function isGraceExpired(array $subscription): bool
    {
        return new DateTimeImmutable() > $this->getGraceExpiryDate($subscription);
    }

    private function assertCurrentStatus(array $subscription, SubscriptionStatus $expected): void
    {
        $actual = SubscriptionStatus::from($subscription['status']);

        if ($actual !== $expected) {
            throw new RuntimeException(
                "Expected status {$expected->value}, got {$actual->value}."
            );
        }
    }

    public function getStatus(array $subscription): string
    {
        return $subscription['status'];
    }

    public function getStatusLabel(array $subscription): string
    {
        return SubscriptionStatus::from($subscription['status'])->label();
    }
}

<?php

declare(strict_types=1);

interface SubscriptionRepositoryInterface
{
    public function getActiveSubscription(): ?array;
    public function updateStatus(int $subscriptionId, SubscriptionStatus $newStatus): void;
    public function updatePlan(int $subscriptionId, int $newPlanId, string $renewsAt): void;
    public function bumpRenewalDate(int $subscriptionId, string $nextRenewsAt): void;
}

<?php

declare(strict_types=1);

require_once __DIR__ . '/../../Domain/SubscriptionStatus.php';
require_once __DIR__ . '/SubscriptionRepositoryInterface.php';

class SubscriptionRepository implements SubscriptionRepositoryInterface
{
    public function __construct(
        private readonly PDO    $pdo,
        private readonly Tenant $tenant
    ) {}

    public function getActiveSubscription(): ?array
    {
        $sql = '
            SELECT s.*, p.price_paise, p.user_limit, p.name AS plan_name
            FROM subscriptions s
            JOIN plans p ON p.id = s.plan_id
            WHERE s.tenant_id = :tid
              AND s.status NOT IN (:cancelled)
            ORDER BY s.id DESC
            LIMIT 1
        ';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':tid'       => $this->tenant->id,
            ':cancelled' => SubscriptionStatus::CANCELLED->value,
        ]);

        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function updateStatus(int $subscriptionId, SubscriptionStatus $newStatus): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE subscriptions SET status = :status WHERE id = :id AND tenant_id = :tid'
        );

        $stmt->execute([
            ':status' => $newStatus->value,
            ':id'     => $subscriptionId,
            ':tid'    => $this->tenant->id,
        ]);
    }

    public function updatePlan(int $subscriptionId, int $newPlanId, string $renewsAt): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE subscriptions SET plan_id = :plan_id, renews_at = :renews_at
             WHERE id = :id AND tenant_id = :tid'
        );

        $stmt->execute([
            ':plan_id'   => $newPlanId,
            ':renews_at' => $renewsAt,
            ':id'        => $subscriptionId,
            ':tid'       => $this->tenant->id,
        ]);
    }

    public function bumpRenewalDate(int $subscriptionId, string $nextRenewsAt): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE subscriptions SET renews_at = :renews_at, status = :status
             WHERE id = :id AND tenant_id = :tid'
        );

        $stmt->execute([
            ':renews_at' => $nextRenewsAt,
            ':status'    => SubscriptionStatus::ACTIVE->value,
            ':id'        => $subscriptionId,
            ':tid'       => $this->tenant->id,
        ]);
    }
}

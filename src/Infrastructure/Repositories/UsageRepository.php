<?php

declare(strict_types=1);

class UsageRepository
{
    public function __construct(
        private readonly PDO    $pdo,
        private readonly Tenant $tenant
    ) {}

    /**
     * IMMUTABILITY: Append-only schema. Never update or delete usage records.
     * Only INSERT operations exist here to maintain historical integrity.
     */
    public function recordUsage(int $userCount): void
    {
        if ($userCount < 0) {
            throw new InvalidArgumentException('User count must be a non-negative integer.');
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO usage_records (tenant_id, user_count, recorded_at)
             VALUES (:tid, :count, NOW())'
        );

        $stmt->execute([
            ':tid'   => $this->tenant->id,
            ':count' => $userCount,
        ]);
    }

    /**
     * Returns the maximum user count seen within the billing window.
     * Using MAX instead of SUM because usage_records are snapshots.
     */
    public function getPeakUsageForCycle(string $cycleStart, string $cycleEnd): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(MAX(user_count), 0) AS peak
             FROM usage_records
             WHERE tenant_id   = :tid
               AND recorded_at >= :start
               AND recorded_at <= :end'
        );

        $stmt->execute([
            ':tid'   => $this->tenant->id,
            ':start' => $cycleStart,
            ':end'   => $cycleEnd,
        ]);

        return (int) $stmt->fetchColumn();
    }

    public function getAllForCycle(string $cycleStart, string $cycleEnd): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM usage_records
             WHERE tenant_id   = :tid
               AND recorded_at >= :start
               AND recorded_at <= :end
             ORDER BY recorded_at ASC'
        );

        $stmt->execute([
            ':tid'   => $this->tenant->id,
            ':start' => $cycleStart,
            ':end'   => $cycleEnd,
        ]);

        return $stmt->fetchAll();
    }
}

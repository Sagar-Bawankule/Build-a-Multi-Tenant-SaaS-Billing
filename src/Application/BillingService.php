<?php

declare(strict_types=1);

require_once __DIR__ . '/../Infrastructure/Repositories/SubscriptionRepositoryInterface.php';
require_once __DIR__ . '/../Infrastructure/Repositories/InvoiceRepositoryInterface.php';
require_once __DIR__ . '/../Domain/SubscriptionStatus.php';

class BillingService
{
    public function __construct(
        private readonly SubscriptionRepositoryInterface $subRepo,
        private readonly InvoiceRepositoryInterface      $invoiceRepo
    ) {}

    /**
     * Calculate proration credit/debit in paise using integer arithmetic.
     * Returns positive → tenant owes more. Negative → credit issued.
     */
    public function calculateProration(
        int $oldPricePaise,
        int $newPricePaise,
        int $remainingDays,
        int $totalDays
    ): int {
        if ($totalDays <= 0) {
            throw new InvalidArgumentException('totalDays must be greater than zero.');
        }

        return intdiv($remainingDays * ($newPricePaise - $oldPricePaise), $totalDays);
    }

    /**
     * Calculate overage charge in paise.
     * 19900 paise per extra user beyond plan limit.
     */
    public function calculateOverage(int $actualUsers, int $planLimit): int
    {
        $extraUsers  = max(0, $actualUsers - $planLimit);
        $ratePerUser = 19900;

        return $extraUsers * $ratePerUser;
    }

    /**
     * Generate an invoice with line items and persist it.
     * Returns the new invoice ID.
     */
    public function generateInvoice(
        int    $basePaise,
        int    $overagePaise,
        int    $prorationPaise = 0,
        string $planLabel = 'Subscription'
    ): int {
        $totalPaise = max(0, $basePaise + $overagePaise + $prorationPaise);

        $invoiceId = $this->invoiceRepo->createInvoice($totalPaise);

        if ($basePaise > 0) {
            $this->invoiceRepo->addInvoiceItem($invoiceId, $planLabel, $basePaise);
        }

        if ($overagePaise > 0) {
            $this->invoiceRepo->addInvoiceItem($invoiceId, 'Overage charges', $overagePaise);
        }

        if ($prorationPaise > 0) {
            $this->invoiceRepo->addInvoiceItem($invoiceId, 'Proration charge', $prorationPaise);
        } elseif ($prorationPaise < 0) {
            $this->invoiceRepo->addInvoiceItem($invoiceId, 'Proration credit', $prorationPaise);
        }

        return $invoiceId;
    }

    /**
     * Upgrade a subscription to a new plan.
     * Computes proration and creates an adjustment invoice.
     */
    public function upgradePlan(
        array $subscription,
        array $newPlan,
        int   $remainingDays
    ): array {
        $totalDays = 30;

        $proratedCost = $this->calculateProration(
            (int) $subscription['price_paise'],
            (int) $newPlan['price_paise'],
            $remainingDays,
            $totalDays
        );

        $invoiceId = null;
        if ($proratedCost > 0) {
            $invoiceId = $this->generateInvoice(
                0,
                0,
                $proratedCost,
                'Plan upgrade adjustment – ' . $newPlan['name']
            );
        }

        $newRenewsAt = date('Y-m-d H:i:s', strtotime($subscription['renews_at']));

        $this->subRepo->updatePlan(
            (int) $subscription['id'],
            (int) $newPlan['id'],
            $newRenewsAt
        );

        return [
            'prorated_paise' => $proratedCost,
            'invoice_id'     => $invoiceId,
        ];
    }

    /**
     * Downgrade a subscription to a new plan.
     * Computes proration credit and creates an adjustment invoice (with credit item).
     */
    public function downgradePlan(
        array $subscription,
        array $newPlan,
        int   $remainingDays
    ): array {
        $totalDays = 30;

        $proratedCredit = $this->calculateProration(
            (int) $subscription['price_paise'],
            (int) $newPlan['price_paise'],
            $remainingDays,
            $totalDays
        );

        $invoiceId = $this->generateInvoice(
            0,
            0,
            $proratedCredit, // Negative value
            'Plan downgrade credit – ' . $newPlan['name']
        );

        $newRenewsAt = date('Y-m-d H:i:s', strtotime($subscription['renews_at']));

        $this->subRepo->updatePlan(
            (int) $subscription['id'],
            (int) $newPlan['id'],
            $newRenewsAt
        );

        return [
            'prorated_paise' => $proratedCredit,
            'invoice_id'     => $invoiceId,
        ];
    }

    /**
     * Renew a subscription for another 30-day cycle.
     * Creates a renewal invoice and bumps the renewal date.
     */
    public function processRenewal(array $subscription, int $actualUsers = 0): array
    {
        if (!SubscriptionStatus::from($subscription['status'])->canRenew()) {
            throw new RuntimeException('Subscription is not eligible for renewal.');
        }

        $basePaise    = (int) $subscription['price_paise'];
        $overagePaise = $this->calculateOverage($actualUsers, (int) $subscription['user_limit']);

        $invoiceId = $this->generateInvoice($basePaise, $overagePaise, 0, 'Monthly renewal – ' . $subscription['plan_name']);

        $nextDate = date('Y-m-d H:i:s', strtotime($subscription['renews_at'] . ' +30 days'));
        $this->subRepo->bumpRenewalDate((int) $subscription['id'], $nextDate);

        return [
            'invoice_id'    => $invoiceId,
            'next_renew_at' => $nextDate,
            'amount_paise'  => max(0, $basePaise + $overagePaise),
        ];
    }
}

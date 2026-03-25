<?php

declare(strict_types=1);

require_once __DIR__ . '/../Infrastructure/db.php';
require_once __DIR__ . '/../Domain/Tenant.php';
require_once __DIR__ . '/../Domain/SubscriptionStatus.php';
require_once __DIR__ . '/../Infrastructure/Repositories/SubscriptionRepositoryInterface.php';
require_once __DIR__ . '/../Infrastructure/Repositories/InvoiceRepositoryInterface.php';
require_once __DIR__ . '/../Infrastructure/Repositories/SubscriptionRepository.php';
require_once __DIR__ . '/../Infrastructure/Repositories/InvoiceRepository.php';
require_once __DIR__ . '/../Infrastructure/Repositories/UsageRepository.php';
require_once __DIR__ . '/../Application/BillingService.php';
require_once __DIR__ . '/../Application/WebhookService.php';
require_once __DIR__ . '/../Application/SubscriptionStateMachine.php';
require_once __DIR__ . '/../Infrastructure/Payment/PaymentGatewayInterface.php';
require_once __DIR__ . '/../Infrastructure/Payment/MockGateway.php';

function formatPaise(int $paise): string
{
    $negative  = $paise < 0;
    $abs       = abs($paise);
    $formatted = number_format($abs / 100, 2);
    return ($negative ? '-₹' : '₹') . $formatted;
}

// ── Bootstrap ─────────────────────────────────────────────────────────────────
echo "<pre>";

$pdo    = getPDO();
$tenant = Tenant::resolveFromSlug($pdo, 'acme');

$subRepo     = new SubscriptionRepository($pdo, $tenant);
$invoiceRepo = new InvoiceRepository($pdo, $tenant);
$usageRepo   = new UsageRepository($pdo, $tenant);
$billing     = new BillingService($subRepo, $invoiceRepo);
$fsm         = new SubscriptionStateMachine($subRepo);
$webhook     = new WebhookService('super-secret-signing-key-xyz');

$sub = $subRepo->getActiveSubscription();

if ($sub === null) {
    exit("No active subscription found for tenant: {$tenant->slug}\n");
}

// ── Tenant & Subscription ─────────────────────────────────────────────────────
echo "=== Tenant & Subscription ===\n";
echo "Tenant:  {$tenant->name}\n";
echo "Plan:    {$sub['plan_name']} (" . formatPaise((int) $sub['price_paise']) . "/month)\n";
echo "Status:  {$fsm->getStatusLabel($sub)}\n\n";

// ── Usage & Overage ───────────────────────────────────────────────────────────
echo "=== Usage & Overage ===\n";
$usageRepo->recordUsage(8);
$currentUsers = 8;
$planLimit    = (int) $sub['user_limit'];
$extraUsers   = max(0, $currentUsers - $planLimit);
$basePaise    = (int) $sub['price_paise'];
$overagePaise = $billing->calculateOverage($currentUsers, $planLimit);

echo "Plan Limit:   {$planLimit} users\n";
echo "Active Users: {$currentUsers} users\n";
echo "Extra Users:  {$extraUsers}\n";
echo "Overage:      " . formatPaise($overagePaise) . "\n\n";

// ── Proration ─────────────────────────────────────────────────────────────────
echo "=== Proration ===\n";
$newPrice       = 299900;
$remainingDays  = 12;
$totalDays      = 30;
$proratedAmount = $billing->calculateProration($basePaise, $newPrice, $remainingDays, $totalDays);

echo "Upgrade: {$sub['plan_name']} → Growth ({$remainingDays} days remaining)\n";
echo "Proration Charge: " . formatPaise($proratedAmount) . "\n\n";

// ── Invoice Breakdown ─────────────────────────────────────────────────────────
echo "=== Invoice Breakdown ===\n";
$invoiceId = $billing->generateInvoice($basePaise, $overagePaise, $proratedAmount, 'Monthly plan – ' . $sub['plan_name']);
$invoice   = $invoiceRepo->getInvoiceById($invoiceId);
$items     = $invoiceRepo->getItemsForInvoice($invoiceId);

echo "Invoice #{$invoiceId}\n";
foreach ($items as $item) {
    echo "  {$item['description']}: " . formatPaise((int) $item['amount_paise']) . "\n";
}
echo "  ─────────────────────────\n";
echo "  Total:  " . formatPaise((int) $invoice['total_paise']) . "\n\n";

// ── Payment Attempts ───────────────────────────────────────────────────────────
echo "=== Payment Attempts ===\n";
$gateway = new MockGateway(failureRate: 0.0, failFirstN: 1);
$charged = $gateway->charge((int) $invoice['total_paise']);

foreach ($gateway->attemptLog as $att) {
    $label = $att['success'] ? 'SUCCESS' : 'FAILED';
    echo "  Attempt {$att['attempt']}: {$label}\n";
}

if ($charged) {
    $invoiceRepo->markPaid($invoiceId);
    echo "  Invoice #{$invoiceId} marked PAID.\n\n";
} else {
    echo "  Payment failed after all retries.\n\n";
}

// ── Downgrade Credit ───────────────────────────────────────────────────────────
echo "=== Downgrade Credit ===\n";
$cheaperPlan             = ['id' => 1, 'name' => 'Starter', 'price_paise' => 99900];
$currentPlanForDowngrade = ['id' => 2, 'name' => 'Growth',  'price_paise' => 299900];
$downgradeRemainingDays  = 18;
$downgradeDays           = 30;

$creditPaise = $billing->calculateProration(
    (int) $currentPlanForDowngrade['price_paise'],
    (int) $cheaperPlan['price_paise'],
    $downgradeRemainingDays,
    $downgradeDays
);

echo "Downgrade: Growth → Starter ({$downgradeRemainingDays} days remaining)\n";
echo "Credit Issued: " . formatPaise($creditPaise) . "\n";

$creditInvoiceId = $billing->generateInvoice(0, 0, $creditPaise, 'Plan downgrade credit');
$creditInvoice   = $invoiceRepo->getInvoiceById($creditInvoiceId);
$creditItems     = $invoiceRepo->getItemsForInvoice($creditInvoiceId);

echo "Invoice #{$creditInvoiceId}\n";
foreach ($creditItems as $ci) {
    echo "  {$ci['description']}: " . formatPaise((int) $ci['amount_paise']) . "\n";
}
echo "  Total: " . formatPaise((int) $creditInvoice['total_paise']) . "\n\n";

// ── Webhook Dispatch ───────────────────────────────────────────────────────────
echo "=== Webhook Dispatch ===\n";
$payload = [
    'event'      => 'invoice.paid',
    'invoice_id' => $invoiceId,
    'tenant_id'  => $tenant->id,
];

$webhook->dispatch('https://example.com/webhook', $payload);

foreach ($webhook->logs as $wl) {
    $label = $wl['success'] ? 'SUCCESS' : 'FAILED';
    echo "  Attempt {$wl['attempt']}: {$label}\n";
}
echo "\n";

// ── Final Status ───────────────────────────────────────────────────────────────
echo "=== Final Status ===\n";
echo "Tenant:   {$tenant->name}\n";
echo "Plan:     {$sub['plan_name']} (" . formatPaise((int) $sub['price_paise']) . "/month)\n";
echo "Invoice:  #{$invoiceId} — " . ($charged ? 'PAID' : 'UNPAID') . "\n";
echo "Proration: " . formatPaise($proratedAmount) . "\n";
echo "Billing cycle completed successfully.\n";

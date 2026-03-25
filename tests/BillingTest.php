<?php

declare(strict_types=1);

// Bootstrap
require_once __DIR__ . '/../src/Domain/SubscriptionStatus.php';
require_once __DIR__ . '/../src/Infrastructure/Repositories/SubscriptionRepositoryInterface.php';
require_once __DIR__ . '/../src/Infrastructure/Repositories/InvoiceRepositoryInterface.php';
require_once __DIR__ . '/../src/Application/BillingService.php';
require_once __DIR__ . '/../src/Application/WebhookService.php';
require_once __DIR__ . '/../src/Infrastructure/Payment/PaymentGatewayInterface.php';
require_once __DIR__ . '/../src/Infrastructure/Payment/MockGateway.php';

// ── Simple test runner ────────────────────────────────────────────────────────
$passed = 0;
$failed = 0;

function ok(string $label, bool $condition): void
{
    global $passed, $failed;
    $icon = $condition ? '[PASS]' : '[FAIL]';
    echo "  {$icon} {$label}\n";
    $condition ? $passed++ : $failed++;
}

// ── In-memory stub repositories ───────────────────────────────────────────────

$invoiceStore = new class implements InvoiceRepositoryInterface {
    public array $invoices = [];
    public array $items    = [];

    public function createInvoice(int $totalPaise): int
    {
        $id = count($this->invoices) + 1;
        $this->invoices[$id] = ['id' => $id, 'total_paise' => $totalPaise, 'status' => 'UNPAID'];
        return $id;
    }

    public function addInvoiceItem(int $invoiceId, string $description, int $amountPaise): void
    {
        $this->items[] = ['invoice_id' => $invoiceId, 'description' => $description, 'amount_paise' => $amountPaise];
    }

    public function markPaid(int $invoiceId): void
    {
        if (isset($this->invoices[$invoiceId])) {
            $this->invoices[$invoiceId]['status'] = 'PAID';
        }
    }

    public function getInvoiceById(int $invoiceId): ?array
    {
        return $this->invoices[$invoiceId] ?? null;
    }

    public function getItemsForInvoice(int $invoiceId): array
    {
        return array_values(array_filter($this->items, fn($i) => $i['invoice_id'] === $invoiceId));
    }
};

$subStore = new class implements SubscriptionRepositoryInterface {
    public ?array $lastStatus = null;

    public function getActiveSubscription(): ?array { return null; }

    public function updateStatus(int $subscriptionId, SubscriptionStatus $newStatus): void
    {
        $this->lastStatus = ['id' => $subscriptionId, 'status' => $newStatus->value];
    }

    public function updatePlan(int $subscriptionId, int $newPlanId, string $renewsAt): void {}

    public function bumpRenewalDate(int $subscriptionId, string $nextRenewsAt): void {}
};

$billing = new BillingService($subStore, $invoiceStore);

// ── Proration Tests ───────────────────────────────────────────────────────────
echo "\n==== Proration Tests ====\n";

ok('Same price → 0',
    $billing->calculateProration(49900, 49900, 12, 30) === 0);

$upgradeProration = $billing->calculateProration(49900, 99900, 12, 30);
ok('Upgrade proration is positive', $upgradeProration > 0);
ok('Upgrade proration exact value',
    $upgradeProration === intdiv(99900 * 12, 30) - intdiv(49900 * 12, 30));
ok('Downgrade proration is negative',
    $billing->calculateProration(99900, 49900, 15, 30) < 0);
ok('0 remaining days → 0 proration',
    $billing->calculateProration(99900, 49900, 0, 30) === 0);

$badTotalDays = null;
try {
    $billing->calculateProration(49900, 99900, 5, 0);
    $badTotalDays = false;
} catch (InvalidArgumentException) {
    $badTotalDays = true;
}
ok('totalDays = 0 throws InvalidArgumentException', $badTotalDays === true);

// ── Overage Tests ─────────────────────────────────────────────────────────────
echo "\n==== Overage Tests ====\n";

ok('Within limit → 0',              $billing->calculateOverage(5, 5)  === 0);
ok('Below limit → 0',               $billing->calculateOverage(3, 5)  === 0);
ok('1 extra user = 19900 paise',    $billing->calculateOverage(6, 5)  === 19900);
ok('3 extra users = 59700 paise',   $billing->calculateOverage(8, 5)  === 59700);
ok('10 extra users = 199000 paise', $billing->calculateOverage(15, 5) === 199000);

// ── Invoice Generation Tests ──────────────────────────────────────────────────
echo "\n==== Invoice Generation Tests ====\n";

$id1 = $billing->generateInvoice(49900, 50000, 0, 'Starter Plan');
ok('Invoice #1 created',               $id1 === 1);
ok('Total = base + overage',           $invoiceStore->invoices[1]['total_paise'] === 99900);
ok('Plan line item present',           $invoiceStore->items[0]['description'] === 'Starter Plan');
ok('Overage line item present (>0)',   $invoiceStore->items[1]['description'] === 'Overage charges');

$id2 = $billing->generateInvoice(49900, 0, 0, 'Starter Plan');
$items2 = $invoiceStore->getItemsForInvoice($id2);
ok('No overage item when overage = 0', count($items2) === 1);

// ── HMAC / Signature Tests ────────────────────────────────────────────────────
echo "\n==== HMAC Signature Tests ====\n";

$hook    = new WebhookService('super-secret-signing-key-xyz');
$payload = ['event' => 'invoice.paid', 'invoice_id' => 1, 'tenant' => 'acme'];
$sig     = $hook->buildSignature($payload);

ok('Signature is non-empty string',         strlen($sig) > 0);
ok('Signature is 64-char hex (SHA-256)',    strlen($sig) === 64);

$expected = hash_hmac(
    'sha256',
    json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    'super-secret-signing-key-xyz'
);
ok('Signature matches manual HMAC SHA-256', hash_equals($expected, $sig));
ok('Deterministic: same payload → same sig', $sig === $hook->buildSignature($payload));
ok('Different payload → different sig',     $sig !== $hook->buildSignature(['event' => 'plan.cancelled']));

// ── MockGateway Tests ─────────────────────────────────────────────────────────
echo "\n==== MockGateway Tests ====\n";

$gwPass = new MockGateway(0.0);
$gwFail = new MockGateway(1.0);

ok('failureRate=0 always succeeds', $gwPass->charge(49900) === true);
ok('failureRate=1 always fails',    $gwFail->charge(49900) === false);

$gwRetry     = new MockGateway(0.0, 1);
$retryResult = $gwRetry->charge(49900);
ok('failFirstN=1 fails then succeeds', $retryResult === true);
ok('failFirstN=1 took 2 attempts',     count($gwRetry->attemptLog) === 2);

$zeroPaise = null;
try { $gwPass->charge(0); $zeroPaise = false; }
catch (InvalidArgumentException) { $zeroPaise = true; }
ok('Rejects 0-paise charge', $zeroPaise === true);

$negPaise = null;
try { $gwPass->charge(-100); $negPaise = false; }
catch (InvalidArgumentException) { $negPaise = true; }
ok('Rejects negative-paise charge', $negPaise === true);

// ── Summary ───────────────────────────────────────────────────────────────────
$total = $passed + $failed;
echo "\n============================\n";
printf("Results: %d/%d passed", $passed, $total);
if ($failed > 0) {
    printf(", %d FAILED", $failed);
}
echo "\n============================\n";

exit($failed > 0 ? 1 : 0);

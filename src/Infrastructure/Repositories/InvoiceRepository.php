<?php

declare(strict_types=1);

require_once __DIR__ . '/InvoiceRepositoryInterface.php';

class InvoiceRepository implements InvoiceRepositoryInterface
{
    public function __construct(
        private readonly PDO    $pdo,
        private readonly Tenant $tenant
    ) {}

    public function createInvoice(int $totalPaise): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO invoices (tenant_id, total_paise, status, generated_at)
             VALUES (:tid, :total, :status, NOW())'
        );

        $stmt->execute([
            ':tid'    => $this->tenant->id,
            ':total'  => $totalPaise,
            ':status' => 'UNPAID',
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function addInvoiceItem(int $invoiceId, string $description, int $amountPaise): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO invoice_items (invoice_id, description, amount_paise)
             VALUES (:inv_id, :desc, :amount)'
        );

        $stmt->execute([
            ':inv_id' => $invoiceId,
            ':desc'   => $description,
            ':amount' => $amountPaise,
        ]);
    }

    public function markPaid(int $invoiceId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE invoices SET status = :status
             WHERE id = :id AND tenant_id = :tid'
        );

        $stmt->execute([
            ':status' => 'PAID',
            ':id'     => $invoiceId,
            ':tid'    => $this->tenant->id,
        ]);
    }

    public function getInvoiceById(int $invoiceId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM invoices WHERE id = :id AND tenant_id = :tid LIMIT 1'
        );

        $stmt->execute([':id' => $invoiceId, ':tid' => $this->tenant->id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function getItemsForInvoice(int $invoiceId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM invoice_items WHERE invoice_id = :inv_id ORDER BY id ASC'
        );

        $stmt->execute([':inv_id' => $invoiceId]);
        return $stmt->fetchAll();
    }
}

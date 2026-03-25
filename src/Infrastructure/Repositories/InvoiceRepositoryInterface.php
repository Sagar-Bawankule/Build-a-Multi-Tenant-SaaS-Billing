<?php

declare(strict_types=1);

interface InvoiceRepositoryInterface
{
    public function createInvoice(int $totalPaise): int;
    public function addInvoiceItem(int $invoiceId, string $description, int $amountPaise): void;
    public function markPaid(int $invoiceId): void;
    public function getInvoiceById(int $invoiceId): ?array;
    public function getItemsForInvoice(int $invoiceId): array;
}

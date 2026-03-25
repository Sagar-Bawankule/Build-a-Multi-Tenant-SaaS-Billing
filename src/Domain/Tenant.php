<?php

declare(strict_types=1);

class Tenant
{
    public function __construct(
        public readonly int    $id,
        public readonly string $name,
        public readonly string $slug
    ) {}

    public static function resolveFromSlug(PDO $pdo, string $slug): self
    {
        $stmt = $pdo->prepare('SELECT id, name, slug FROM tenants WHERE slug = ? LIMIT 1');
        $stmt->execute([$slug]);
        $row = $stmt->fetch();

        if ($row === false) {
            throw new RuntimeException("Tenant not found: {$slug}");
        }

        return new self((int) $row['id'], $row['name'], $row['slug']);
    }
}

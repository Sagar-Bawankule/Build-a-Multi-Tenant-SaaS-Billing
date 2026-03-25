<?php

declare(strict_types=1);

enum SubscriptionStatus: string
{
    case TRIAL     = 'TRIAL';
    case ACTIVE    = 'ACTIVE';
    case GRACE     = 'GRACE';
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return match($this) {
            self::TRIAL     => 'Trial Period',
            self::ACTIVE    => 'Active',
            self::GRACE     => 'Grace Period',
            self::CANCELLED => 'Cancelled',
        };
    }

    public function canRenew(): bool
    {
        return $this === self::ACTIVE || $this === self::GRACE;
    }
}

<?php

namespace App\Enums;

/**
 * Feature 16 – draft (value rules editable, preview only) -> issued (vouchers exist) -> closed.
 */
enum VoucherProgrammeStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Closed = 'closed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Draft => 'bg-secondary',
            self::Issued => 'bg-success',
            self::Closed => 'bg-dark',
        };
    }
}

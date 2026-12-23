<?php

namespace App\Enums;

enum CompanyRole: string
{
    case Admin = 'admin';
    case Manager = 'manager';
    case Cashier = 'cashier';

    public function canManageCompaniesAndUsers(): bool
    {
        return $this === self::Admin;
    }

    public function canManageOperations(): bool
    {
        return $this === self::Admin || $this === self::Manager;
    }

    public function canSell(): bool
    {
        return true;
    }

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Manager => 'Manager',
            self::Cashier => 'Cashier',
        };
    }
}

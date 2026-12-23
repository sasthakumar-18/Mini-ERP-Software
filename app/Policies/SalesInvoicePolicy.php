<?php

namespace App\Policies;

use App\Models\SalesInvoice;
use App\Models\User;
use App\Support\CompanyAccess;

class SalesInvoicePolicy
{
    public function __construct(private CompanyAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->canSell($user);
    }

    public function view(User $user, SalesInvoice $salesInvoice): bool
    {
        return $this->access->canSell($user);
    }

    public function create(User $user): bool
    {
        return $this->access->canSell($user);
    }

    public function update(User $user, SalesInvoice $salesInvoice): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function cancel(User $user, SalesInvoice $salesInvoice): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function delete(User $user, SalesInvoice $salesInvoice): bool
    {
        return false;
    }
}

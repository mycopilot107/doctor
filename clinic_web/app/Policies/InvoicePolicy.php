<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('billing.view');
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return $user->hasPermission('billing.view') && $user->inSameClinic($invoice);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('billing.create');
    }

    public function update(User $user, Invoice $invoice): bool
    {
        return $user->hasPermission('billing.create')
            && $user->inSameClinic($invoice)
            && $invoice->status->isEditable();
    }

    public function pay(User $user, Invoice $invoice): bool
    {
        return $user->hasPermission('billing.create') && $user->inSameClinic($invoice);
    }

    public function cancel(User $user, Invoice $invoice): bool
    {
        return $user->hasPermission('billing.create')
            && $user->inSameClinic($invoice)
            && $invoice->status->isEditable();
    }
}

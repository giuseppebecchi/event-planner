<?php

namespace App\Models\Concerns;

trait HidesAmountsFromCollaborators
{
    public function getHidden(): array
    {
        $hidden = parent::getHidden();

        return auth()->user()?->canViewAmounts() === false
            ? array_merge($hidden, self::RESTRICTED_AMOUNT_FIELDS)
            : $hidden;
    }
}

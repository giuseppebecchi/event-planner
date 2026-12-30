<?php

namespace App\Policies;

use App\Models\ContactInquiry;
use App\Models\User;

class ContactInquiryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function approveTrial(User $user, ContactInquiry $inquiry): bool
    {
        return $user->isSuperAdmin() && $inquiry->isTrial();
    }
}

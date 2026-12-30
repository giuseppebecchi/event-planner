<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;

class ActiveOrganization
{
    public const SESSION_KEY = 'aurily.active_organization';

    public ?Organization $organization = null;

    public function resolve(Request $request, User $user): Organization
    {
        $selection = $request->session()->get(self::SESSION_KEY);
        if ($user->isSuperAdmin() && ($selection['user_id'] ?? null) === $user->id) {
            $organization = Organization::find($selection['organization_id'] ?? null);
            if ($organization) {
                return $organization;
            }
        }

        return $user->organization()->firstOrFail();
    }
}

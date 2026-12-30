<?php

namespace App\Support;

use App\Models\ContactInquiry;
use App\Models\Organization;
use App\Models\OrganizationSubscription;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ApproveTrialInquiry
{
    public function approve(ContactInquiry $inquiry, User $operator, int $days): ContactInquiry
    {
        abort_unless($operator->isSuperAdmin() && $inquiry->isTrial(), 403);

        try {
            return DB::transaction(function () use ($inquiry, $operator, $days): ContactInquiry {
                $inquiry = ContactInquiry::query()->lockForUpdate()->findOrFail($inquiry->getKey());
                if ($inquiry->approved_at !== null) {
                    return $inquiry;
                }

                if (User::query()->where('email', $inquiry->email)->exists()) {
                    throw ValidationException::withMessages(['trial_days' => __('An account already uses this email address.')]);
                }

                $slug = Str::limit(Str::slug($inquiry->company_name) ?: 'studio', 100, '');
                if (Organization::query()->where('slug', $slug)->exists()) {
                    $slug .= '-'.$inquiry->getKey();
                }

                $organization = Organization::create(['name' => $inquiry->company_name, 'slug' => $slug]);
                (new CompanyProfile($organization))->save([
                    'legal_name' => $inquiry->company_name,
                    'vat_number' => $inquiry->vat_number,
                    'representative' => $inquiry->contact_name,
                    'email' => $inquiry->email,
                    'phone' => $inquiry->phone,
                ]);

                $user = new User([
                    'name' => $inquiry->contact_name,
                    'email' => $inquiry->email,
                    'password' => Str::password(48),
                    'role_id' => Role::firstOrCreate(['name' => Role::ADMIN])->id,
                    'interface_locale' => Language::resolve($inquiry->language)->value,
                ]);
                $user->organization()->associate($organization)->save();
                OrganizationSubscription::activateTrial($organization, $days);

                $inquiry->forceFill([
                    'approved_at' => now(),
                    'approved_by' => $operator->getKey(),
                    'organization_id' => $organization->getKey(),
                    'trial_admin_id' => $user->getKey(),
                ])->save();

                return $inquiry;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (! User::query()->where('email', $inquiry->email)->exists()) {
                throw $exception;
            }

            throw ValidationException::withMessages(['trial_days' => __('An account already uses this email address.')]);
        }
    }
}

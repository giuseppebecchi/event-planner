<?php

namespace App\Http\Controllers;

use App\Filament\Resources\LeadResource;
use App\Models\Organization;
use App\Support\ActiveOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SwitchOrganizationController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin(), 403);

        $data = $request->validate(['organization_id' => ['required', 'integer', 'exists:organizations,id']]);
        $organization = Organization::findOrFail($data['organization_id']);
        Log::info('SuperAdmin changed active organization', [
            'user_id' => $user->id,
            'from_organization_id' => app(ActiveOrganization::class)->organization?->id,
            'to_organization_id' => $organization->id,
        ]);
        $request->session()->put(ActiveOrganization::SESSION_KEY, [
            'user_id' => $user->id,
            'organization_id' => $organization->id,
            'revision' => (string) Str::uuid(),
        ]);

        return redirect(LeadResource::getUrl(panel: 'admin'));
    }
}

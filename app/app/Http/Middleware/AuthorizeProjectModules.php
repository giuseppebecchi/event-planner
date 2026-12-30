<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AuthorizeProjectModules
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user?->isCollaborator()) {
            return $next($request);
        }

        $route = $request->route()?->getName() ?? '';
        $resource = Str::before(Str::after($route, 'filament.admin.resources.'), '.');
        $navigationModule = match (true) {
            Str::startsWith($route, 'admin.leads.'), $resource === 'leads' => 'leads',
            $route === 'filament.admin.pages.leads.stats' => 'lead-stats',
            $route === 'filament.admin.resources.projects.index' => 'projects',
            $resource === 'commissions' => 'commissions',
            $route === 'filament.admin.pages.calendar' => 'calendar',
            in_array($resource, ['locations', 'suppliers'], true) => 'suppliers',
            Str::startsWith($route, 'admin.proposal-templates.'),
            in_array($resource, ['users', 'categories', 'checklists', 'proposal-templates', 'strategic-infos', 'templates', 'configs', 'event-types'], true) => 'config',
            default => null,
        };
        abort_if($navigationModule !== null && ! $user->canAccessNavigationModule($navigationModule), 403);

        if (in_array($route, ['admin.leads.proposal.pdf', 'admin.leads.budget.pdf'], true)) {
            abort_unless($user->canSendLeadProposal(), 403);
        }

        $page = Str::after($route, 'filament.admin.resources.projects.');
        if (in_array($page, [
            'budget', 'budget-scouting', 'admin.projects.budget.proposals.pdf', 'admin.projects.budget.comparison.pdf',
            'admin.projects.payments.pdf', 'filament.admin.resources.leads.budget-composition',
            'filament.admin.resources.leads.proposal', 'filament.admin.resources.leads.contract',
            'admin.leads.budget.pdf', 'admin.leads.proposal.pdf', 'admin.leads.proposal.preview', 'admin.leads.contract.pdf',
        ], true)) {
            abort_unless($user->canViewAmounts(), 403);
        }

        if (in_array($page, ['budget-manage', 'supplier-manage'], true)) {
            abort_unless($user->canManageProjectSupplierDetails(), 403);
        }

        $module = match ($page) {
            'budget', 'budget-scouting', 'admin.projects.budget.proposals.pdf',
            'admin.projects.budget.comparison.pdf', 'admin.projects.payments.pdf' => 'budget',
            'calendar', 'admin.projects.calendar.events.program.pdf',
            'admin.projects.calendar.events.group-program.pdf' => 'calendar',
            'layouts', 'layout-edit', 'layout-assign', 'admin.projects.layouts.seating-plan.pdf' => 'layouts',
            'guests', 'guests-rsvp-configuration', 'guests-rsvp-responses' => 'guests',
            'moodboard-studio', 'filament.admin.resources.leads.moodboard-studio' => 'moodboard-studio',
            'suppliers', 'documents', 'checklist', 'timeline', 'recap', 'website', 'moodboard' => $page,
            default => null,
        };
        abort_if($module !== null && ! $user->canAccessProjectModule($module), 403);

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\Lead;
use App\Models\Project;
use App\Models\ProposalTemplate;
use App\Support\Language;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetMaterialLanguage
{
    public function handle(Request $request, Closure $next): Response
    {
        $lead = $request->route('lead');
        $project = $request->route('project');
        $template = $request->route('proposalTemplate');

        $language = match (true) {
            $lead instanceof Lead && $request->routeIs('admin.leads.proposal.*') => $lead->proposalLanguage(),
            $lead instanceof Lead && $request->routeIs('admin.leads.contract.pdf') => $lead->contractLanguage(),
            $lead instanceof Lead => $lead->materialLanguage(),
            $project instanceof Project => $project->materialLanguage(),
            $template instanceof ProposalTemplate => Language::resolve($template->language),
            default => Language::current(),
        };

        return $language->run(fn () => $next($request));
    }
}

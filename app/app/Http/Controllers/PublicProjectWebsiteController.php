<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\View\View;

class PublicProjectWebsiteController extends Controller
{
    public function __invoke(string $projectAlias, ?string $rsvpToken = null): View
    {
        $project = Project::query()->where('alias', $projectAlias)->first();

        if (! $project && ctype_digit($projectAlias)) {
            $project = Project::query()->find((int) $projectAlias);
        }

        abort_if(! $project, 404);
        app()->setLocale($project->materialLanguage()->value);

        $website = $project->websiteConfiguration();

        abort_if(! ($website['settings']['published'] ?? true), 404);

        $defaults = Project::defaultWebsiteConfiguration($project);
        if ($website['home']['date'] === $defaults['home']['date']) {
            $website['home']['date'] = $project->materialLanguage()->date($project->event_date) ?? '';
        }
        if ($website['settings']['footer_text'] === $defaults['settings']['footer_text']) {
            $website['settings']['footer_text'] = __('With love, :names', ['names' => $project->coupleNames() ?: __('the couple')]);
        }

        return view('public.project-website', [
            'project' => $project,
            'website' => $website,
            'guest' => ($rsvpToken ?: request('rsvp'))
                ? $project->guests()->where('rsvp_token', $rsvpToken ?: request('rsvp'))->first()
                : null,
        ]);
    }
}

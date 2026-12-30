<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\SubscriptionPlan;
use App\Support\Language;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PreviewController extends Controller
{
    public function __invoke(Request $request): View
    {
        $language = Language::resolve($request->route('locale', 'it'));
        app()->setLocale($language->value);
        $isEnglish = $language === Language::English;

        return view('preview.home', [
            'plans' => SubscriptionPlan::query()
                ->where('is_active', true)
                ->orderBy('monthly_price')
                ->orderBy('name')
                ->get(['id', 'name', 'max_active_projects', 'max_admin_users', 'monthly_price', 'annual_price']),
            'sampleWebsite' => $this->sampleProject($language)->websiteConfiguration(),
            'language' => $language,
            'isEnglish' => $isEnglish,
            'previewRoute' => $isEnglish ? 'preview.en' : 'preview',
        ]);
    }

    public function wedding(Request $request): View
    {
        $language = Language::resolve($request->route('locale', 'it'));
        app()->setLocale($language->value);
        $project = $this->sampleProject($language);

        return view('public.project-website', [
            'project' => $project,
            'website' => $project->websiteConfiguration(),
            'guest' => null,
            'previewDemo' => true,
        ]);
    }

    private function sampleProject(Language $language): Project
    {
        return new Project([
            'name' => 'Giulia & Lorenzo',
            'preferred_language' => $language->value,
            'website_json' => [
                'settings' => [
                    'signature' => 'Giulia & Lorenzo', 'accent_color' => '#a5b29b', 'background_color' => '#fbf7ee',
                    'text_color' => '#353b31', 'font_preset' => 'parisienne', 'footer_text' => __('preview.sample_footer'),
                ],
                'home' => [
                    'title' => 'Giulia & Lorenzo', 'eyebrow' => __('preview.sample_eyebrow'), 'subtitle' => __('preview.sample_subtitle'),
                    'date' => __('preview.sample_date'), 'location' => __('preview.sample_location'),
                    'hero_image' => '/aurily-preview/tuscan-wedding.webp', 'intro_title' => __('preview.sample_welcome'),
                    'intro_text' => __('preview.sample_intro'),
                ],
                'schedule' => [
                    'enabled' => true, 'title' => __('preview.sample_schedule'), 'intro' => __('preview.sample_schedule_intro'),
                    'items' => [
                        ['time' => '16:30', 'title' => __('preview.sample_ceremony'), 'location' => __('preview.sample_garden')],
                        ['time' => '18:00', 'title' => __('preview.sample_drinks'), 'location' => __('preview.sample_terrace')],
                        ['time' => '20:00', 'title' => __('preview.sample_dinner'), 'location' => __('preview.sample_courtyard')],
                    ],
                ],
                'rsvp' => ['title' => __('preview.sample_rsvp'), 'intro' => __('preview.sample_rsvp_intro')],
            ],
        ]);
    }
}

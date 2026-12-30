@php
    $steps = [
        'richiesta' => [
            'label' => __('preview.step_richiesta_label'),
            'icon' => 'envelope',
            'title' => __('preview.step_richiesta_title'),
            'copy' => __('preview.step_richiesta_copy'),
            'quote' => __('preview.step_richiesta_quote'),
            'alt' => __('preview.step_richiesta_alt'),
        ],
        'lead' => [
            'label' => __('preview.step_lead_label'),
            'icon' => 'user-plus',
            'title' => __('preview.step_lead_title'),
            'copy' => __('preview.step_lead_copy'),
            'alt' => __('preview.step_lead_alt'),
        ],
        'proposta' => [
            'label' => __('preview.step_proposta_label'),
            'icon' => 'document-text',
            'title' => __('preview.step_proposta_title'),
            'copy' => __('preview.step_proposta_copy'),
            'alt' => __('preview.step_proposta_alt'),
        ],
        'progetto' => [
            'label' => __('preview.step_progetto_label'),
            'icon' => 'folder-open',
            'title' => __('preview.step_progetto_title'),
            'copy' => __('preview.step_progetto_copy'),
            'alt' => __('preview.step_progetto_alt'),
        ],
        'budget' => [
            'label' => __('preview.step_budget_label'),
            'icon' => 'chart-pie',
            'title' => __('preview.step_budget_title'),
            'copy' => __('preview.step_budget_copy'),
            'alt' => __('preview.step_budget_alt'),
        ],
        'moodboard' => [
            'label' => __('preview.step_moodboard_label'),
            'icon' => 'sparkles',
            'title' => __('preview.step_moodboard_title'),
            'copy' => __('preview.step_moodboard_copy'),
            'alt' => __('preview.step_moodboard_alt'),
        ],
        'sito-sposi' => [
            'label' => __('preview.step_sito-sposi_label'),
            'icon' => 'globe-alt',
            'title' => __('preview.step_sito-sposi_title'),
            'copy' => __('preview.step_sito-sposi_copy'),
        ],
        'sito-programma' => [
            'label' => __('preview.step_sito-programma_label'),
            'nav' => 'sito-sposi',
            'title' => __('preview.step_sito-programma_title'),
            'copy' => __('preview.step_sito-programma_copy'),
        ],
        'sito-pubblicato' => [
            'label' => __('preview.step_sito-pubblicato_label'),
            'nav' => 'sito-sposi',
            'title' => __('preview.step_sito-pubblicato_title'),
            'copy' => __('preview.step_sito-pubblicato_copy'),
        ],
        'rsvp' => [
            'label' => __('preview.step_rsvp_label'),
            'icon' => 'envelope-open',
            'title' => __('preview.step_rsvp_title'),
            'copy' => __('preview.step_rsvp_copy'),
            'alt' => __('preview.step_rsvp_alt'),
        ],
        'seating' => [
            'label' => __('preview.step_seating_label'),
            'icon' => 'squares-2x2',
            'title' => __('preview.step_seating_title'),
            'copy' => __('preview.step_seating_copy'),
            'alt' => __('preview.step_seating_alt'),
        ],
        'regia' => [
            'label' => __('preview.step_regia_label'),
            'icon' => 'calendar-days',
            'title' => __('preview.step_regia_title'),
            'copy' => __('preview.step_regia_copy'),
            'alt' => __('preview.step_regia_alt'),
        ],
    ];
    $assetRoot = asset('aurily-preview');
    $loginUrl = route('filament.admin.auth.login');
@endphp
<!doctype html>
<html lang="{{ $language->value }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <link rel="alternate" hreflang="it" href="{{ route('preview') }}">
    <link rel="alternate" hreflang="en" href="{{ route('preview.en') }}">
    <meta name="theme-color" content="#fbf7ef">
    <meta name="description" content="{{ __('preview.description') }}">
    <title>Aurily — {{ __('preview.tagline') }}</title>
    @include('partials.favicons')
    <link rel="stylesheet" href="{{ $assetRoot }}/preview.css?v=6">
    <script defer src="{{ $assetRoot }}/preview.js?v=5"></script>
</head>
<body id="inizio">
    <a class="skip-link" href="#contenuto">{{ __('preview.skip') }}</a>
    <header class="topbar">
        <div class="wrap topbar-inner">
            <a class="wordmark" href="#inizio" aria-label="{{ __('preview.home_link') }}">
                <img src="{{ asset('images/logo-positive.png') }}" alt="Aurily" width="124" height="58">
            </a>
            <nav class="main-nav" aria-label="{{ __('preview.main_nav') }}">
                <a href="#flusso">{{ __('preview.workflow_nav') }}</a>
                <a href="#eventi">{{ __('preview.occasions_nav') }}</a>
                <a href="#piani">{{ __('preview.plans_nav') }}</a>
                <a href="#contatti">{{ __('preview.contact_nav') }}</a>
                <a href="#team">Team</a>
            </nav>
            <div class="topbar-actions">
                <a class="language-link" href="{{ route($isEnglish ? 'preview' : 'preview.en') }}" lang="{{ $isEnglish ? 'it' : 'en' }}" hreflang="{{ $isEnglish ? 'it' : 'en' }}">{{ $isEnglish ? 'Italiano' : 'English' }}</a>
                <a class="button button-outline login" href="{{ $loginUrl }}">{{ __('preview.login') }}</a>
            </div>
        </div>
    </header>

    <main id="contenuto">
        <section class="hero wrap" aria-labelledby="hero-title">
            <div class="hero-copy">
                <p class="eyebrow">{{ __('preview.tagline') }}</p>
                <h1 id="hero-title">{{ __('preview.hero_head') }}<br> <em>{{ __('preview.hero_tail') }}</em></h1>
                <p>{{ __('preview.hero_copy') }}</p>
                <div class="hero-actions">
                    <a class="button button-primary" href="#flusso">{{ __('preview.explore') }}</a>
                    <a class="text-link" href="{{ route($previewRoute, ['motivo' => 'trial']) }}#contatti" data-contact-link="trial">{{ __('preview.trial_link') }}</a>
                </div>
            </div>
            <div class="hero-photo">
                <img src="{{ $assetRoot }}/planner-sopralluogo.webp" alt="{{ __('preview.hero_alt') }}" width="1122" height="1402" fetchpriority="high">
            </div>
        </section>

        <section class="workflow" id="flusso" aria-labelledby="workflow-title">
            <div class="wrap">
                <div class="workflow-heading">
                    <p class="eyebrow">{{ __('preview.workflow_nav') }}</p>
                    <h2 id="workflow-title">{{ __('preview.workflow_head') }} <em>{{ __('preview.workflow_tail') }}</em></h2>
                    <p>{{ __('preview.workflow_copy') }}</p>
                </div>

                <div class="workflow-story" data-story>
                    <div class="story-pin" data-story-pin hidden>
                        <div class="aurily-window" aria-label="{{ __('preview.demo') }}">
                            <div class="window-top">
                                <img src="{{ asset('images/logo-positive.png') }}" alt="Aurily" width="76" height="35">
                                <span>Giulia &amp; Lorenzo <span class="window-divider" aria-hidden="true">/</span> <span data-scene-name>{{ $steps['richiesta']['label'] }}</span></span>
                            </div>
                            <div class="window-body">
                                <nav class="scene-nav" aria-label="{{ __('preview.demo_nav') }}" data-scene-nav>
                                    @foreach ($steps as $key => $step)
                                        @continue(isset($step['nav']))
                                        <a href="#{{ $key }}">
                                            @svg('heroicon-o-'.$step['icon'], 'scene-icon', ['aria-hidden' => 'true'])
                                            <span>{{ $step['label'] }}</span>
                                        </a>
                                    @endforeach
                                </nav>
                                <div class="scene-stage" data-scene-stage></div>
                            </div>
                            <div class="scene-progress" aria-hidden="true"><span></span></div>
                        </div>
                    </div>

                    <div class="story-steps">
                        @foreach ($steps as $key => $step)
                            <article id="{{ $key }}" class="story-step" data-story-step data-story-label="{{ $step['label'] }}"
                                data-story-nav="{{ $step['nav'] ?? $key }}" aria-labelledby="{{ $key }}-title">
                                <div class="step-copy">
                                    <p class="eyebrow">{{ $step['label'] }}</p>
                                    <h3 id="{{ $key }}-title">{{ $step['title'] }}</h3>
                                    <p>{{ $step['copy'] }}</p>
                                    @isset($step['quote'])
                                        <blockquote class="step-quote">«{{ $step['quote'] }}»</blockquote>
                                    @endisset
                                </div>
                                @if (str_starts_with($key, 'sito-'))
                                    @include('preview.wedding-workflow', ['stage' => $key])
                                @else
                                    @include('preview.workflow-example', ['stage' => $key, 'sceneAlt' => $step['alt']])
                                @endif
                            </article>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        <section class="occasions wrap" id="eventi" aria-labelledby="occasions-title">
            <div class="occasions-heading">
                <div>
                    <p class="eyebrow">{{ __('preview.occasions_eye') }}</p>
                    <h2 id="occasions-title">{{ __('preview.occasions_head') }} <em>{{ __('preview.occasions_tail') }}</em></h2>
                </div>
                <p>{{ __('preview.occasions_copy') }}</p>
            </div>
            <div class="occasion-grid">
                <article class="occasion-card">
                    <img src="{{ $assetRoot }}/tuscan-wedding.webp" alt="{{ __('preview.wedding_alt') }}" width="1080" height="1350" loading="lazy">
                    <h3>{{ __('preview.weddings') }}</h3>
                </article>
                <article class="occasion-card">
                    <img src="{{ $assetRoot }}/gala.webp" alt="{{ __('preview.gala_alt') }}" width="768" height="768" loading="lazy">
                    <h3>{{ __('preview.corporate') }}</h3>
                </article>
                <article class="occasion-card">
                    <img src="{{ $assetRoot }}/private-party.webp" alt="{{ __('preview.party_alt') }}" width="768" height="768" loading="lazy">
                    <h3>{{ __('preview.private') }}</h3>
                </article>
            </div>
        </section>

        @include('preview.pricing')

        @include('preview.contact')

        <section id="team" class="team wrap" aria-labelledby="team-title">
            <header class="team-heading">
                <p class="eyebrow">{{ __('preview.team_eye') }}</p>
                <h2 id="team-title">Le persone <em>{{ __('preview.team_tail') }}</em></h2>
            </header>
            <div class="team-grid">
                <article class="team-profile">
                    <img src="{{ $assetRoot }}/irene-cencetti.jpg" alt="Irene Cencetti" width="683" height="1024" loading="lazy" decoding="async">
                    <div class="team-profile-copy">
                        <p class="eyebrow">Destination wedding planner</p>
                        <h3>Irene Cencetti</h3>
                        <p>{{ __('preview.irene_copy') }}</p>
                        <a class="text-link" href="https://www.fairytaleitalyweddings.com/about-us/">{{ __('preview.irene_profile') }} <span aria-hidden="true">↗</span></a>
                    </div>
                </article>
                <article class="team-profile">
                    <img src="{{ $assetRoot }}/giuseppe-becchi.webp" alt="Giuseppe Becchi" width="1122" height="1402" loading="lazy" decoding="async">
                    <div class="team-profile-copy">
                        <p class="eyebrow">{{ __('preview.giuseppe_role') }}</p>
                        <h3>Giuseppe Becchi</h3>
                        <p>{{ __('preview.giuseppe_copy') }}</p>
                        <a class="text-link" href="https://www.fotolito-fiorentine.com/en/about">{{ __('preview.giuseppe_profile') }} <span aria-hidden="true">↗</span></a>
                    </div>
                </article>
            </div>
        </section>
    </main>

    <footer class="site-footer">
        <div class="wrap footer-inner">
            <a class="wordmark" href="#inizio" aria-label="{{ __('preview.home_link') }}">
                <img src="{{ asset('images/logo-positive.png') }}" alt="Aurily" width="112" height="52" loading="lazy">
            </a>
            <p>{{ __('preview.tagline') }}</p>
            <a class="text-link" href="{{ $loginUrl }}">{{ __('preview.footer_login') }}</a>
        </div>
    </footer>
</body>
</html>

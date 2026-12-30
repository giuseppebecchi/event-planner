<figure class="scene wedding-scene" data-scene="{{ $stage }}">
    @if ($stage === 'sito-pubblicato')
        <div class="wedding-demo-frame">
            <iframe src="{{ route($previewRoute.'.wedding', ['embedded' => 1]) }}" title="{{ __('preview.wedding_frame') }}"
                loading="lazy" sandbox="allow-same-origin" tabindex="-1" aria-hidden="true"></iframe>
        </div>
        <figcaption class="scene-actions"><a href="{{ route($previewRoute.'.wedding') }}" target="_blank" rel="noopener">{{ __('preview.wedding_open') }}</a></figcaption>
    @else
        <div class="wedding-editor" aria-label="{{ __('preview.wedding_editor') }}">
            <div class="wedding-editor-card">
                <h4>{{ $stage === 'sito-sposi' ? __('preview.wedding_cover') : __('preview.wedding_schedule') }}</h4>
                @if ($stage === 'sito-sposi')
                    <dl class="wedding-editor-fields">
                        <div><dt>{{ __('preview.wedding_names') }}</dt><dd>{{ $sampleWebsite['home']['title'] }}</dd></div>
                        <div><dt>{{ __('preview.wedding_date') }}</dt><dd>{{ $sampleWebsite['home']['date'] }}</dd></div>
                        <div><dt>{{ __('preview.wedding_venue') }}</dt><dd>{{ $sampleWebsite['home']['location'] }}</dd></div>
                    </dl>
                @else
                    <ol class="wedding-editor-program">
                        @foreach ($sampleWebsite['schedule']['items'] as $item)
                            <li><time>{{ $item['time'] }}</time><strong>{{ $item['title'] }}</strong></li>
                        @endforeach
                    </ol>
                @endif
            </div>
            <div class="wedding-editor-card">
                @if ($stage === 'sito-sposi')
                    <h4>{{ __('preview.wedding_style') }}</h4>
                    <img class="wedding-editor-thumb" src="{{ $sampleWebsite['home']['hero_image'] }}" alt="{{ __('preview.wedding_photo') }}" loading="lazy">
                    <div class="wedding-editor-palette" aria-label="{{ __('preview.wedding_palette') }}"><span></span><span></span><span></span></div>
                @else
                    <h4>RSVP</h4>
                    <p class="wedding-editor-state"><x-heroicon-o-check-circle aria-hidden="true" /> {{ __('preview.wedding_enabled') }}</p>
                    <dl class="wedding-editor-fields">
                        <div><dt>{{ __('preview.wedding_guest_copy') }}</dt><dd>{{ $sampleWebsite['rsvp']['intro'] }}</dd></div>
                    </dl>
                @endif
            </div>
        </div>
    @endif
</figure>

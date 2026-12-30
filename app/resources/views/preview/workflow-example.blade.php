@php($screen = $assetRoot.'/screens/'.$stage.'.webp')
<figure class="scene" data-scene="{{ $stage }}">
    <img src="{{ $screen }}" alt="{{ $sceneAlt }}" decoding="async" loading="lazy">
    <figcaption class="scene-actions">
        <a href="{{ $screen }}" target="_blank" rel="noopener" aria-label="{{ __('preview.scene_label', ['label' => $step['label']]) }}">{{ __('preview.scene_open') }}</a>
    </figcaption>
</figure>

<section class="ms-card">
    <div class="ms-card-heading"><div><h2>Foto di riferimento</h2><p>Scegli fino a quattro foto da usare come riferimento.</p></div><span class="ms-count">{{ count($referenceKeys) }}/4</span></div>
    <div class="ms-references">
        @if($this->references->isNotEmpty())
            <div class="ms-reference-groups">
                @foreach($this->references->groupBy('group', preserveKeys: true) as $group => $references)
                    <section class="ms-reference-group" wire:key="reference-group-{{ md5($group) }}">
                        <h3>{{ $group }}</h3>
                        <div class="ms-ref-grid">
                            @foreach($references as $key => $reference)
                                <div class="ms-reference" wire:key="reference-{{ $key }}">
                                    <button type="button" wire:click="toggleReference('{{ $key }}')" aria-pressed="{{ in_array($key, $referenceKeys, true) ? 'true' : 'false' }}" title="{{ $reference['title'] }}">
                                        <img loading="lazy" src="{{ $reference['url'] }}" alt="{{ $reference['title'] }}">
                                        <span><x-heroicon-o-check /></span>
                                    </button>
                                    <button type="button" class="ms-caption-link" wire:click="openReference('{{ $key }}')"
                                        title="Apri nello Studio · {{ $reference['title'] }}"
                                        x-on:click="document.getElementById('ms-canvas')?.scrollIntoView({block: 'start'})">{{ $reference['title'] }}</button>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </div>
        @else
            <p class="ms-empty-reference">Aggiungi una foto della location, un dettaglio o un visual già pronto.</p>
        @endif
        @error('referenceKeys') <p class="ms-error">{{ $message }}</p> @enderror
        @error('referenceKeys.*') <p class="ms-error">{{ $message }}</p> @enderror
        <form wire:submit="uploadPhotos" class="ms-upload">
            <label for="ms-upload"><x-heroicon-o-arrow-up-tray /> Carica foto <span>JPG, PNG o WebP</span></label>
            <input id="ms-upload" type="file" wire:model="photos" accept="image/jpeg,image/png,image/webp" multiple>
            @error('photos') <p class="ms-error">{{ $message }}</p> @enderror
            @error('photos.*') <p class="ms-error">{{ $message }}</p> @enderror
            @if(count($photos))
                <button class="ms-button ms-button-light" type="submit" wire:loading.attr="disabled" wire:target="photos,uploadPhotos">Aggiungi {{ count($photos) }} foto</button>
            @endif
            <span wire:loading wire:target="photos,uploadPhotos">Caricamento…</span>
        </form>
        <div class="ms-actions"><button type="button" class="ms-button ms-button-light" wire:click="composeCollage" wire:loading.attr="disabled"><x-heroicon-o-rectangle-group /> Crea collage</button></div>
    </div>
</section>

<section class="ms-card ms-catalog">
    <div class="ms-card-heading">
        <div><h2>Componi la mise en place</h2><p>Scegli prodotti e ispirazioni per un primo piano di piatti, posate, bicchieri e materiali.</p></div>
        <button type="button" class="ms-button ms-button-light" x-on:click="$wire.resetCatalogForm(category); editing = true"><x-heroicon-o-plus /> Nuovo elemento</button>
    </div>

    <div class="ms-catalog-layout">
        <div class="ms-library">
            <nav class="ms-categories" aria-label="Categorie della libreria">
                @foreach($categories as $key => $category)
                    <button type="button" x-on:click="category = @js($key)" x-bind:aria-pressed="category === @js($key)">{{ $category }}</button>
                @endforeach
            </nav>

            @foreach($categories as $key => $category)
                <div class="ms-items" x-show="category === @js($key)">
                    @foreach($this->catalog->where('category', $key) as $item)
                        <article class="ms-item" wire:key="catalog-{{ $item['key'] }}">
                            <button type="button" wire:click="chooseItem('{{ $item['key'] }}', '{{ $key }}')" aria-pressed="{{ ($selection[$key] ?? null) === $item['key'] ? 'true' : 'false' }}">
                                <span class="ms-item-image" style="--ms-item-color: {{ $item['color'] ?: '#d4c7b5' }}">
                                    @if($item['image_path'])
                                        <img loading="lazy" src="{{ route('admin.moodboard.item', $item['id']) }}" alt="">
                                    @else
                                        <x-heroicon-o-swatch />
                                    @endif
                                    <span class="ms-item-check"><x-heroicon-o-check /></span>
                                </span>
                                <strong>{{ $item['name'] }}</strong>
                                <span class="ms-item-source">{{ $item['supplier'] ?: 'Riferimento di stile' }}{{ $item['code'] ? ' · '.$item['code'] : '' }}</span>
                            </button>
                            @if($item['source_url'] || isset($item['id']))
                                <div class="ms-item-links">
                                    @if($item['image_path'])
                                        <a href="{{ route('admin.moodboard.item', $item['id']) }}" target="_blank" rel="noopener" aria-label="Apri foto di {{ $item['name'] }}">Foto</a>
                                    @endif
                                    @if($item['source_url'])
                                        <a href="{{ $item['source_url'] }}" target="_blank" rel="noopener">Scheda <x-heroicon-o-arrow-up-right /></a>
                                    @endif
                                    @if(isset($item['id']))
                                        <button type="button" wire:click="editCatalogItem({{ $item['id'] }})" x-on:click="editing = true">Modifica</button>
                                    @endif
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endforeach

            <form class="ms-catalog-editor" x-show="editing" x-cloak wire:submit="saveCatalogItem">
                <h3>{{ $editingItemId ? 'Modifica elemento' : 'Nuovo elemento' }}</h3>
                <div class="ms-fields">
                    <label>Nome <input wire:model="catalogForm.name" maxlength="100" required></label>
                    <label>Categoria <select wire:model="catalogForm.category">
                        @foreach($categories as $key => $category)<option value="{{ $key }}">{{ $category }}</option>@endforeach
                    </select></label>
                    <label>Fornitore <input wire:model="catalogForm.supplier" maxlength="100" placeholder="Es. Preludio, AZ Noleggi"></label>
                    <label>Codice <input wire:model="catalogForm.code" maxlength="60"></label>
                    <label class="ms-field-wide">Scheda prodotto o catalogo <input type="url" wire:model="catalogForm.source_url" maxlength="1000" placeholder="https://"></label>
                    <label class="ms-field-wide">Materiali, finitura e dettagli <textarea wire:model="catalogForm.description" rows="2" maxlength="500"></textarea></label>
                    <label>Campione colore <input type="color" wire:model="catalogForm.color"></label>
                    <label>Foto prodotto <input type="file" wire:model="catalogPhoto" accept="image/jpeg,image/png,image/webp"></label>
                </div>
                @foreach($errors->get('catalogForm.*') as $messages)
                    @foreach($messages as $message) <p class="ms-error">{{ $message }}</p> @endforeach
                @endforeach
                @error('catalogPhoto') <p class="ms-error">{{ $message }}</p> @enderror
                <div class="ms-actions">
                    @if($editingItemId)
                        <button type="button" class="ms-button ms-button-light" wire:click="archiveCatalogItem({{ $editingItemId }})" wire:confirm="Archiviare questo elemento dalla libreria?">Archivia</button>
                    @endif
                    <button type="button" class="ms-button ms-button-light" x-on:click="editing = false">Annulla</button>
                    <button type="submit" class="ms-button" wire:loading.attr="disabled" wire:target="catalogPhoto,saveCatalogItem">Salva elemento</button>
                </div>
            </form>
            <div class="ms-sources">
                <span>Cataloghi fornitori</span>
                <a href="{{ $preludioCatalogUrl }}" target="_blank" rel="noopener">Preludio · PDF <x-heroicon-o-arrow-up-right /></a>
            </div>
        </div>

        <aside class="ms-composition">
            <h3>La tua selezione</h3>
            <dl>
                @foreach($categories as $key => $category)
                    @php($chosen = $this->catalog->get($selection[$key] ?? ''))
                    <div><dt>{{ $category }}</dt><dd>{{ $chosen['name'] ?? 'Da scegliere' }}</dd></div>
                @endforeach
            </dl>
            @error('selection') <p class="ms-error">{{ $message }}</p> @enderror
            @error('ai') <p class="ms-error">{{ $message }}</p> @enderror
            <button type="button" class="ms-button" wire:click="generateTable" wire:loading.attr="disabled" @disabled(!$aiReady || $pending)><x-heroicon-o-sparkles /> Genera dettaglio</button>
            <button type="button" class="ms-button ms-button-light" wire:click="saveBrief" wire:loading.attr="disabled">Salva abbinamento</button>
            @unless($aiReady)
                <p class="ms-provider"><x-heroicon-o-information-circle /> Attiva OpenAI per creare il visual della tavola.</p>
            @endunless
        </aside>
    </div>
</section>

<x-filament-panels::page>
    <link rel="stylesheet" href="{{ asset('css/moodboard-studio.css') }}">

    <div class="ms" x-data="{ tab: 'studio', category: 'chair', editing: false }"
        x-on:moodboard-visual-queued.window="tab = 'studio'"
        x-on:moodboard-item-saved.window="category = $event.detail.category; editing = false"
        @if($pending) wire:poll.5s.visible @endif>
        <div class="ms-topline">
            <a href="{{ $backUrl }}"><x-heroicon-o-arrow-left /> {{ $isLead ? 'Torna alla proposta' : 'Torna ai moodboard' }}</a>
            <span>{{ $eventName }}</span>
        </div>

        <header class="ms-hero" style="--ms-hero: url('{{ asset('images/moodboard-studio/tuscan-reception.jpg') }}')">
            <div class="ms-hero-inner">
                <span class="ms-flag"><x-heroicon-o-sparkles /> Sperimentale</span>
                <h1>{{ __('Moodboard') }} <em>AI</em></h1>
                <p>Dal primo riferimento alla proposta visiva per gli sposi.</p>
            </div>
            <div class="ms-hero-palette" aria-label="Palette dell’evento">
                @foreach($brief['palette'] ?? [] as $color)
                    @if(is_string($color) && preg_match('/^#[a-f0-9]{6}$/i', $color))
                        <span style="background: {{ $color }}"></span>
                    @endif
                @endforeach
            </div>
        </header>

        <nav class="ms-tabs" aria-label="Sezioni di Moodboard AI">
            <button type="button" x-on:click="tab = 'studio'" x-bind:aria-pressed="tab === 'studio'"><x-heroicon-o-photo /> Studio</button>
            <button type="button" x-on:click="tab = 'table'" x-bind:aria-pressed="tab === 'table'"><x-heroicon-o-squares-2x2 /> Mise en place</button>
            <button type="button" x-on:click="tab = 'proposal'" x-bind:aria-pressed="tab === 'proposal'"><x-heroicon-o-document-text /> Proposta <span class="ms-count">{{ $approved->count() }}</span></button>
        </nav>

        <div x-show="tab === 'studio'" class="ms-stack">
            <div class="ms-workspace">
                <section class="ms-card ms-canvas" id="ms-canvas">
                    <div class="ms-card-heading">
                        <div>
                            <h2>{{ $active?->title ?? 'Tavola di lavoro' }}</h2>
                            <p>{{ $active ? $active::KINDS[$active->kind] : 'Carica una foto, componi un collage o genera una proposta dal brief.' }}</p>
                        </div>
                        @if($active?->approved_at)
                            <span class="ms-status"><x-heroicon-o-check /> In proposta</span>
                        @endif
                    </div>

                    @if($active?->status === 'ready')
                        <div class="ms-frame" wire:key="active-visual-{{ $active->id }}" x-data="{compare: false}">
                            <div class="ms-image-wrap" x-bind:class="{ 'ms-compare': compare }">
                                @if($parentVisual?->status === 'ready')
                                    <figure x-show="compare" x-cloak>
                                        <img src="{{ route('admin.moodboard.visual', $parentVisual) }}" alt="{{ $parentVisual->title }}">
                                        <figcaption>Prima</figcaption>
                                    </figure>
                                @endif
                                <figure>
                                    <img src="{{ route('admin.moodboard.visual', $active) }}" alt="{{ $active->title }}">
                                    <figcaption x-show="compare" x-cloak>Dopo</figcaption>
                                </figure>
                            </div>
                            <div class="ms-canvas-tools">
                                @if($parentVisual?->status === 'ready')
                                    <button type="button" class="ms-small" x-on:click="compare = !compare" x-bind:aria-pressed="compare"><x-heroicon-o-arrows-right-left /> Confronta</button>
                                @endif
                                <a class="ms-small" href="{{ route('admin.moodboard.visual', $active) }}" target="_blank" rel="noopener"><x-heroicon-o-arrows-pointing-out /> Apri</a>
                                <a class="ms-small" href="{{ route('admin.moodboard.visual', $active) }}" download="{{ str($active->title)->slug()->toString() ?: 'visual' }}.jpg"><x-heroicon-o-arrow-down-tray /> Scarica</a>
                                <button type="button" class="ms-small" wire:click="rotatePhoto({{ $active->id }})" wire:loading.attr="disabled" wire:target="rotatePhoto"><x-heroicon-o-arrow-path /> Ruota</button>
                                <details class="ms-rename">
                                    <summary class="ms-small"><x-heroicon-o-pencil /> Rinomina</summary>
                                    <form wire:submit="renameVisual({{ $active->id }})" class="ms-actions">
                                        <label class="sr-only" for="ms-visual-title">Titolo del visual</label>
                                        <input id="ms-visual-title" wire:model="visualTitle" maxlength="120" placeholder="{{ $active->title }}">
                                        <button class="ms-button" type="submit">Salva</button>
                                        @error('visualTitle') <span class="ms-error">{{ $message }}</span> @enderror
                                    </form>
                                </details>
                                <button type="button" class="ms-button {{ $active->approved_at ? 'ms-button-light' : '' }}" wire:click="toggleApproval({{ $active->id }})" wire:loading.attr="disabled" wire:target="toggleApproval">
                                    <x-heroicon-o-check /> {{ $active->approved_at ? 'Togli dalla proposta' : 'Aggiungi alla proposta' }}
                                </button>
                            </div>
                        </div>
                    @elseif($active)
                        <div class="ms-placeholder">
                            @if($active->status === 'failed')
                                <x-heroicon-o-exclamation-circle />
                                <strong>Generazione interrotta</strong>
                                <p>La richiesta e le altre versioni sono ancora disponibili.</p>
                                @if($aiReady)
                                    <button type="button" class="ms-button" wire:click="retryVisual({{ $active->id }})" wire:loading.attr="disabled" @disabled($pending)>Riprova</button>
                                @endif
                            @else
                                <x-heroicon-o-sparkles />
                                <strong>{{ $active->status === 'queued' ? 'Visual in coda' : 'Visual in lavorazione' }}</strong>
                                <p>Puoi consultare le altre versioni mentre aspetti.</p>
                            @endif
                        </div>
                    @else
                        <div class="ms-example">
                            <img src="{{ asset('images/moodboard-studio/table-inspiration.jpg') }}" alt="Apparecchiatura di esempio con lino avorio e posate dorate">
                            <span>Esempio di visual</span>
                        </div>
                    @endif

                    @if($versions->isNotEmpty())
                        <div class="ms-timeline">
                            <h3>Versioni</h3>
                            <div class="ms-thumbs">
                                @foreach($versions as $visual)
                                    <button type="button" class="ms-thumb" wire:key="version-{{ $visual->id }}" wire:click="selectVisual({{ $visual->id }})" aria-pressed="{{ $visual->id === $active?->id ? 'true' : 'false' }}" title="{{ $visual->title }}">
                                        @if($visual->status === 'ready')
                                            <img loading="lazy" src="{{ route('admin.moodboard.visual', $visual) }}" alt="">
                                        @else
                                            <span class="ms-thumb-placeholder"><x-heroicon-o-clock /></span>
                                        @endif
                                        <span>{{ $visual->title }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </section>

                <aside class="ms-card ms-chat">
                    <div class="ms-card-heading">
                        <div class="ms-chat-heading">
                            <span class="ms-icon-tile"><x-heroicon-o-sparkles /></span>
                            <div><h2>Chat di modifica</h2><p>Una variante per ogni richiesta</p></div>
                        </div>
                    </div>

                    <div class="ms-chat-thread">
                        @forelse($ancestors as $version)
                            @if($version->instruction)
                                <p class="ms-message" wire:key="chat-{{ $version->id }}">{{ $version->instruction }}</p>
                            @elseif($loop->first)
                                <p class="ms-chat-base">{{ $version->title }}</p>
                            @endif
                        @empty
                            <p class="ms-chat-base">Apri o carica un visual per iniziare a modificarlo.</p>
                        @endforelse
                    </div>

                    @if($active?->status === 'ready')
                        <div class="ms-suggestions">
                            @foreach(['Più candele', 'Una versione serale', 'Riduci i fiori', 'Prova tavoli imperiali'] as $idea)
                                <button type="button" x-on:click="$wire.instruction = @js($idea); $refs.prompt.focus()">{{ $idea }}</button>
                            @endforeach
                        </div>
                        <form class="ms-chat-form" wire:submit="createVariation({{ $active->id }})">
                            <label for="ms-instruction" class="sr-only">Descrivi la modifica</label>
                            <textarea id="ms-instruction" wire:model="instruction" x-ref="prompt" rows="3" maxlength="1200" placeholder="Mantieni lo stile, ma rendilo più minimal…"></textarea>
                            @error('instruction') <p class="ms-error">{{ $message }}</p> @enderror
                            <button type="submit" class="ms-button" wire:loading.attr="disabled" @disabled(!$aiReady || $pending)><x-heroicon-o-paper-airplane /> Crea variante</button>
                        </form>
                    @endif

                    @unless($aiReady)
                        <p class="ms-provider"><x-heroicon-o-information-circle /> Attiva OpenAI per generare e modificare le immagini.</p>
                    @endunless
                    @error('ai') <p class="ms-error ms-chat-error">{{ $message }}</p> @enderror
                </aside>
            </div>

            <div class="ms-setup">
                @include('filament.moodboard.brief')
                @include('filament.moodboard.references')
            </div>
        </div>

        <div x-show="tab === 'table'" x-cloak>
            @include('filament.moodboard.catalog')
        </div>

        <section class="ms-card ms-proposal" x-show="tab === 'proposal'" x-cloak>
            <div class="ms-card-heading">
                <div><h2>Proposta per gli sposi</h2><p>I visual selezionati saranno impaginati in un PDF, uno per pagina.</p></div>
                @if($approved->isNotEmpty())
                    <a href="{{ route('admin.moodboard.pdf', $this->studio) }}" class="ms-button"><x-heroicon-o-arrow-down-tray /> Scarica PDF</a>
                @endif
            </div>
            @if($approved->isEmpty())
                <div class="ms-empty">
                    <x-heroicon-o-document-text />
                    <p>Apri un visual nello Studio e aggiungilo alla proposta.</p>
                    <button class="ms-button ms-button-light" type="button" x-on:click="tab = 'studio'">Vai allo Studio</button>
                </div>
            @else
                <div class="ms-proposal-grid">
                    @foreach($approved as $visual)
                        <article wire:key="approved-{{ $visual->id }}">
                            <button type="button" wire:click="selectVisual({{ $visual->id }})" x-on:click="tab = 'studio'">
                                <img src="{{ route('admin.moodboard.visual', $visual) }}" alt="{{ $visual->title }}">
                            </button>
                            <div><h3>{{ $visual->title }}</h3><button type="button" class="ms-small" wire:click="toggleApproval({{ $visual->id }})" wire:loading.attr="disabled" wire:target="toggleApproval">Rimuovi</button></div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>

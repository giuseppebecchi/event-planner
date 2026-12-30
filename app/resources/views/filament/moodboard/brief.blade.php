<section class="ms-card">
    <div class="ms-card-heading"><div><h2>Brief creativo</h2><p>Affina la direzione visiva a partire dai dati dell’evento.</p></div></div>
    <form class="ms-brief" wire:submit="saveBrief">
        <div class="ms-fields">
            <label>{{ __('Location') }} <input type="text" wire:model="brief.venue" maxlength="255" placeholder="Es. Villa tra gli ulivi"></label>
            <label>Invitati <input type="number" wire:model="brief.guests" min="1" max="10000" placeholder="Es. 100"></label>
            <label class="ms-field-wide">Ricevimento <input type="text" wire:model="brief.reception" maxlength="200" placeholder="Es. Cena in giardino con tavoli imperiali"></label>
            <label class="ms-field-wide">Stile <textarea wire:model="brief.style" rows="3" maxlength="5000" placeholder="Es. Elegante toscano, romantico e naturale"></textarea></label>
            <label class="ms-field-wide">Indicazioni del planner <textarea wire:model="brief.notes" rows="2" maxlength="1800" placeholder="Es. Luce calda al tramonto, fiori bassi e candele"></textarea></label>
        </div>
        <div class="ms-palette">
            <span>{{ __('Palette') }}</span>
            @for($i = 0; $i < 3; $i++)
                <label title="Colore {{ $i + 1 }}"><span class="sr-only">Colore {{ $i + 1 }}</span><input type="color" wire:model.live="brief.palette.{{ $i }}"></label>
            @endfor
        </div>
        @if($this->questionnaireAnswers->isNotEmpty() || $this->eventDesign->pinterest())
            <details class="ms-questionnaire" x-data="{ expanded: false }" x-bind:open="expanded" x-on:toggle="expanded = $el.open">
                <summary>
                    <x-heroicon-o-document-text />
                    <strong>Dal questionario degli sposi</strong>
                    @if($this->questionnaireAnswers->isNotEmpty())
                        <span class="ms-count">{{ count($leadAnswerKeys) }} in uso</span>
                    @endif
                </summary>
                <div class="ms-questionnaire-content">
                    @if($this->questionnaireAnswers->isNotEmpty())
                        <p>Le risposte selezionate si aggiungono al brief creativo.</p>
                        <fieldset aria-label="Risposte da usare nel visual">
                            @foreach($this->questionnaireAnswers as $key => $answer)
                                <label class="ms-questionnaire-answer" wire:key="lead-answer-{{ $key }}">
                                    <input type="checkbox" wire:model.live="leadAnswerKeys" value="{{ $key }}">
                                    <span><strong>{{ $answer['title'] }}</strong><span>{{ $answer['value'] }}</span></span>
                                </label>
                            @endforeach
                        </fieldset>
                    @endif
                    @if($pinterest = $this->eventDesign->pinterest())
                        <a class="ms-caption-link" href="{{ $pinterest }}" target="_blank" rel="noopener noreferrer">Apri la bacheca Pinterest <x-heroicon-o-arrow-up-right /></a>
                    @endif
                    @error('leadAnswerKeys.*') <p class="ms-error">{{ $message }}</p> @enderror
                </div>
            </details>
        @endif
        @foreach($errors->get('brief.*') as $messages)
            @foreach($messages as $message) <p class="ms-error">{{ $message }}</p> @endforeach
        @endforeach
        <div class="ms-actions">
            <button type="submit" class="ms-button ms-button-light" wire:loading.attr="disabled">Salva brief</button>
            @unless($isLead)
                <label class="sr-only" for="ms-proposal-count">Numero di visual</label>
                <select id="ms-proposal-count" wire:model="proposalCount" class="ms-compact-select"><option value="3">3 visual</option><option value="2">2 visual</option></select>
            @endunless
            <button type="button" class="ms-button" wire:click="generateScenes" wire:loading.attr="disabled" @disabled(!$aiReady || $pending)>
                <x-heroicon-o-sparkles /> {{ $isLead ? 'Genera un visual' : 'Genera proposte' }}
            </button>
        </div>
    </form>
</section>

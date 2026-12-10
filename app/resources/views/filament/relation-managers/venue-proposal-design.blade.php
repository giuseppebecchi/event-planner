<div class="venue-design" x-data="{
    activeSlot: 0,
    resizePreview() {
        const grid = this.$el.querySelector('.vd-grid');
        const paper = this.$el.querySelector('.vd-paper');
        if (!grid || !paper) return;
        const height = Math.max(260, window.innerHeight - Math.max(12, grid.getBoundingClientRect().top) - 24);
        this.$el.style.setProperty('--vd-stage-height', height + 'px');
        const width = Math.min(paper.parentElement.clientWidth, height * 297 / 210);
        paper.style.width = width + 'px';
        const frame = paper.querySelector('iframe');
        if (frame) frame.style.transform = 'scale(' + (width / 1123) + ')';
    },
    dropPhoto(event, slot) {
        event.preventDefault();
        event.stopPropagation();
        const id = Number(event.dataTransfer.getData('text/plain'));
        if (id > 0) {
            if (slot === -1) $wire.setBackground(id);
            else $wire.assignPhoto(slot, id);
        }
    }
}" x-init="$nextTick(() => resizePreview()); new ResizeObserver(() => resizePreview()).observe($el)"
    x-on:resize.window="resizePreview()" x-on:scroll.window.debounce.120ms="resizePreview()">
    <style>
        .venue-design { --vd-border: #ded8ce; --vd-green: #627563; color: #2d2a26; }
        .venue-design .vd-grid { display: grid; grid-template-columns: minmax(0, 1fr) clamp(300px, 32vw, 460px); gap: 20px; align-items: start; }
        .venue-design .vd-preview { display: flex; justify-content: center; min-width: 0; }
        .venue-design .vd-paper { position: relative; width: 100%; aspect-ratio: 297 / 210; flex-shrink: 0; overflow: hidden; background: #fbf8f4; box-shadow: 0 5px 24px #00000014; }
        .venue-design iframe { position: absolute; top: 0; left: 0; width: 1123px; height: 794px; border: 0; transform-origin: top left; pointer-events: none; }
        .venue-design .vd-slot { position: absolute; border: 1px dashed #ffffffbb; background: #ffffff08; border-radius: 3px; cursor: pointer; }
        .venue-design .vd-slot.active { border: 2px solid #d5b571; background: #d5b57112; }
        .venue-design .vd-slot:focus-visible { outline: 3px solid #d5b571; outline-offset: 3px; }
        .venue-design .vd-number { position: absolute; top: 3px; left: 3px; min-width: 20px; padding: 1px 5px; background: #fff; color: #2d2a26; border-radius: 4px; font-size: 11px; font-weight: 700; }
        .venue-design .vd-remove { position: absolute; top: 3px; right: 3px; width: 20px; height: 20px; border-radius: 4px; background: #fff; color: #8d2929; font-size: 17px; line-height: 18px; }
        .venue-design .vd-fit { position: absolute; left: 3px; bottom: 3px; width: 70px; border: 1px solid var(--vd-border); border-radius: 4px; padding: 2px 20px 2px 5px; background-color: #fff; color: #2d2a26; font-size: 11px; line-height: 18px; }
        .venue-design .vd-empty { position: absolute; inset: 25px 6px; display: flex; align-items: center; justify-content: center; color: #fff; font-size: 11px; text-align: center; text-shadow: 0 1px 3px #000; }
        .venue-design .vd-background-target { position: absolute; left: 5%; bottom: 3%; padding: 6px 9px; border: 1px dashed #fff; border-radius: 5px; background: #2d2a268c; color: #fff; font-size: 11px; }
        .venue-design .vd-background-target.active { border: 2px solid #d5b571; }
        .venue-design .vd-library { display: flex; flex-direction: column; min-height: 260px; height: var(--vd-stage-height, calc(100dvh - 220px)); padding: 14px; border: 1px solid var(--vd-border); border-radius: 14px; background: #fff; overflow: hidden; }
        .venue-design .vd-controls { flex-shrink: 0; padding-bottom: 12px; border-bottom: 1px solid var(--vd-border); }
        .venue-design .vd-layout-label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; }
        .venue-design .vd-layout-select { width: 100%; border: 1px solid var(--vd-border); border-radius: 8px; padding: 8px 30px 8px 10px; background-color: #fff; color: #2d2a26; font-size: 13px; }
        .venue-design .vd-hint { color: #70685f; font-size: 12px; line-height: 1.4; margin-top: 7px; }
        .venue-design .vd-status { margin-top: 9px; color: var(--vd-green); font-size: 12px; }
        .venue-design .vd-library-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 9px; margin-top: 12px; align-content: start; overflow-y: auto; min-height: 0; }
        .venue-design .vd-photo { min-width: 0; padding: 4px; border: 1px solid var(--vd-border); border-radius: 7px; background: #faf8f4; }
        .venue-design .vd-photo.is-background { border-color: var(--vd-green); background: #f0f4ee; }
        .venue-design .vd-photo-button { display: block; width: 100%; cursor: grab; text-align: left; }
        .venue-design .vd-photo img { width: 100%; height: 82px; object-fit: contain; }
        .venue-design .vd-photo-title { display: block; padding: 3px 2px; font-size: 11px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .venue-design .vd-background-radio { display: flex; align-items: center; gap: 5px; font-size: 11px; padding: 3px 2px; cursor: pointer; }
        .venue-design .vd-background-radio input { width: 13px; height: 13px; accent-color: var(--vd-green); }
        .venue-design .vd-error { margin: 0 0 8px; color: #b91c1c; font-size: 12px; }
        @media (max-width: 850px) {
            .venue-design .vd-grid { grid-template-columns: minmax(0, 1fr); }
            .venue-design .vd-library { height: 420px; }
            .venue-design .vd-library-grid { grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); }
        }
    </style>

    <div class="vd-grid">
        <div class="vd-preview">
            <div class="vd-paper">
                <iframe title="Venue proposal page preview" srcdoc="{{ $previewHtml }}" sandbox="" tabindex="-1" x-on:load="resizePreview()"></iframe>
                @foreach ($photoSlots as $index => [$x, $y, $width, $height])
                    <div wire:key="venue-slot-{{ $layout }}-{{ $index }}" class="vd-slot" role="button" tabindex="0"
                        aria-label="Photo frame {{ $index + 1 }}"
                        :class="{ active: activeSlot === {{ $index }} }"
                        style="left: {{ (159 + $x) / 297 * 100 }}%; top: {{ (18 + $y) / 210 * 100 }}%; width: {{ $width / 297 * 100 }}%; height: {{ $height / 210 * 100 }}%;"
                        x-on:click="activeSlot = {{ $index }}" x-on:keydown.enter.prevent="activeSlot = {{ $index }}" x-on:keydown.space.prevent="activeSlot = {{ $index }}"
                        draggable="{{ filled($photoIds[$index] ?? null) ? 'true' : 'false' }}"
                        x-on:dragstart="$event.dataTransfer.setData('text/plain', '{{ $photoIds[$index] ?? '' }}')"
                        x-on:dragover.prevent="$event.dataTransfer.dropEffect = 'move'"
                        x-on:drop="dropPhoto($event, {{ $index }})">
                        <span class="vd-number">{{ $index + 1 }}</span>
                        @if (filled($photoIds[$index] ?? null))
                            <button type="button" class="vd-remove" aria-label="Remove photo from frame {{ $index + 1 }}" wire:click="assignPhoto({{ $index }}, null)" x-on:click.stop>×</button>
                        @else
                            <span class="vd-empty">Drop photo</span>
                        @endif
                        <select class="vd-fit" aria-label="Image sizing for frame {{ $index + 1 }}"
                            wire:change="setFitMode({{ $index }}, $event.target.value)" x-on:click.stop x-on:dragstart.prevent>
                            <option value="cover" @selected(($fitModes[$index] ?? 'cover') === 'cover')>Cover</option>
                            <option value="fit" @selected(($fitModes[$index] ?? 'cover') === 'fit')>Fit</option>
                        </select>
                    </div>
                @endforeach
                <button type="button" class="vd-background-target" :class="{ active: activeSlot === -1 }"
                    x-on:click="activeSlot = -1" x-on:dragover.prevent="$event.dataTransfer.dropEffect = 'copy'"
                    x-on:drop="dropPhoto($event, -1)">Drop background here</button>
            </div>
        </div>
        <aside class="vd-library">
            <div class="vd-controls">
                <label class="vd-layout-label" for="venue-proposal-layout-{{ $this->getId() }}">Photo layout</label>
                <select class="vd-layout-select" id="venue-proposal-layout-{{ $this->getId() }}" wire:model.live="layout" x-on:change="activeSlot = 0">
                    @foreach ($layouts as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                <p class="vd-hint">Drag photos into frames, or select a frame and click a photo. Drag between frames to swap.</p>
                <p class="vd-hint"><strong>Cover:</strong> fill the frame. <strong>Fit:</strong> show the whole photo.</p>
                <div class="vd-status" role="status" aria-live="polite">
                    <span wire:loading>Saving…</span>
                    <span wire:loading.remove>{{ $lastSavedAt ? 'Saved · ' . $lastSavedAt : 'Changes save automatically' }}</span>
                </div>
                @foreach ($errors->all() as $error)
                    <p class="vd-error">{{ $error }}</p>
                @endforeach
            </div>
            <div class="vd-library-grid">
                @forelse ($photos as $photo)
                    <div class="vd-photo {{ $backgroundId === $photo->id ? 'is-background' : '' }}" wire:key="venue-library-{{ $photo->id }}">
                        <button type="button" class="vd-photo-button" draggable="true"
                            x-on:dragstart="$event.dataTransfer.setData('text/plain', '{{ $photo->id }}')"
                            x-on:click="activeSlot === -1 ? $wire.setBackground({{ $photo->id }}) : $wire.assignPhoto(activeSlot, {{ $photo->id }})">
                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($photo->image_path) }}" alt="{{ $photo->title ?: 'Venue photo' }}" draggable="false" loading="lazy">
                            <span class="vd-photo-title">{{ $photo->title ?: 'Photo ' . $loop->iteration }}</span>
                        </button>
                        <label class="vd-background-radio">
                            <input type="radio" name="venue-background-{{ $this->getId() }}" value="{{ $photo->id }}"
                                @checked($backgroundId === $photo->id) wire:click="setBackground({{ $photo->id }})">
                            Background
                        </label>
                    </div>
                @empty
                    <p class="vd-hint">Add photos in Photogallery to start designing your proposal.</p>
                @endforelse
            </div>
        </aside>
    </div>
</div>

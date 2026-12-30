<?php

namespace App\Filament\Resources\Concerns;

use App\Jobs\GenerateMoodboardVisual;
use App\Models\Lead;
use App\Models\MoodboardCatalogItem;
use App\Models\MoodboardStudio;
use App\Models\MoodboardVisual;
use App\Models\Project;
use App\Support\Moodboard\Catalog;
use App\Support\Moodboard\EventDesignContext;
use App\Support\Moodboard\References;
use App\Support\Moodboard\StudioImages;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;
use Throwable;

abstract class MoodboardStudioPage extends Page
{
    use InteractsWithRecord;
    use WithFileUploads;

    private const DEFAULT_PALETTE = ['#879478', '#eee7d7', '#b69b74'];

    private const DIRECTIONS = [
        'Luce naturale' => 'Natural daylight, refined, airy and grounded in the architecture.',
        'Ora dorata' => 'Golden-hour light, warm and romantic, with an emphasis on textures and the garden.',
        'Atmosfera serale' => 'An intimate twilight reception with candlelight and softly illuminated architecture.',
    ];

    protected static ?string $breadcrumb = 'Moodboard AI';

    protected string $view = 'filament.moodboard.studio';

    protected Width|string|null $maxContentWidth = Width::Full;

    public array $brief = [];

    public array $referenceKeys = [];

    public array $leadAnswerKeys = [];

    public array $selection = [];

    public array $catalogForm = [];

    public array $photos = [];

    public $catalogPhoto = null;

    public string $instruction = '';

    public string $visualTitle = '';

    public int $proposalCount = 3;

    #[Locked]
    public ?int $selectedVisualId = null;

    #[Locked]
    public ?int $editingItemId = null;

    public static function canAccess(array $parameters = []): bool
    {
        $record = $parameters['record'] ?? null;

        return MoodboardStudio::allowsAccess($record instanceof Project || $record instanceof Lead ? $record : null)
            && parent::canAccess($parameters);
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $owner = $this->owner();
        $saved = $this->studio?->brief ?? [];
        $defaults = $this->eventDesign->briefDefaults();
        $savedFields = $saved['fields'] ?? [];
        if (! array_key_exists('lead_answers', $saved)) {
            $savedFields = array_filter($savedFields, fn (mixed $value): bool => filled($value));
        }
        $this->brief = [
            ...$defaults,
            'palette' => self::DEFAULT_PALETTE,
            ...$savedFields,
        ];

        $answers = $this->questionnaireAnswers;
        $defaultAnswers = $answers->where('default', true)->keys()->all();
        $newAnswers = array_diff($defaultAnswers, $saved['known_lead_answers'] ?? []);
        $this->leadAnswerKeys = array_values(array_unique(array_intersect(
            [...($saved['lead_answers'] ?? []), ...$newAnswers],
            $answers->keys()->all(),
        )));
        $this->referenceKeys = array_values(array_intersect($saved['references'] ?? [], $this->references->keys()->all()));
        if (! array_key_exists('references', $saved)) {
            $venue = $this->references->where('source', 'venue');
            $inspiration = $this->references->where('source', 'questionnaire')->take(2);
            $this->referenceKeys = $venue->take(4 - $inspiration->count())->union($inspiration)->keys()->all();
            if ($this->referenceKeys === [] && $this->references->has('cover')) {
                $this->referenceKeys = ['cover'];
            }
        }
        $this->selection = $saved['items'] ?? [];
        $this->proposalCount = $owner instanceof Lead ? 1 : 3;
        $this->resetCatalogForm();
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    public function getTitle(): string
    {
        return 'Moodboard AI';
    }

    public function getHeading(): ?string
    {
        return null;
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getSubNavigation(): array
    {
        return [];
    }

    abstract protected function backUrl(): string;

    #[Computed]
    public function studio(): ?MoodboardStudio
    {
        return MoodboardStudio::where(MoodboardStudio::ownerKey($this->owner()))->first();
    }

    #[Computed]
    public function eventDesign(): EventDesignContext
    {
        return new EventDesignContext($this->owner());
    }

    #[Computed]
    public function questionnaireAnswers(): Collection
    {
        return $this->eventDesign->questionnaire();
    }

    #[Computed]
    public function references(): Collection
    {
        return References::for($this->owner(), $this->studio, $this->eventDesign);
    }

    #[Computed]
    public function catalog(): Collection
    {
        return Catalog::items((int) $this->owner()->organization_id);
    }

    protected function getViewData(): array
    {
        $visuals = $this->studio?->visuals()->latest('id')->get() ?? collect();
        $versions = $visuals->where('kind', '!=', 'reference')->values();
        $approved = $visuals->whereNotNull('approved_at')->where('status', 'ready')->sortBy([['approved_at', 'asc'], ['id', 'asc']])->values();
        $active = $this->selectedVisualId
            ? $visuals->firstWhere('id', $this->selectedVisualId)
            : ($approved->first() ?? $versions->first() ?? $visuals->first());
        $ancestors = collect();
        for ($version = $active; $version; $version = $visuals->firstWhere('id', $version->parent_id)) {
            $ancestors->prepend($version);
        }

        return [
            'eventName' => (string) $this->getRecordTitle(),
            'isLead' => $this->owner() instanceof Lead,
            'backUrl' => $this->backUrl(),
            'aiReady' => filled(config('moodboard.openai_key')),
            'active' => $active,
            'parentVisual' => $active?->parent_id ? $visuals->firstWhere('id', $active->parent_id) : null,
            'ancestors' => $ancestors,
            'versions' => $versions,
            'approved' => $approved,
            'pending' => $versions->whereIn('status', ['queued', 'processing'])->isNotEmpty(),
            'categories' => MoodboardCatalogItem::CATEGORIES,
            'preludioCatalogUrl' => Catalog::PRELUDIO_PDF,
        ];
    }

    public function saveBrief(): void
    {
        $this->persistBrief($this->validatedBrief());
        Notification::make()->title('Brief salvato')->success()->send();
    }

    public function toggleReference(string $key): void
    {
        abort_unless($this->references->has($key), 404);
        $this->resetErrorBag('referenceKeys');
        if (in_array($key, $this->referenceKeys, true)) {
            $this->referenceKeys = array_values(array_diff($this->referenceKeys, [$key]));

            return;
        }

        if (count($this->referenceKeys) >= 4) {
            $this->addError('referenceKeys', 'Puoi usare fino a quattro foto alla volta.');

            return;
        }

        $this->referenceKeys[] = $key;
    }

    public function openReference(string $key, StudioImages $images): void
    {
        $reference = $this->references->get($key);
        abort_unless($reference, 404);
        if (isset($reference['visual_id'])) {
            $this->selectVisual($reference['visual_id']);

            return;
        }

        try {
            $bytes = $images->normalize($images->read($reference['disk'], $reference['path']));
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['referenceKeys' => $exception->getMessage()]);
        }

        $studio = $this->ensureStudio();
        DB::transaction(function () use ($studio, $images, $bytes, $reference, $key): void {
            MoodboardStudio::whereKey($studio->id)->lockForUpdate()->firstOrFail();
            $existing = $studio->visuals()->where('kind', 'reference')->where('input->source', $key)->first();
            if ($existing) {
                $this->selectVisual($existing->id);

                return;
            }

            $this->saveImage($studio, $images, $bytes, [
                'kind' => 'reference',
                'title' => mb_substr($reference['title'], 0, 120),
                'input' => ['source' => $key],
            ]);
        });
        unset($this->references);
    }

    public function uploadPhotos(StudioImages $images): void
    {
        $files = $this->validate([
            'photos' => ['required', 'array', 'max:4'],
            'photos.*' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:10240'],
        ])['photos'];
        $studio = $this->ensureStudio();
        $paths = [];

        try {
            DB::transaction(function () use ($files, $images, $studio, &$paths): void {
                foreach ($files as $file) {
                    $path = $images->store('moodboard-studios/'.$studio->id, $images->normalize($file->get()));
                    $paths[] = $path;
                    $visual = $studio->visuals()->create([
                        'kind' => 'reference',
                        'title' => mb_substr(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 0, 120) ?: 'Foto caricata',
                        'image_path' => $path,
                    ]);
                    $this->selectedVisualId = $visual->id;
                }
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($paths);
            $this->selectedVisualId = null;
            if ($exception instanceof InvalidArgumentException) {
                throw ValidationException::withMessages(['photos' => $exception->getMessage()]);
            }

            throw $exception;
        }

        $this->photos = [];
        unset($this->references);
        Notification::make()->title('Foto aggiunte ai riferimenti')->success()->send();
    }

    public function composeCollage(StudioImages $images): void
    {
        $data = $this->validatedBrief();
        $references = $this->selectedReferences();
        if (! $references) {
            throw ValidationException::withMessages(['referenceKeys' => 'Seleziona almeno una foto per costruire il collage.']);
        }

        try {
            $bytes = $images->collage($references, $data['fields']['palette']);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['referenceKeys' => $exception->getMessage()]);
        }

        $studio = $this->persistBrief($data);
        $this->saveImage($studio, $images, $bytes, [
            'kind' => 'collage', 'title' => 'Moodboard · collage',
            'input' => ['brief' => $data['fields']],
        ]);
    }

    public function generateScenes(): void
    {
        $count = $this->validate([
            'proposalCount' => ['required', 'integer', Rule::in($this->owner() instanceof Lead ? [1] : [2, 3])],
        ])['proposalCount'];

        $data = $this->validatedBrief();
        $input = $this->visualInput($data);
        if (! filled($data['fields']['style'] ?? null) && ! filled($data['fields']['notes'] ?? null)
            && ! $input['references'] && ! $input['items'] && ! $input['questionnaire']) {
            throw ValidationException::withMessages(['brief.style' => 'Aggiungi lo stile, una nota, una foto o un elemento della mise en place.']);
        }

        $studio = $this->ensureStudio();
        $directions = array_slice(self::DIRECTIONS, 0, $count, true);
        $requests = [];
        foreach ($directions as $title => $direction) {
            $requests[] = ['kind' => 'scene', 'title' => $title, 'input' => [...$input, 'direction' => $direction]];
        }

        $this->enqueue($studio, $requests, $data);
    }

    public function generateTable(): void
    {
        $data = $this->validatedBrief();
        $input = $this->visualInput($data, detail: true);
        if (! collect($input['items'])->contains(fn (array $item): bool => $item['category'] !== 'chair')) {
            throw ValidationException::withMessages(['selection' => 'Scegli un elemento da tavola o un allestimento per generare il dettaglio.']);
        }

        $this->enqueue($this->ensureStudio(), [[
            'kind' => 'table',
            'title' => 'Dettaglio mise en place',
            'input' => $input,
        ]], $data);
        $this->dispatch('moodboard-visual-queued');
    }

    public function selectVisual(int $id): void
    {
        $visual = $this->findVisual($id);
        $this->selectedVisualId = $visual->id;
        $this->visualTitle = $visual->title;
        $this->resetErrorBag(['instruction', 'visualTitle', 'ai']);
    }

    public function createVariation(int $id): void
    {
        $base = $this->findVisual($id, ready: true);
        $instruction = trim($this->instruction);
        $this->instruction = $instruction;
        $this->validate(['instruction' => ['required', 'string', 'max:1200']]);

        $this->enqueue($this->studio, [[
            'kind' => $base->kind === 'table' ? 'table' : 'scene',
            'title' => 'Variante · '.mb_strimwidth($instruction, 0, 56, '…'),
            'parent_id' => $base->id,
            'instruction' => $instruction,
            'input' => [
                'brief' => $base->input['brief'] ?? [],
                'palette_suggested' => $base->input['palette_suggested'] ?? false,
                'questionnaire' => $base->input['questionnaire'] ?? [],
                'venue_details' => $base->input['venue_details'] ?? [],
                'items' => $base->input['items'] ?? [],
                'references' => [['disk' => 'local', 'path' => $base->image_path, 'label' => 'the original image to edit']],
            ],
        ]]);
        $this->instruction = '';
    }

    public function rotatePhoto(int $id, StudioImages $images): void
    {
        $base = $this->findVisual($id, ready: true);
        $this->saveImage($this->studio, $images, $images->rotate($images->read('local', $base->image_path)), [
            'kind' => $base->kind === 'reference' ? 'scene' : $base->kind,
            'title' => mb_substr($base->title, 0, 100).' · ruotata',
            'parent_id' => $base->id,
            'instruction' => 'Ruota a destra',
            'input' => $base->input,
        ]);
    }

    public function retryVisual(int $id): void
    {
        $this->requireAi();
        $visual = $this->findVisual($id);
        DB::transaction(function () use ($visual): void {
            $this->lockStudio($this->studio);
            if ($this->studio->visuals()->whereKey($visual->id)->where('status', 'failed')->update(['status' => 'queued'])) {
                GenerateMoodboardVisual::dispatch($visual->id);
            }
        });
    }

    public function renameVisual(int $id): void
    {
        $this->visualTitle = trim($this->visualTitle);
        $data = $this->validate(['visualTitle' => ['required', 'string', 'max:120']]);
        $this->findVisual($id, ready: true)->update(['title' => $data['visualTitle']]);
    }

    public function toggleApproval(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $visual = $this->studio?->visuals()->where('status', 'ready')->whereNotNull('image_path')->lockForUpdate()->findOrFail($id);
            abort_unless($visual, 404);
            $visual->update(['approved_at' => $visual->approved_at ? null : now()]);
        });
    }

    public function chooseItem(string $key, string $category): void
    {
        abort_unless(($this->catalog->get($key)['category'] ?? null) === $category, 404);
        $this->resetErrorBag('selection');
        $this->selection[$category] = ($this->selection[$category] ?? null) === $key ? null : $key;
    }

    public function resetCatalogForm(string $category = 'chair'): void
    {
        abort_unless(isset(MoodboardCatalogItem::CATEGORIES[$category]), 404);
        $this->editingItemId = null;
        $this->catalogPhoto = null;
        $this->catalogForm = ['category' => $category, 'name' => '', 'color' => '#d4c7b5', 'supplier' => '', 'code' => '', 'source_url' => '', 'description' => ''];
        $this->resetErrorBag();
    }

    public function editCatalogItem(int $id): void
    {
        $item = $this->findItem($id);
        $this->resetCatalogForm($item->category);
        $this->editingItemId = $item->id;
        $this->catalogForm = $item->only(array_keys($this->catalogForm));
    }

    public function saveCatalogItem(StudioImages $images): void
    {
        $this->catalogForm['name'] = trim((string) ($this->catalogForm['name'] ?? ''));
        $data = $this->validate([
            'catalogForm.category' => ['required', Rule::in(array_keys(MoodboardCatalogItem::CATEGORIES))],
            'catalogForm.name' => ['required', 'string', 'max:100'],
            'catalogForm.color' => ['nullable', 'regex:/^#[0-9a-f]{6}$/i'],
            'catalogForm.supplier' => ['nullable', 'string', 'max:100'],
            'catalogForm.code' => ['nullable', 'string', 'max:60'],
            'catalogForm.source_url' => ['nullable', 'url:http,https', 'max:1000'],
            'catalogForm.description' => ['nullable', 'string', 'max:500'],
            'catalogPhoto' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:10240'],
        ])['catalogForm'];
        $item = $this->editingItemId ? $this->findItem($this->editingItemId) : new MoodboardCatalogItem;
        $item->organization_id = $this->owner()->organization_id;
        $path = null;
        if ($this->catalogPhoto) {
            try {
                $path = $images->store('moodboard-catalog/'.$item->organization_id, $images->normalize($this->catalogPhoto->get()));
                $data['image_path'] = $path;
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['catalogPhoto' => $exception->getMessage()]);
            }
        }

        try {
            $item->fill($data)->save();
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }

        $this->resetCatalogForm($item->category);
        unset($this->catalog);
        Notification::make()->title('Elemento salvato in libreria')->success()->send();
        $this->dispatch('moodboard-item-saved', category: $item->category);
    }

    public function archiveCatalogItem(int $id): void
    {
        $item = $this->findItem($id);
        $item->delete();
        if (($this->selection[$item->category] ?? null) === 'item-'.$id) {
            unset($this->selection[$item->category]);
        }
        $this->resetCatalogForm($item->category);
        unset($this->catalog);
        Notification::make()->title('Elemento archiviato')->success()->send();
        $this->dispatch('moodboard-item-saved', category: $item->category);
    }

    protected function owner(): Project|Lead
    {
        $owner = $this->getRecord();
        abort_unless(MoodboardStudio::allowsAccess($owner), 403);

        return $owner;
    }

    private function ensureStudio(): MoodboardStudio
    {
        $studio = $this->studio ?? MoodboardStudio::firstOrCreate(MoodboardStudio::ownerKey($this->owner()));
        unset($this->studio);

        return $studio;
    }

    private function persistBrief(array $data): MoodboardStudio
    {
        $studio = $this->ensureStudio();
        $studio->update(['brief' => $data]);

        return $studio;
    }

    private function validatedBrief(): array
    {
        $data = $this->validate([
            'brief.venue' => ['nullable', 'string', 'max:255'],
            'brief.style' => ['nullable', 'string', 'max:5000'],
            'brief.guests' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'brief.reception' => ['nullable', 'string', 'max:200'],
            'brief.notes' => ['nullable', 'string', 'max:1800'],
            'brief.palette' => ['required', 'array', 'size:3', 'list'],
            'brief.palette.*' => ['required', 'regex:/^#[0-9a-f]{6}$/i'],
            'referenceKeys' => ['array', 'max:4', 'list'],
            'referenceKeys.*' => ['string', 'distinct', Rule::in($this->references->keys()->all())],
            'leadAnswerKeys' => ['array', 'list'],
            'leadAnswerKeys.*' => ['string', 'distinct', Rule::in($this->questionnaireAnswers->keys()->all())],
            'selection' => ['array:'.implode(',', array_keys(MoodboardCatalogItem::CATEGORIES))],
            'selection.*' => ['nullable', 'string'],
        ]);

        return [
            'fields' => $data['brief'],
            'references' => $this->referenceKeys,
            'lead_answers' => $this->leadAnswerKeys,
            'known_lead_answers' => $this->questionnaireAnswers->keys()->all(),
            'items' => collect($data['selection'] ?? [])->filter(
                fn (?string $key, string $category): bool => $key && ($this->catalog->get($key)['category'] ?? null) === $category
            )->all(),
        ];
    }

    private function visualInput(array $data, bool $detail = false): array
    {
        $items = $this->catalog->only($data['items'])->values()->all();
        $references = [];
        foreach ($items as $item) {
            if (! $item['image_path'] || ($detail && $item['category'] === 'chair')) {
                continue;
            }

            $references[] = [
                'disk' => 'local',
                'path' => $item['image_path'],
                'label' => $item['category'] === 'inspiration'
                    ? 'styling inspiration from a full tablescape photograph called '.$item['name']
                    : 'the selected '.$item['category'].' product '.$item['name'],
            ];
        }
        $eventReferences = $this->selectedReferences($detail);
        $brief = $data['fields'];
        $questionnaire = $this->questionnaireAnswers->only($data['lead_answers'])
            ->reject(fn (array $answer): bool => in_array($answer['value'], [$brief['style'] ?? null, $brief['reception'] ?? null], true))
            ->pluck('value', 'label')
            ->map(fn (string $value): string => mb_strimwidth($value, 0, 2200, '…'))->all();

        return [
            'brief' => $brief,
            'palette_suggested' => $brief['palette'] === self::DEFAULT_PALETTE,
            'questionnaire' => $questionnaire,
            'venue_details' => $detail ? [] : $this->eventDesign->venueDetails(),
            'items' => $items,
            'references' => $detail ? [...$references, ...$eventReferences] : [...$eventReferences, ...$references],
        ];
    }

    private function selectedReferences(bool $detail = false): array
    {
        return collect($this->referenceKeys)->map(fn (string $key): array => $this->references->get($key))
            ->reject(fn (array $reference): bool => $detail && in_array($reference['source'], ['venue', 'cover'], true))
            ->map(fn (array $reference): array => array_intersect_key($reference, array_flip(['disk', 'path', 'label'])))
            ->values()->all();
    }

    private function requireAi(): void
    {
        if (! filled(config('moodboard.openai_key'))) {
            throw ValidationException::withMessages(['ai' => 'Configura la chiave OpenAI per generare visual e varianti.']);
        }
    }

    private function lockStudio(MoodboardStudio $studio): void
    {
        MoodboardStudio::whereKey($studio->id)->lockForUpdate()->firstOrFail();
        if ($studio->visuals()->whereIn('status', ['queued', 'processing'])->exists()) {
            throw ValidationException::withMessages(['ai' => 'Attendi il completamento delle immagini in lavorazione.']);
        }
    }

    private function enqueue(MoodboardStudio $studio, array $requests, ?array $brief = null): void
    {
        $this->requireAi();
        $this->selectedVisualId = DB::transaction(function () use ($studio, $requests, $brief): int {
            $this->lockStudio($studio);
            if ($brief !== null) {
                $studio->update(['brief' => $brief]);
            }

            foreach ($requests as $request) {
                $visual = $studio->visuals()->create([...$request, 'status' => 'queued']);
                GenerateMoodboardVisual::dispatch($visual->id);
                $firstId ??= $visual->id;
            }

            return $firstId;
        });
        unset($this->studio);
    }

    private function saveImage(MoodboardStudio $studio, StudioImages $images, string $bytes, array $attributes): void
    {
        $path = $images->store('moodboard-studios/'.$studio->id, $bytes);
        try {
            $visual = $studio->visuals()->create([...$attributes, 'image_path' => $path]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        $this->selectedVisualId = $visual->id;
        $this->visualTitle = $visual->title;
    }

    private function findVisual(int $id, bool $ready = false): MoodboardVisual
    {
        $visual = $this->studio?->visuals()->when($ready, fn ($query) => $query->where('status', 'ready')->whereNotNull('image_path'))->findOrFail($id);
        abort_unless($visual, 404);

        return $visual;
    }

    private function findItem(int $id): MoodboardCatalogItem
    {
        return MoodboardCatalogItem::where('organization_id', $this->owner()->organization_id)->findOrFail($id);
    }
}

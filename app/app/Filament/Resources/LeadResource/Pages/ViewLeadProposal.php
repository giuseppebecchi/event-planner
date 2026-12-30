<?php

namespace App\Filament\Resources\LeadResource\Pages;

use App\Filament\Concerns\EditsProposalElements;
use App\Models\Lead;
use App\Models\ProposalTemplate;
use App\Models\Template;
use App\Support\CompanyProfile;
use App\Support\Language;
use App\Support\ProposalConfiguration;
use App\Support\RichEditorHtmlNormalizer;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

class ViewLeadProposal extends BaseLeadPhasePage
{
    use EditsProposalElements;

    protected string $view = 'filament.proposals.lead';

    protected const PROPOSAL_TEMPLATE_TUSCANY = 'tuscany';

    protected const PROPOSAL_TEMPLATE_LAKE_COMO = 'lake_como';

    protected static ?string $breadcrumb = 'Proposal';

    protected function getPhaseContentField(): string
    {
        return 'proposal_content';
    }

    protected function getPhaseTitle(): string
    {
        return __('Proposal');
    }

    protected function getPhaseDescription(): string
    {
        return __('Proposal drafting, delivery and client feedback for this lead.');
    }

    protected function getPhaseEmptyCopy(): string
    {
        return __('No proposal content has been written yet. Start with headings, bold text and the structure you want to present to the client.');
    }

    protected function getPhaseHeaderActions(): array
    {
        return [
            Action::make('createVisualProposal')
                ->label(__('Switch to visual proposal editor'))
                ->icon('heroicon-o-document-duplicate')
                ->visible(fn (): bool => ! $this->getRecord()->proposal_sent_at && ! $this->getRecord()->proposal_layout)
                ->modalHeading(__('Create a visual proposal'))
                ->modalDescription(__('Your existing service text, conditions and custom photos will be kept. The selected template supplies the cover, titles and remaining images. Sent legacy proposals keep their original download.'))
                ->form([
                    Select::make('template_id')->label(__('Proposal template'))->required()
                        ->options(fn () => $this->localizedProposalOptions())
                        ->helperText(fn () => $this->localizedProposalOptions()->isEmpty() ? __('No proposal templates are available in the couple’s language.') : null),
                ])
                ->action(function (array $data): void {
                    $this->applyVisualProposalTemplate((int) $data['template_id'], true);
                }),
            Action::make('markProposalSent')
                ->label(__('Mark proposal as sent'))
                ->authorize(fn (): bool => auth()->user()?->canSendLeadProposal() ?? true)
                ->icon('heroicon-o-paper-airplane')
                ->color('primary')
                ->requiresConfirmation()
                ->action(function (): void {
                    abort_if(auth()->user()?->canSendLeadProposal() === false, 403);

                    /** @var Lead $lead */
                    $lead = $this->getRecord();
                    if (! $lead->proposal_sent_at && (
                        $lead->proposalLanguage() !== $lead->materialLanguage() ||
                        ($lead->materialLanguage() === Language::Italian && blank($lead->proposal_layout) && blank($lead->proposal_content))
                    )) {
                        Notification::make()->title(__('Create a new draft in the couple’s language before sending.'))->warning()->send();

                        return;
                    }

                    $lead->forceFill([
                        'proposal_sent_at' => $lead->proposal_sent_at ?? now(),
                        'proposal_response_status' => $lead->proposal_response_status ?: 'awaiting',
                    ])->save();

                    Notification::make()->title(__('Proposal marked as sent'))->success()->send();
                }),
            Action::make('addProposalNote')
                ->label(__('Add note / variation'))
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->form([
                    Textarea::make('note')
                        ->label(__('What happened?'))
                        ->rows(5)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    /** @var Lead $lead */
                    $lead = $this->getRecord();

                    $log = $lead->proposal_notes_log ?? [];
                    $log[] = [
                        'note' => trim((string) $data['note']),
                        'created_at' => now()->toDateTimeString(),
                    ];

                    $lead->forceFill(['proposal_notes_log' => $log])->save();

                    Notification::make()->title(__('Note saved'))->success()->send();
                }),
            Action::make('saveClientResponse')
                ->label(__('Save client response'))
                ->icon('heroicon-o-chat-bubble-bottom-center-text')
                ->color('gray')
                ->form([
                    Select::make('proposal_response_status')
                        ->label(__('Client response'))
                        ->options(array_map('__', Lead::PROPOSAL_RESPONSE_OPTIONS))
                        ->required(),
                    Textarea::make('note')
                        ->label(__('Optional note'))
                        ->rows(4),
                ])
                ->fillForm(fn (): array => [
                    'proposal_response_status' => $this->getRecord()->proposal_response_status,
                ])
                ->action(function (array $data): void {
                    /** @var Lead $lead */
                    $lead = $this->getRecord();

                    $payload = [
                        'proposal_response_status' => $data['proposal_response_status'],
                        'proposal_response_at' => now(),
                    ];

                    if (filled($data['note'] ?? null)) {
                        $log = $lead->proposal_notes_log ?? [];
                        $log[] = [
                            'note' => trim((string) $data['note']),
                            'created_at' => now()->toDateTimeString(),
                        ];
                        $payload['proposal_notes_log'] = $log;
                    }

                    $lead->forceFill($payload)->save();

                    Notification::make()->title(__('Client response saved'))->success()->send();
                }),
        ];
    }

    public function getCachedHeaderActions(): array
    {
        // Keep the actions registered for the sidebar, but omit their header buttons.
        return [];
    }

    public function configureProposalAction(): Action
    {
        return Action::make('configureProposal')
            ->label(__('Configure proposal'))
            ->icon('heroicon-o-adjustments-horizontal')
            ->color('gray')
            ->modalWidth('7xl')
            ->fillForm(fn (): array => $this->proposalConfigurationFormData())
            ->form([
                RichEditor::make('proposal_wedding_planning_service')
                    ->label(__('Wedding planning service'))
                    ->toolbarButtons([
                        'bold',
                        'italic',
                        'underline',
                        'strike',
                        'bulletList',
                        'orderedList',
                        'undo',
                        'redo',
                    ])
                    ->required()
                    ->columnSpanFull(),
                RichEditor::make('proposal_content')
                    ->label(__('Conditions'))
                    ->toolbarButtons([
                        'bold',
                        'italic',
                        'underline',
                        'strike',
                        'h2',
                        'h3',
                        'bulletList',
                        'orderedList',
                        'undo',
                        'redo',
                    ])
                    ->required()
                    ->columnSpanFull(),
            ])
            ->action(function (array $data): void {
                /** @var Lead $lead */
                $lead = $this->getRecord();

                $lead->forceFill([
                    'proposal_wedding_planning_service' => $this->normalizeEditorHtml((string) ($data['proposal_wedding_planning_service'] ?? '')),
                    'proposal_content' => $this->normalizeEditorHtml((string) ($data['proposal_content'] ?? '')),
                ])->save();

                Notification::make()->title(__('Proposal configuration saved'))->success()->send();
            });
    }

    public function generatePhaseAction(): Action
    {
        if ($this->usesVisualProposalFlow()) {
            $hasProposal = (bool) $this->getRecord()->proposal_layout;

            return Action::make('generatePhase')->label($hasProposal ? __('Use another template') : __('Create visual proposal'))
                ->visible(fn (): bool => ! $this->getRecord()->proposal_sent_at)
                ->modalHeading($hasProposal ? __('Replace this proposal with another template?') : __('Create your visual proposal'))
                ->modalDescription($hasProposal ? __('This replaces the proposal texts and images. Budget composition amounts will not change.') : __('Choose a template. Amounts and extra services will use this lead’s Budget composition.'))
                ->form([
                    Select::make('template_id')->label(__('Proposal template'))->required()
                        ->options(fn () => $this->localizedProposalOptions())
                        ->helperText(fn () => $this->localizedProposalOptions()->isEmpty() ? __('No proposal templates are available in the couple’s language.') : null),
                ])
                ->action(fn (array $data) => $this->applyVisualProposalTemplate((int) $data['template_id'], false));
        }

        return Action::make('generatePhase')
            ->label($this->getGenerateActionLabel())
            ->icon('heroicon-o-sparkles')
            ->color('primary')
            ->modalHeading(__('Confirm proposal creation'))
            ->modalDescription(__('Confirm the creation of the proposal? The current proposal will be deleted.'))
            ->fillForm(fn (): array => [
                'proposal_template' => $this->proposalTemplate(),
            ])
            ->form([
                Select::make('proposal_template')
                    ->label(__('Template'))
                    ->options([
                        self::PROPOSAL_TEMPLATE_TUSCANY => 'TUSCANY',
                        self::PROPOSAL_TEMPLATE_LAKE_COMO => 'LAKE COMO',
                    ])
                    ->default(self::PROPOSAL_TEMPLATE_TUSCANY)
                    ->required(),
            ])
            ->action(function (array $data): void {
                $this->saveProposalTemplate((string) ($data['proposal_template'] ?? self::PROPOSAL_TEMPLATE_TUSCANY));
                $this->generatePhaseContentFromTemplate();
            });
    }

    public function usesVisualProposalFlow(): bool
    {
        $lead = $this->getRecord();
        if ($lead->proposal_layout) {
            return true;
        }
        foreach (['proposal_content', 'proposal_wedding_planning_service', 'proposal_images_json_config',
            'proposal_sent_at', 'proposal_response_at', 'proposal_response_status', 'proposal_notes_log', 'proposal_template_id'] as $field) {
            if (filled($lead->{$field})) {
                return false;
            }
        }

        return true;
    }

    public function configureProposalImagesAction(): Action
    {
        return Action::make('configureProposalImages')
            ->label(__('Configure images'))
            ->icon('heroicon-o-photo')
            ->color('gray')
            ->modalWidth('7xl')
            ->fillForm(fn (): array => [
                'proposal_images_json_config' => $this->proposalImageConfigurationData(),
            ])
            ->form([
                Placeholder::make('proposal_images_help')
                    ->label(__('Proposal images'))
                    ->content(__('Upload a custom image only where you want to replace the default proposal image. Empty fields keep the default asset. Logo and social block are fixed.'))
                    ->columnSpanFull(),
                ...$this->proposalImageFields(),
            ])
            ->action(function (array $data): void {
                /** @var Lead $lead */
                $lead = $this->getRecord();

                $lead->forceFill([
                    'proposal_images_json_config' => [
                        ...$this->normalizeProposalImageConfig($data['proposal_images_json_config'] ?? []),
                        'template' => $this->proposalTemplate(),
                    ],
                ])->save();

                Notification::make()->title(__('Proposal images saved'))->success()->send();
            });
    }

    protected function generatePhaseContentFromTemplate(): void
    {
        parent::generatePhaseContentFromTemplate();

        /** @var Lead $lead */
        $lead = $this->getRecord();
        $service = $lead->proposal_wedding_planning_service ?: $this->defaultWeddingPlanningService();
        $payload = [];

        if (blank($lead->proposal_wedding_planning_service) && filled($service)) {
            $payload['proposal_wedding_planning_service'] = $service;
        }

        if (filled($lead->proposal_content) && filled($service)) {
            $payload['proposal_content'] = str_replace('WEDDING PLANNING SERVICE', $service, (string) $lead->proposal_content);
        }

        if ($payload !== []) {
            $lead->forceFill($payload)->save();
        }
    }

    protected function proposalConfigurationFormData(): array
    {
        /** @var Lead $lead */
        $lead = $this->getRecord();

        return [
            'proposal_wedding_planning_service' => $this->normalizeEditorHtml(
                $lead->proposal_wedding_planning_service ?: $this->defaultWeddingPlanningService()
            ),
            'proposal_content' => $this->normalizeEditorHtml(
                $lead->proposal_content ?: $this->defaultProposalConditions()
            ),
        ];
    }

    protected function getRawPhaseContentHtml(): string
    {
        return $this->normalizeEditorHtml(parent::getRawPhaseContentHtml());
    }

    protected function normalizeEditorHtml(string $html): string
    {
        return RichEditorHtmlNormalizer::normalizeListItems($html);
    }

    protected function proposalImageFields(): array
    {
        return collect($this->proposalImageSlots())
            ->map(fn (array $slot, string $key): Section => Section::make($slot['label'])
                ->columnSpanFull()
                ->schema([
                    Grid::make([
                        'default' => 1,
                        'md' => 2,
                    ])
                        ->schema([
                            Placeholder::make("preview_{$key}")
                                ->label(__('Current image'))
                                ->content(fn (): HtmlString => new HtmlString($this->proposalImagePreviewHtml($key, $slot))),
                            FileUpload::make("proposal_images_json_config.{$key}")
                                ->label(__('Custom replacement'))
                                ->disk('public')
                                ->directory('leads/proposal-images')
                                ->image()
                                ->maxSize(10240),
                        ]),
                ]))
            ->values()
            ->all();
    }

    protected function proposalImageConfigurationData(): array
    {
        /** @var Lead $lead */
        $lead = $this->getRecord();

        return collect($this->proposalImageSlots())
            ->mapWithKeys(fn (array $slot, string $key): array => [
                $key => $lead->proposal_images_json_config[$key] ?? null,
            ])
            ->all();
    }

    protected function normalizeProposalImageConfig(array $config): array
    {
        return collect($this->proposalImageSlots())
            ->mapWithKeys(fn (array $slot, string $key): array => [
                $key => $this->normalizeProposalImagePath($config[$key] ?? null),
            ])
            ->filter()
            ->all();
    }

    protected function normalizeProposalImagePath(mixed $path): ?string
    {
        if (is_array($path)) {
            $path = collect($path)->filter()->first();
        }

        return filled($path) ? (string) $path : null;
    }

    protected function defaultWeddingPlanningService(): string
    {
        $lead = $this->getRecord();

        return (string) Template::localized($lead->organization_id, 'proposal-wedding-planning-service', $lead->proposalLanguage())->value('content');
    }

    protected function defaultProposalConditions(): string
    {
        $lead = $this->getRecord();

        return (string) Template::localized($lead->organization_id, 'proposal', $lead->proposalLanguage())->value('content');
    }

    protected function proposalImagePreviewHtml(string $key, array $slot): string
    {
        /** @var Lead $lead */
        $lead = $this->getRecord();
        $customPath = $this->normalizeProposalImagePath($lead->proposal_images_json_config[$key] ?? null);
        $profile = CompanyProfile::forRecord($lead);
        $defaultPath = $profile->proposalImages($this->proposalTemplate())[$key] ?? null;
        $hasCustomImage = filled($customPath) && Storage::disk('public')->exists($customPath);
        $url = $hasCustomImage ? Storage::disk('public')->url($customPath) : null;
        if (! $url && ProposalConfiguration::imagePath($defaultPath, $profile->organization)) {
            $url = str_starts_with($defaultPath, 'images/proposal/') ? asset($defaultPath) : Storage::disk('public')->url($defaultPath);
        }
        if (! $url) {
            return __('No default image');
        }

        return sprintf(
            '<div style="display:grid;gap:.5rem;"><img src="%s" alt="%s" style="width:100%%;max-width:260px;aspect-ratio:4/3;object-fit:contain;background:#f8f4ef;border-radius:8px;border:1px solid #e5ded6;"><span style="font-size:12px;color:#7b7167;">%s</span></div>',
            e($url),
            e(__($slot['label'])),
            e($hasCustomImage ? __('Current: custom image') : __('Current: default image'))
        );
    }

    protected function proposalTemplate(): string
    {
        /** @var Lead $lead */
        $lead = $this->getRecord();
        $template = (string) ($lead->proposal_images_json_config['template'] ?? self::PROPOSAL_TEMPLATE_TUSCANY);

        return in_array($template, [self::PROPOSAL_TEMPLATE_TUSCANY, self::PROPOSAL_TEMPLATE_LAKE_COMO], true)
            ? $template
            : self::PROPOSAL_TEMPLATE_TUSCANY;
    }

    protected function saveProposalTemplate(string $template): void
    {
        /** @var Lead $lead */
        $lead = $this->getRecord();
        $template = in_array($template, [self::PROPOSAL_TEMPLATE_TUSCANY, self::PROPOSAL_TEMPLATE_LAKE_COMO], true)
            ? $template
            : self::PROPOSAL_TEMPLATE_TUSCANY;

        $lead->forceFill([
            'proposal_images_json_config' => [
                ...(is_array($lead->proposal_images_json_config) ? $lead->proposal_images_json_config : []),
                'template' => $template,
            ],
        ])->save();
    }

    protected function proposalImageSlots(): array
    {
        return [
            'cover_bride' => ['label' => 'Cover bride image'],
            'cover_venue' => ['label' => 'Cover venue image'],
            'table_cypress' => ['label' => 'Prices page table image'],
            'ceremony_hills' => ['label' => 'Prices page ceremony hills image'],
            'ceremony_view' => ['label' => 'Extra services ceremony view image'],
            'dinner_garden' => ['label' => 'Extra services dinner garden image'],
            'ceremony_altar' => ['label' => 'Extra services ceremony altar image'],
            'table_white' => ['label' => 'Extra services white table image'],
            'table_strip' => ['label' => 'Extra services strip image'],
            'wedding_ceremony' => ['label' => 'Confirmation wedding ceremony image'],
            'olive_ceremony' => ['label' => 'Confirmation olive ceremony image'],
            'table_film' => ['label' => 'Confirmation film table image'],
            'table_rustic' => ['label' => 'Confirmation rustic table image'],
        ];
    }

    protected function getAsideData(): array
    {
        /** @var Lead $lead */
        $lead = $this->getRecord();

        return [
            'template_name' => ProposalTemplate::find($lead->proposal_template_id)?->name ?: 'Custom proposal',
            'status_badges' => [
                ['label' => 'Proposal', 'value' => $lead->proposal_sent_at ? 'Sent' : 'Draft', 'tone' => 'olive'],
                ['label' => 'Client response', 'value' => Lead::PROPOSAL_RESPONSE_OPTIONS[$lead->proposal_response_status] ?? 'Not set', 'tone' => 'gold'],
            ],
            'meta' => [
                ['label' => 'Proposal sent', 'value' => $lead->proposal_sent_at?->format('d/m/Y H:i') ?: 'Not yet sent'],
                ['label' => 'Response saved', 'value' => $lead->proposal_response_at?->format('d/m/Y H:i') ?: 'No response yet'],
            ],
            'notes_log' => collect($lead->proposal_notes_log ?? [])->sortByDesc('created_at')->values()->all(),
        ];
    }

    protected function getExportPdfUrl(): ?string
    {
        return route('admin.leads.proposal.pdf', ['lead' => $this->getRecord()]);
    }

    protected function applyVisualProposalTemplate(int $templateId, bool $preserveDraft): void
    {
        abort_unless(auth()->check() && ! auth()->user()->isCustomer(), 403);
        $lead = $this->getRecord();
        $lead->refresh();
        $lead->materialLanguage()->run(fn () => ProposalConfiguration::apply($lead, ProposalTemplate::findOrFail($templateId), $preserveDraft,
            fn (string $html): string => $this->replaceTemplatePlaceholders($html, $lead)));
        $this->proposalPreviewRevision++;
        Notification::make()->title(__('Visual proposal created'))->success()->send();
    }

    protected function localizedProposalOptions(): \Illuminate\Support\Collection
    {
        $lead = $this->getRecord();

        return ProposalTemplate::where('organization_id', $lead->organization_id)
            ->where('language', $lead->materialLanguage()->value)
            ->where('is_active', true)->orderBy('name')->pluck('name', 'id');
    }

    protected function editableProposalConfiguration(): array
    {
        abort_unless($this->getRecord()->proposal_layout, 403);

        return ProposalConfiguration::forLead($this->getRecord());
    }

    protected function saveProposalElement(string $key, string $value): void
    {
        $lead = $this->getRecord();
        $lead->refresh();
        abort_unless($lead->proposal_layout, 403);
        if ($key === 'planning_service' || $key === 'conditions') {
            $lead->forceFill([$key === 'conditions' ? 'proposal_content' : 'proposal_wedding_planning_service' => $value])->save();
        } else {
            $config = $lead->proposal_layout;
            Arr::set($config, $key, $value);
            $lead->forceFill(['proposal_layout' => $config])->save();
        }
    }
}

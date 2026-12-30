<?php

namespace App\Filament\Resources\LeadResource\Pages;

use App\Filament\Resources\LeadResource;
use App\Filament\Resources\LeadResource\Pages\Concerns\TranslatesLeadBreadcrumb;
use App\Filament\Resources\LeadResource\Pages\Concerns\InteractsWithLeadPhaseContent;
use App\Models\Lead;
use App\Models\Template;
use App\Support\Language;
use App\Support\CompanyProfile;
use App\Support\RichEditorHtmlNormalizer;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

abstract class BaseLeadPhasePage extends Page
{
    use TranslatesLeadBreadcrumb;

    use InteractsWithLeadPhaseContent;
    use InteractsWithRecord;

    protected static string $resource = LeadResource::class;

    protected string $view = 'filament.resources.lead-resource.pages.view-lead-phase';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return sprintf('%s %s', $this->getRecordTitle(), $this->getPhaseTitle());
    }

    public function getPhaseContentHtml(): string
    {
        return $this->renderConfigPlaceholders($this->getRawPhaseContentHtml());
    }

    protected function getRawPhaseContentHtml(): string
    {
        /** @var Lead $lead */
        $lead = $this->getRecord();
        $field = $this->getPhaseContentField();

        return $this->normalizePhaseEditorHtml((string) ($lead->{$field} ?? ''));
    }

    public function getViewData(): array
    {
        return [
            'lead' => $this->getRecord()->loadMissing('signedContractDocument', 'project'),
            'phaseTitle' => $this->getPhaseTitle(),
            'phaseDescription' => $this->getPhaseDescription(),
            'phaseContentHtml' => $this->getPhaseContentHtml(),
            'phaseEmptyCopy' => $this->getPhaseEmptyCopy(),
            'asideData' => $this->getAsideData(),
            'exportPdfUrl' => $this->getExportPdfUrl(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            ...$this->getPhaseHeaderActions(),
        ];
    }

    public function generatePhaseAction(): Action
    {
        $document = Str::lower($this->getPhaseTitle());

        return Action::make('generatePhase')
            ->label($this->getGenerateActionLabel())
            ->icon('heroicon-o-sparkles')
            ->color('primary')
            ->requiresConfirmation()
            ->modalHeading(__('Confirm :document creation', ['document' => $document]))
            ->modalDescription(__('Confirm the creation of the :document? The current :document will be deleted.', ['document' => $document]))
            ->action(fn () => $this->generatePhaseContentFromTemplate());
    }

    public function editContentAction(): Action
    {
        return Action::make('editContent')
            ->label(__('Edit content'))
            ->icon('heroicon-o-pencil-square')
            ->color('gray')
            ->fillForm(fn (): array => [
                'phaseContentDraft' => $this->getRawPhaseContentHtml(),
            ])
            ->form([
                RichEditor::make('phaseContentDraft')
                    ->label(__('HTML content'))
                    ->toolbarButtons([
                        'bold',
                        'italic',
                        'underline',
                        'strike',
                        'h2',
                        'h3',
                        'bulletList',
                        'orderedList',
                        'blockquote',
                        'link',
                        'undo',
                        'redo',
                    ])
                    ->required()
                    ->columnSpanFull(),
            ])
            ->action(function (array $data): void {
                $this->phaseContentDraft = (string) ($data['phaseContentDraft'] ?? '');
                $this->savePhaseContent();
            });
    }

    protected function generatePhaseContentFromTemplate(): void
    {
        /** @var Lead $lead */
        $lead = $this->getRecord()->loadMissing('project');
        $phase = $this->getTemplateSlug();
        $language = $lead->materialLanguage();
        if ($lead->{"{$phase}_sent_at"} || ($phase === 'contract' && $lead->contract_received_at)) {
            Notification::make()->title(__('This document has already been sent or received.'))->warning()->send();

            return;
        }

        $template = Template::localized($lead->organization_id, $phase, $language)->first();

        if (! $template) {
            Notification::make()
                ->title(__('Template not found'))
                ->body(__('The :language template for :document is missing.', ['language' => $language->value, 'document' => Str::lower($this->getPhaseTitle())]))
                ->danger()
                ->send();

            return;
        }

        $content = $language->run(fn () => $this->replaceTemplatePlaceholders((string) ($template->content ?? ''), $lead));

        $lead->forceFill([
            $this->getPhaseContentField() => trim($content) !== '' ? $this->normalizePhaseEditorHtml($content) : null,
            "{$phase}_language" => $language->value,
        ])->save();

        Notification::make()
            ->title(__(':document generated', ['document' => $this->getPhaseTitle()]))
            ->success()
            ->send();
    }

    protected function getGenerateActionLabel(): string
    {
        return __('Generate :document', ['document' => Str::lower($this->getPhaseTitle())]);
    }

    protected function getTemplateSlug(): string
    {
        return Str::of($this->getPhaseContentField())->before('_content')->value();
    }

    protected function replaceTemplatePlaceholders(string $content, Lead $lead): string
    {
        $project = $lead->project;
        $venueName = $lead->venueDisplayName();
        $venueLocality = $lead->venueDisplayLocality();

        $mainContactName = trim(collect([$lead->first_name, $lead->last_name])->filter()->implode(' '));
        $secondaryContactName = trim(collect([$lead->secondary_first_name, $lead->secondary_last_name])->filter()->implode(' '));

        $values = [
            'couple_name' => $lead->couple_name ?: trim(collect([$mainContactName, $secondaryContactName])->filter()->implode(' & ')),
            'first_name' => $lead->first_name,
            'last_name' => $lead->last_name,
            'email' => $lead->email,
            'phone' => $lead->phone,
            'nationality' => $lead->nationality,
            'city' => $lead->city,
            'country' => $lead->country,
            'secondary_first_name' => $lead->secondary_first_name,
            'secondary_last_name' => $lead->secondary_last_name,
            'secondary_email' => $lead->secondary_email,
            'secondary_phone' => $lead->secondary_phone,
            'secondary_nationality' => $lead->secondary_nationality,
            'estimated_guest_count' => $lead->estimated_guest_count,
            'wedding_period' => $lead->wedding_period,
            'wedding_date' => $this->formatWeddingDate($lead->wedding_date, $lead->wedding_period),
            'desired_region' => $lead->desired_region,
            'ceremony_type' => $lead->ceremony_type,
            'ceremony_details' => $lead->ceremony_details,
            'location_request_type' => $lead->location_request_type,
            'venue' => $venueName,
            'ceremony_location' => $lead->ceremony_location,
            'estimated_timings' => $lead->estimated_timings,
            'additional_events' => $lead->additional_events,
            'budget_amount' => $this->formatMoney($lead->budget_amount),
            'style_description' => $lead->style_description,
            'proposal_sent_at' => $this->formatDateTime($lead->proposal_sent_at),
            'contract_sent_at' => $this->formatDateTime($lead->contract_sent_at) ?: Language::current()->date(now(), 'F jS Y'),
            'contract_received_at' => $this->formatDateTime($lead->contract_received_at),
            'internal_notes' => $lead->internal_notes,
            'name' => $project?->name,
            'project_first_name' => $project?->first_name,
            'project_last_name' => $project?->last_name,
            'project_email' => $project?->email,
            'project_phone' => $project?->phone,
            'project_nationality' => $project?->nationality,
            'project_city' => $project?->city,
            'project_country' => $project?->country,
            'project_secondary_first_name' => $project?->secondary_first_name,
            'project_secondary_last_name' => $project?->secondary_last_name,
            'project_secondary_email' => $project?->secondary_email,
            'project_secondary_phone' => $project?->secondary_phone,
            'project_secondary_nationality' => $project?->secondary_nationality,
            'partner_one_name' => $mainContactName,
            'partner_two_name' => $secondaryContactName,
            'reference_email' => $lead->email,
            'primary_phone' => $lead->phone,
            'address' => $lead->address,
            'private_notes' => $lead->internal_notes,
            'region' => $lead->desired_region,
            'locality' => $venueLocality ?: $lead->desired_region,
            'event_start_date' => $this->formatWeddingDate($lead->wedding_date, $lead->wedding_period),
            'event_end_date' => null,
            'final_guest_count' => null,
            'status' => $project?->status,
            'reception_location' => $venueName,
            'proposal_valid_until' => Language::current()->date(now()->addDays(30), 'F jS Y'),
            'contract_total_fee' => null,
            'contract_first_deposit' => null,
            'contract_second_deposit_due_at' => null,
            'contract_second_deposit' => null,
            'contract_balance_due_at' => null,
            'contract_balance' => null,
            'force_majeure_credit_until' => null,
        ];

        $profile = CompanyProfile::forRecord($lead);

        return preg_replace_callback('/{{\s*([a-zA-Z0-9_-]+)\s*}}/', function (array $matches) use ($values, $profile): string {
            $key = $matches[1];
            $value = $values[$key] ?? null;

            if ($value === null || $value === '') {
                // Keep legal details on the saved draft even if company settings change later.
                $isCompanyText = in_array($key, ['company-display-name', 'company-legal-name', 'company-address',
                    'company-vat-number', 'company-phone', 'company-email', 'company-representative'], true);

                return $isCompanyText ? ($profile->renderPlaceholder($key) ?? $matches[0]) : $matches[0];
            }

            return (string) $value;
        }, $content) ?? $content;
    }

    protected function formatDate(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }

        return Language::current()->date(Carbon::parse($value), 'F jS Y');
    }

    protected function formatWeddingDate(mixed $value, ?string $fallback = null): ?string
    {
        if (! $value) {
            return $fallback;
        }

        $date = (string) $value;

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $date;
        }

        return Language::current()->date(Carbon::createFromFormat('Y-m-d', $date), 'M d, Y');
    }

    protected function renderConfigPlaceholders(string $content): string
    {
        $profile = CompanyProfile::forRecord($this->getRecord());

        return preg_replace_callback('/{{\s*([a-zA-Z0-9_-]+)\s*}}/',
            fn (array $matches): string => $profile->renderPlaceholder($matches[1]) ?? $matches[0],
            $content) ?? $content;
    }

    protected function formatDateTime(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }

        return $this->formatDate($value);
    }

    protected function formatMoney(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Language::current() === Language::Italian
            ? Language::Italian->money((float) $value)
            : number_format((float) $value, 2, '.', ',').' euros';
    }

    protected function normalizePhaseEditorHtml(string $html): string
    {
        return RichEditorHtmlNormalizer::normalizeListItems($html);
    }

    abstract protected function getPhaseTitle(): string;

    abstract protected function getPhaseDescription(): string;

    abstract protected function getPhaseEmptyCopy(): string;

    protected function getPhaseHeaderActions(): array
    {
        return [];
    }

    protected function getAsideData(): array
    {
        return [];
    }

    protected function getExportPdfUrl(): ?string
    {
        return null;
    }
}

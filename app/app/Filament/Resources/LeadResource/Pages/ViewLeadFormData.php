<?php

namespace App\Filament\Resources\LeadResource\Pages;

use App\Filament\Resources\LeadResource;
use App\Filament\Resources\LeadResource\Pages\Concerns\TranslatesLeadBreadcrumb;
use App\Models\Lead;
use App\Models\Template;
use App\Notifications\LeadQuestionnaireRequestNotification;
use App\Support\LeadQuestionnaire;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Throwable;

class ViewLeadFormData extends Page
{
    use TranslatesLeadBreadcrumb;

    use InteractsWithRecord;

    protected static string $resource = LeadResource::class;

    protected string $view = 'filament.resources.lead-resource.pages.view-lead-form-data';

    protected static ?string $breadcrumb = 'Questionnaire';

    protected Width|string|null $maxContentWidth = Width::SevenExtraLarge;

    public function mount(int | string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return __(':name Questionnaire', ['name' => $this->getRecordTitle()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sendFormByMail')
                ->label(__('Send Form by mail'))
                ->icon('heroicon-o-envelope')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading(__('Send questionnaire by email?'))
                ->modalDescription(fn (): string => __('The questionnaire link will be sent to :recipients.', [
                    'recipients' => $this->formatEmailRecipients($this->emailRecipients($this->getRecord())),
                ]))
                ->action(function (): void {
                    $this->sendFormByMail();
                }),
            Action::make('openPublicForm')
                ->label(__('Open public form'))
                ->visible(fn (): bool => auth()->user()?->canViewAmounts() ?? true)
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->url(fn (): string => $this->getRecord()->public_form_url, shouldOpenInNewTab: true),
            Action::make('markAsSent')
                ->label(fn (): string => __($this->getRecord()->form_sent_at ? __('Marked as sent') : __('Mark as sent')))
                ->icon(fn (): string => $this->getRecord()->form_sent_at ? 'heroicon-o-check-circle' : 'heroicon-o-paper-airplane')
                ->color(fn (): string => $this->getRecord()->form_sent_at ? 'success' : 'gray')
                ->disabled(fn (): bool => filled($this->getRecord()->form_sent_at))
                ->action(function (): void {
                    $lead = $this->getRecord();

                    $lead->forceFill([
                        'form_sent_at' => now(),
                    ])->save();

                    $this->record = $lead->refresh();

                    Notification::make()
                        ->title(__('Questionnaire marked as sent'))
                        ->success()
                        ->send();
                }),
            Action::make('regenerateLink')
                ->label(__('Regenerate link'))
                ->icon('heroicon-o-arrow-path')
                ->requiresConfirmation()
                ->action(function (): void {
                    $this->getRecord()->forceFill([
                        'public_form_hash' => Str::lower(Str::random(32)),
                    ])->save();
                }),
        ];
    }

    public function sendFormByMail(): void
    {
        /** @var Lead $lead */
        $lead = $this->getRecord();
        $recipients = $this->emailRecipients($lead);

        if ($recipients === []) {
            Notification::make()
                ->title(__('Client email missing'))
                ->body(__('Add an email address to this lead before sending the questionnaire.'))
                ->danger()
                ->send();

            return;
        }

        if (! Template::localized($lead->organization_id, 'mail-lead-questionnaire', $lead->materialLanguage(), fallback: true)->exists()) {
            Notification::make()
                ->title(__('Questionnaire email template missing'))
                ->body(__('Missing template slug: mail-lead-questionnaire.'))
                ->danger()
                ->send();

            return;
        }

        try {
            NotificationFacade::route('mail', $recipients)
                ->notify(new LeadQuestionnaireRequestNotification($lead));

            $lead->forceFill([
                'form_sent_at' => now(),
            ])->save();

            $this->record = $lead->refresh();

            Notification::make()
                ->title(__('Questionnaire sent'))
                ->body(__('The questionnaire email was sent to :recipients.', ['recipients' => $this->formatEmailRecipients($recipients)]))
                ->success()
                ->send();
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->title(__('Questionnaire could not be sent'))
                ->body(__('Check the mail configuration and questionnaire email template, then try again.'))
                ->danger()
                ->send();
        }
    }

    public function getQuestionMap(): array
    {
        return LeadQuestionnaire::byKey();
    }

    protected function emailRecipients(Lead $lead): array
    {
        if (blank($lead->email)) {
            return [];
        }

        return collect([
            $lead->email,
            $lead->secondary_email,
        ])
            ->map(fn (mixed $email): ?string => is_string($email) ? trim($email) : null)
            ->filter(fn (?string $email): bool => filled($email))
            ->unique(fn (string $email): string => mb_strtolower($email))
            ->values()
            ->all();
    }

    protected function formatEmailRecipients(array $recipients): string
    {
        if ($recipients === []) {
            return __('the client email');
        }

        if (count($recipients) === 1) {
            return $recipients[0];
        }

        $lastRecipient = array_pop($recipients);

        return __(':first and :last', ['first' => implode(', ', $recipients), 'last' => $lastRecipient]);
    }

    public function getSections(): array
    {
        return [
            [
                'title' => 'Couple profile',
                'description' => 'Identity, background and what defines them as a couple.',
                'keys' => [
                    'names',
                    'nationality',
                    'about_yourselves',
                    'important_as_couple',
                    'describe_yourselves',
                ],
            ],
            [
                'title' => 'Wedding vision',
                'description' => 'Date, destination, ceremony, atmosphere and venue direction.',
                'keys' => [
                    'wedding_period',
                    'estimated_guest_count',
                    'desired_region',
                    'ceremony_type',
                    'wedding_vision',
                    'pinterest_board',
                    'visual_inspirations',
                    'venue_types',
                    'booking_plan',
                    'wedding_end_time',
                    'table_setup',
                    'flower_palette',
                ],
            ],
            [
                'title' => 'Guests and experience',
                'description' => 'Accommodation, side events and operational expectations.',
                'keys' => [
                    'guest_accommodation_payment',
                    'additional_events',
                    'can_travel_before_wedding',
                    'planner_expectations',
                    'already_hired_suppliers',
                    'additional_notes',
                ],
            ],
            [
                'title' => 'Budget and priorities',
                'description' => 'Spending expectations and the services they value most.',
                'keys' => [
                    'wedding_budget',
                    'side_events_budget',
                    'priority_services',
                    'videographer_interest',
                ],
            ],
            [
                'title' => 'Marketing and source',
                'description' => 'Visibility permissions and where the lead came from.',
                'keys' => [
                    'social_media_consent',
                    'discovery_source',
                ],
            ],
        ];
    }

    public function getQuestionsForSection(array $section): Collection
    {
        $questionMap = $this->getQuestionMap();

        return collect($section['keys'])
            ->reject(fn (string $key): bool => auth()->user()?->canViewAmounts() === false
                && in_array($key, ['wedding_budget', 'side_events_budget'], true))
            ->map(fn (string $key): ?array => isset($questionMap[$key]) ? ['key' => $key, ...$questionMap[$key]] : null)
            ->filter();
    }

    public function hasAnswer(mixed $value): bool
    {
        if (is_array($value)) {
            return count(array_filter(Arr::flatten($value), fn (mixed $item): bool => filled($item))) > 0;
        }

        return filled($value);
    }

    public function getAnsweredCount(): int
    {
        return collect($this->getRecord()->form_payload ?? [])
            ->filter(fn (mixed $value): bool => $this->hasAnswer($value))
            ->count();
    }

    public function getFormattedAnswer(mixed $value, ?array $question = null): HtmlString
    {
        if (blank($value)) {
            return new HtmlString('<div class="lead-form-data-answer-empty"><span class="lead-form-data-answer-empty-text">'.e(__('No answer yet')).'</span></div>');
        }

        if (is_array($value) && ($question['type'] ?? null) === 'images') {
            $images = collect(Arr::flatten($value))
                ->filter(fn (mixed $path): bool => is_string($path) && filled($path))
                ->map(function (string $path): string {
                    $url = e(Storage::disk('public')->url($path));

                    return sprintf(
                        '<a class="lead-form-data-image-link" href="%s" target="_blank" rel="noopener noreferrer"><img src="%s" alt="%s"></a>',
                        $url,
                        $url,
                        e(__('Visual inspiration')),
                    );
                })
                ->implode('');

            return new HtmlString('<div class="lead-form-data-answer"><div class="lead-form-data-image-grid">'.$images.'</div></div>');
        }

        if (is_array($value)) {
            $items = collect(Arr::flatten($value))
                ->filter(fn (mixed $item): bool => filled($item))
                ->map(fn (mixed $item): string => sprintf(
                    '<span class="lead-form-data-tag">%s</span>',
                    e((string) $item),
                ))
                ->implode(' ');

            return new HtmlString('<div class="lead-form-data-answer"><div class="lead-form-data-tags">' . $items . '</div></div>');
        }

        return new HtmlString('<div class="lead-form-data-answer"><div class="lead-form-data-answer-text">' . e((string) $value) . '</div></div>');
    }
}

<?php

namespace App\Filament\Resources\ProjectResource\Pages;

use App\Filament\Resources\ProjectResource;
use App\Filament\Resources\ProjectResource\Pages\Concerns\InteractsWithProjectDateEditor;
use App\Models\Guest;
use App\Models\Template;
use App\Notifications\GuestRsvpInvitationNotification;
use App\Support\RichEditorHtmlNormalizer;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification as MailNotification;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Options as XlsxReaderOptions;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ViewProjectGuests extends Page implements HasForms
{
    use InteractsWithForms;
    use InteractsWithProjectDateEditor;
    use InteractsWithRecord;
    use WithFileUploads;

    protected static string $resource = ProjectResource::class;

    protected string $view = 'filament.resources.project-resource.pages.view-project-guests';

    protected static ?string $breadcrumb = 'Guests';

    protected Width|string|null $maxContentWidth = Width::Full;

    protected const STATUS_FIELDS = [
        'invite_sent',
        'ceremony',
        'reception',
        'out_of_town',
        'gift_received',
        'thank_you_sent',
    ];

    public bool $showGuestEditor = false;

    public bool $showImportPanel = false;

    public bool $showRsvpMailEditor = false;

    public ?int $editingGuestId = null;

    public ?int $confirmDeleteGuestId = null;

    public ?int $confirmCancelParticipationGuestId = null;

    public array $guestForm = [];

    public array $guestContactForms = [];

    public array $rsvpMailForm = [
        'subject' => '',
        'body_html' => '',
    ];

    public array $importOptions = [
        'replace_existing' => false,
    ];

    public ?TemporaryUploadedFile $guestImportFile = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->resetGuestForm();
        $this->fillRsvpMailForm();
    }

    protected function getForms(): array
    {
        return [
            'rsvpInvitationMailForm',
        ];
    }

    public function rsvpInvitationMailForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('rsvpMailForm')
            ->components([
                TextInput::make('subject')
                    ->label(__('Subject'))
                    ->required()
                    ->maxLength(255),
                RichEditor::make('body_html')
                    ->label(__('Email content'))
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
                    ->afterStateHydrated(function (RichEditor $component, mixed $state): void {
                        $component->state($this->normalizeMailHtml($state));
                    })
                    ->dehydrateStateUsing(fn (mixed $state): string => $this->normalizeMailHtml($state))
                    ->columnSpanFull(),
            ]);
    }

    public function getTitle(): string|Htmlable
    {
        return (string) $this->getRecordTitle();
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    public function getGuests(): Collection
    {
        $guests = $this->getRecord()
            ->loadMissing('guests')
            ->guests
            ->sortBy([
                ['guest_list', 'asc'],
                ['group_name', 'asc'],
                ['primary_last_name', 'asc'],
                ['primary_first_name', 'asc'],
                ['rsvp_number', 'asc'],
            ])
            ->values();

        $this->syncGuestContactForms($guests);

        return $guests;
    }

    public function getGuestSummary(): array
    {
        $guests = $this->getGuests();

        return [
            'parties' => $guests->count(),
            'people' => $guests->sum(fn (Guest $guest): int => $guest->partySize()),
            'invited' => $guests->where('invite_sent', 1)->count(),
            'groups' => $guests->pluck('group_name')->filter()->unique()->count(),
        ];
    }

    public function startCreateGuest(): void
    {
        $this->editingGuestId = null;
        $this->resetGuestForm();
        $this->guestForm['rsvp_number'] = $this->nextRsvpNumber();
        $this->showGuestEditor = true;
    }

    public function editGuest(int $guestId): void
    {
        $guest = $this->findGuest($guestId);
        $this->editingGuestId = $guest->id;
        $this->showGuestEditor = true;
        $this->guestForm = [
            'rsvp_number' => $guest->rsvp_number,
            'guest_list' => $guest->guest_list ?? '',
            'group_name' => $guest->group_name ?? '',
            'primary_title' => $guest->primary_title ?? '',
            'primary_first_name' => $guest->primary_first_name ?? '',
            'primary_last_name' => $guest->primary_last_name ?? '',
            'primary_suffix' => $guest->primary_suffix ?? '',
            'primary_role' => $guest->primary_role ?? '',
            'primary_gender' => $guest->primary_gender ?? '',
            'partner_title' => $guest->partner_title ?? '',
            'partner_first_name' => $guest->partner_first_name ?? '',
            'partner_last_name' => $guest->partner_last_name ?? '',
            'partner_suffix' => $guest->partner_suffix ?? '',
            'partner_role' => $guest->partner_role ?? '',
            'partner_gender' => $guest->partner_gender ?? '',
            'unspecified_plus_one' => (bool) $guest->unspecified_plus_one,
            'additional_guests' => $guest->normalizedAdditionalGuests()->all(),
            'formal_addressing' => $guest->formal_addressing ?? '',
            'address_line_1' => $guest->address_line_1 ?? '',
            'address_line_2' => $guest->address_line_2 ?? '',
            'city' => $guest->city ?? '',
            'state' => $guest->state ?? '',
            'postal_code' => $guest->postal_code ?? '',
            'country' => $guest->country ?? '',
            'phone' => $guest->phone ?? '',
            'email' => $guest->email ?? '',
            'invite_sent' => (int) $guest->invite_sent === 1,
            'ceremony' => (int) $guest->ceremony === 1,
            'reception' => (int) $guest->reception === 1,
            'out_of_town' => (int) $guest->out_of_town === 1,
            'gift_received' => (int) $guest->gift_received === 1,
            'thank_you_sent' => (int) $guest->thank_you_sent === 1,
            'notes' => $guest->notes ?? '',
        ];
    }

    public function closeGuestEditor(): void
    {
        $this->showGuestEditor = false;
        $this->editingGuestId = null;
        $this->resetGuestForm();
    }

    public function toggleRsvpSubmissionsLocked(): void
    {
        if (auth()->user()?->isCustomer()) {
            abort(403);
        }

        $record = $this->getRecord();
        $record->forceFill([
            'rsvp_submissions_locked' => ! (bool) $record->rsvp_submissions_locked,
        ])->save();

        $this->record = $record->refresh();

        Notification::make()
            ->title($record->rsvp_submissions_locked ? __('RSVP submissions locked') : __('RSVP submissions reopened'))
            ->success()
            ->send();
    }

    public function saveRsvpInvitationMail(): void
    {
        $this->persistRsvpInvitationMail();

        Notification::make()
            ->title(__('RSVP email saved'))
            ->success()
            ->send();
    }

    public function resetRsvpInvitationMailToDefault(): void
    {
        $this->rsvpMailForm = $this->defaultRsvpInvitationMailForm();
        $this->rsvpInvitationMailForm->fill($this->rsvpMailForm);

        Notification::make()
            ->title(__('Default RSVP email restored'))
            ->success()
            ->send();
    }

    public function toggleRsvpMailEditor(): void
    {
        $this->showRsvpMailEditor = ! $this->showRsvpMailEditor;
    }

    public function sendGuestRsvpInvitation(int $guestId): void
    {
        $this->persistRsvpInvitationMail();

        $guest = $this->findGuest($guestId);

        if (! $this->guestHasValidEmail($guest)) {
            Notification::make()
                ->title(__('Guest has no valid email'))
                ->danger()
                ->send();

            return;
        }

        try {
            MailNotification::route('mail', $guest->email)
                ->notify(new GuestRsvpInvitationNotification($this->getRecord(), $guest));

            $guest->forceFill([
                'invite_sent' => 1,
                'rsvp_invitation_scheduled_at' => null,
                'rsvp_invitation_sent_at' => now(),
            ])->save();
            $this->getRecord()->unsetRelation('guests');

            Notification::make()
                ->title(__('RSVP email sent'))
                ->success()
                ->send();
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->title(__('RSVP email could not be sent'))
                ->body(__('Check the notify mail configuration and try again.'))
                ->danger()
                ->send();
        }
    }

    public function sendAllGuestRsvpInvitations(): void
    {
        $this->persistRsvpInvitationMail();

        $scheduled = 0;
        $skipped = 0;

        foreach ($this->getRecord()->guests()->orderBy('rsvp_number')->orderBy('id')->get() as $guest) {
            if (! $this->guestHasValidEmail($guest)) {
                $skipped++;

                continue;
            }

            $guest->forceFill([
                'rsvp_invitation_scheduled_at' => now(),
                'rsvp_invitation_sent_at' => null,
            ])->save();

            $scheduled++;
        }

        $this->getRecord()->unsetRelation('guests');

        Notification::make()
            ->title(__('RSVP emails queued: :count', ['count' => $scheduled]))
            ->body(__('Skipped: :count. The scheduler sends up to 10 emails per minute.', ['count' => $skipped]))
            ->success()
            ->send();
    }

    public function addAdditionalGuest(): void
    {
        $this->guestForm['additional_guests'][] = [
            'first_name' => '',
            'last_name' => '',
            'role' => '',
            'type' => 'Child',
            'age' => '',
            'gender' => '',
        ];
    }

    public function removeAdditionalGuest(int $index): void
    {
        unset($this->guestForm['additional_guests'][$index]);
        $this->guestForm['additional_guests'] = array_values($this->guestForm['additional_guests'] ?? []);
    }

    public function saveGuest(): void
    {
        $data = validator($this->guestForm, [
            'rsvp_number' => ['nullable', 'integer', 'min:1'],
            'guest_list' => ['nullable', 'string', 'max:255'],
            'group_name' => ['nullable', 'string', 'max:255'],
            'primary_title' => ['nullable', 'string', 'max:50'],
            'primary_first_name' => ['required', 'string', 'max:255'],
            'primary_last_name' => ['nullable', 'string', 'max:255'],
            'primary_suffix' => ['nullable', 'string', 'max:50'],
            'primary_role' => ['nullable', 'string', 'max:255'],
            'primary_gender' => ['nullable', 'string', 'max:20'],
            'partner_title' => ['nullable', 'string', 'max:50'],
            'partner_first_name' => ['nullable', 'string', 'max:255'],
            'partner_last_name' => ['nullable', 'string', 'max:255'],
            'partner_suffix' => ['nullable', 'string', 'max:50'],
            'partner_role' => ['nullable', 'string', 'max:255'],
            'partner_gender' => ['nullable', 'string', 'max:20'],
            'unspecified_plus_one' => ['boolean'],
            'additional_guests' => ['array'],
            'additional_guests.*.first_name' => ['nullable', 'string', 'max:255'],
            'additional_guests.*.last_name' => ['nullable', 'string', 'max:255'],
            'additional_guests.*.role' => ['nullable', 'string', 'max:255'],
            'additional_guests.*.type' => ['nullable', 'string', 'max:50'],
            'additional_guests.*.age' => ['nullable', 'integer', 'min:0', 'max:18'],
            'additional_guests.*.high_chair' => ['nullable', 'boolean'],
            'additional_guests.*.gender' => ['nullable', 'string', 'max:20'],
            'formal_addressing' => ['nullable', 'string', 'max:255'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:50'],
            'country' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'invite_sent' => ['boolean'],
            'ceremony' => ['boolean'],
            'reception' => ['boolean'],
            'out_of_town' => ['boolean'],
            'gift_received' => ['boolean'],
            'thank_you_sent' => ['boolean'],
            'notes' => ['nullable', 'string'],
        ])->validate();

        $payload = $this->normalizeGuestPayload($data);
        $wasEditing = (bool) $this->editingGuestId;

        if ($wasEditing) {
            $this->findGuest($this->editingGuestId)->update($payload);
        } else {
            $this->getRecord()->guests()->create($payload);
        }

        $this->getRecord()->unsetRelation('guests');
        $this->closeGuestEditor();

        Notification::make()
            ->title($wasEditing ? __('Guest updated') : __('Guest created'))
            ->success()
            ->send();
    }

    public function openImportPanel(): void
    {
        $this->showImportPanel = true;
    }

    public function closeImportPanel(): void
    {
        $this->showImportPanel = false;
        $this->guestImportFile = null;
        $this->importOptions = ['replace_existing' => false];
    }

    public function downloadGuestTemplate(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues([
                'Last Name',
                'First Name',
                'Title',
                'Suffix',
                'Street Address',
                'Address Line 2',
                'City',
                'State',
                'Zip',
                'Country',
                'Phone',
                'Email',
                'Group',
                'Guest List',
                'Child',
            ]));
            $writer->addRow(Row::fromValues(['Smith', 'John', 'Mr.', '', '2111 12th Avenue', '', 'San Diego', 'CA', '92006', 'USA', '760-933-0222', 'john@example.com', 'Family', 'A List', 'NO']));
            $writer->addRow(Row::fromValues(['Smith', 'Jane', 'Mrs.', '', '', '', '', '', '', '', '', '', '', '', 'NO']));
            $writer->addRow(Row::fromValues(['Smith', 'Leslie-Anne', '', '', '', '', '', '', '', '', '', '', '', '', 'NO']));
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(['Doe', 'Richard', 'Mr.', '', '8776 Dutton Drive', '', 'San Clemente', 'CA', '92066', 'USA', '760-988-3332', 'richard@example.com', 'Friends', 'A List', 'NO']));
            $writer->addRow(Row::fromValues(['Doe', 'Cindy', 'Mrs.', '', '', '', '', '', '', '', '', '', '', '', 'NO']));
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(['Brown', 'Michael', 'Mr.', '', '54 Garden Street', '', 'Boston', 'MA', '02108', 'USA', '617-555-0142', 'michael@example.com', 'Family', 'A List', 'NO']));
            $writer->addRow(Row::fromValues(['Brown', 'Emily', 'Mrs.', '', '', '', '', '', '', '', '', '', '', '', 'NO']));
            $writer->addRow(Row::fromValues(['Brown', 'Sophie', '', '', '', '', '', '', '', '', '', '', '', '', 'YES']));
            $writer->close();
        }, 'guests-template-by-individual.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function exportRsvpResponses(): StreamedResponse
    {
        $project = $this->getRecord();
        $fields = $project->rsvpConfigurationFields();
        $filename = sprintf('%s-rsvp-responses.xlsx', str($project->name)->slug()->value() ?: 'rsvp');

        return response()->streamDownload(function () use ($project, $fields): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues(array_merge([
                'RSVP #',
                'Guest names',
                'Completed at',
                'Ceremony',
                'Reception',
                'Email',
                'Phone',
                'Address',
            ], collect($fields)->pluck('label')->all())));

            foreach ($project->guests()->orderBy('rsvp_number')->get() as $guest) {
                $response = $guest->rsvp_response ?? [];
                $writer->addRow(Row::fromValues(array_merge([
                    $guest->rsvp_number,
                    $guest->displayName(),
                    $guest->rsvp_completed_at?->format('Y-m-d H:i'),
                    $this->formatStatus((int) $guest->ceremony),
                    $this->formatStatus((int) $guest->reception),
                    $guest->email,
                    $guest->phone,
                    collect([$guest->address_line_1, $guest->address_line_2, $guest->city, $guest->state, $guest->postal_code, $guest->country])->filter()->implode(', '),
                ], collect($fields)->map(function (array $field) use ($response): string {
                    $value = $response[$field['key']] ?? '';

                    if (($field['response_scope'] ?? 'aggregate') === 'per_guest' && is_array($value)) {
                        return collect($value)
                            ->map(function ($entry): string {
                                if (! is_array($entry)) {
                                    return (string) $entry;
                                }

                                $entryValue = $entry['value'] ?? '';

                                if (is_bool($entryValue)) {
                                    $entryValue = $entryValue ? 'Yes' : 'No';
                                }

                                return trim((string) ($entry['label'] ?? 'Guest')).': '.(string) $entryValue;
                            })
                            ->filter(fn (string $entry): bool => trim($entry) !== ':')
                            ->implode(' | ');
                    }

                    return is_bool($value) ? ($value ? 'Yes' : 'No') : (string) $value;
                })->all())));
            }

            $writer->close();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importGuests(): void
    {
        $data = validator(
            [
                'file' => $this->guestImportFile,
                'replace_existing' => $this->importOptions['replace_existing'] ?? false,
            ],
            [
                'file' => ['required', 'file', 'mimes:xlsx'],
                'replace_existing' => ['boolean'],
            ]
        )->validate();

        if ($data['replace_existing']) {
            $this->getRecord()->guests()->delete();
        }

        $created = 0;
        $parties = $this->readGuestPartiesFromSpreadsheet($this->guestImportFile->getRealPath());

        foreach ($parties as $party) {
            $this->getRecord()->guests()->create($this->normalizeImportedParty($party));
            $created++;
        }

        $this->getRecord()->unsetRelation('guests');
        $this->closeImportPanel();

        Notification::make()
            ->title(trans_choice(':count guest parties imported', $created))
            ->success()
            ->send();
    }

    public function promptDeleteGuest(int $guestId): void
    {
        $this->confirmDeleteGuestId = $this->findGuest($guestId)->id;
    }

    public function cancelDeleteGuest(): void
    {
        $this->confirmDeleteGuestId = null;
    }

    public function promptCancelParticipation(int $guestId): void
    {
        $guest = $this->findGuest($guestId);

        if (! $guest->rsvp_completed_at || ! $guest->presence_confirmed) {
            return;
        }

        $this->confirmCancelParticipationGuestId = $guest->id;
    }

    public function cancelCancelParticipation(): void
    {
        $this->confirmCancelParticipationGuestId = null;
    }

    public function confirmCancelParticipation(): void
    {
        if (! $this->confirmCancelParticipationGuestId) {
            return;
        }

        $this->findGuest($this->confirmCancelParticipationGuestId)
            ->forceFill([
                'presence_confirmed' => false,
                'rsvp_response' => [],
                'rsvp_completed_at' => now(),
            ])
            ->save();

        $this->confirmCancelParticipationGuestId = null;
        $this->getRecord()->unsetRelation('guests');

        Notification::make()
            ->title(__('Participation cancelled'))
            ->success()
            ->send();
    }

    public function confirmDeleteGuest(): void
    {
        if (! $this->confirmDeleteGuestId) {
            return;
        }

        $this->findGuest($this->confirmDeleteGuestId)->delete();

        $this->confirmDeleteGuestId = null;
        $this->getRecord()->unsetRelation('guests');

        Notification::make()
            ->title(__('Guest deleted'))
            ->success()
            ->send();
    }

    public function toggleGuestStatus(int $guestId, string $field): void
    {
        if (! in_array($field, self::STATUS_FIELDS, true)) {
            return;
        }

        $guest = $this->findGuest($guestId);
        $currentValue = (int) $guest->{$field};
        $nextValue = match ($currentValue) {
            0 => 1,
            1 => -1,
            default => 0,
        };

        $guest->forceFill([$field => $nextValue])->save();
        $this->getRecord()->unsetRelation('guests');
    }

    public function saveGuestContact(int $guestId, string $field, mixed $inputValue = '__wm_missing__'): void
    {
        if (! in_array($field, ['phone', 'email'], true)) {
            return;
        }

        $guest = $this->findGuest($guestId);
        $value = $this->nullableString($inputValue === '__wm_missing__' ? ($this->guestContactForms[$guestId][$field] ?? null) : $inputValue);

        $validator = validator(
            [$field => $value],
            [$field => $field === 'email' ? ['nullable', 'email', 'max:255'] : ['nullable', 'string', 'max:255']],
        );

        if ($validator->fails()) {
            Notification::make()
                ->title($field === 'email' ? __('Enter a valid email') : __('Enter a valid phone'))
                ->danger()
                ->send();

            return;
        }

        if ($guest->{$field} === $value) {
            return;
        }

        $guest->forceFill([$field => $value])->save();
        $this->getRecord()->unsetRelation('guests');
        $this->guestContactForms[$guestId][$field] = $value ?? '';

        Notification::make()
            ->title($field === 'email' ? __('Guest email updated') : __('Guest phone updated'))
            ->success()
            ->send();
    }

    protected function findGuest(int $guestId): Guest
    {
        /** @var Guest $guest */
        $guest = $this->getRecord()->guests()->findOrFail($guestId);

        return $guest;
    }

    protected function syncGuestContactForms(Collection $guests): void
    {
        foreach ($guests as $guest) {
            if (array_key_exists($guest->id, $this->guestContactForms)) {
                continue;
            }

            $this->guestContactForms[$guest->id] = [
                'phone' => $guest->phone ?? '',
                'email' => $guest->email ?? '',
            ];
        }
    }

    protected function fillRsvpMailForm(): void
    {
        $project = $this->getRecord();

        $this->rsvpMailForm = (filled($project->rsvp_invitation_email_subject) || filled($project->rsvp_invitation_email_html))
            && $project->hasLocalizedRsvpInvitation()
            && ! $this->hasLegacyDefaultRsvpInvitationMail()
            ? [
                'subject' => (string) $project->rsvp_invitation_email_subject,
                'body_html' => $this->normalizeMailHtml((string) $project->rsvp_invitation_email_html),
            ]
            : $this->defaultRsvpInvitationMailForm();

        $this->rsvpInvitationMailForm->fill($this->rsvpMailForm);
    }

    protected function defaultRsvpInvitationMailForm(): array
    {
        $template = $this->rsvpInvitationTemplate();

        return [
            'subject' => $this->renderProjectTemplate((string) ($template?->subject ?: $template?->title ?: 'RSVP for {{ couple_name }}'), escapeValues: false),
            'body_html' => $this->normalizeMailHtml($this->renderProjectTemplate((string) ($template?->content ?: $this->defaultRsvpInvitationBodyHtml()))),
        ];
    }

    protected function hasLegacyDefaultRsvpInvitationMail(): bool
    {
        $project = $this->getRecord();
        $bodyHtml = (string) $project->rsvp_invitation_email_html;

        return str_contains($bodyHtml, 'We are delighted to share the wedding website')
            && str_contains($bodyHtml, 'Open wedding website')
            && str_contains($bodyHtml, 'Complete your RSVP')
            && ! str_contains($bodyHtml, 'href=');
    }

    protected function persistRsvpInvitationMail(): void
    {
        $subject = trim((string) ($this->rsvpMailForm['subject'] ?? ''));
        $bodyHtml = $this->normalizeMailHtml($this->rsvpMailForm['body_html'] ?? '');

        validator([
            'subject' => $subject,
            'body_html' => $bodyHtml,
        ], [
            'subject' => ['required', 'string', 'max:255'],
            'body_html' => ['required', 'string'],
        ])->validate();

        $this->getRecord()->forceFill([
            'rsvp_invitation_email_subject' => $subject,
            'rsvp_invitation_email_html' => $bodyHtml,
            'rsvp_invitation_language' => $this->getRecord()->materialLanguage()->value,
        ])->save();

        $this->record = $this->getRecord()->refresh();
    }

    protected function rsvpInvitationTemplate(): ?Template
    {
        $project = $this->getRecord();

        return Template::localized($project->organization_id, 'mail-rsvp-invitation', $project->materialLanguage(), fallback: true)->first();
    }

    protected function defaultRsvpInvitationBodyHtml(): string
    {
        return <<<'HTML'
<p>Dear {{ guest_names }},</p>

<p>
    We are so happy to invite you to celebrate our wedding with us.
</p>

<p>
    You can find all the event information on our wedding website:
    {{ website_link }}
</p>

<p>
    Please confirm your attendance using your personal RSVP link:
    {{ rsvp_link }}
</p>

<p>
    Date: {{ event_date }}<br>
    Location: {{ event_location }}
</p>

<p>With love,<br>{{ couple_name }}</p>

<p>
    Main contact:<br>
    {{ contact_name }}<br>
    {{ contact_email }}<br>
    {{ contact_phone }}
</p>
HTML;
    }

    protected function renderProjectTemplate(string $content, bool $escapeValues = true): string
    {
        $project = $this->getRecord();
        $contactName = trim(collect([$project->first_name, $project->last_name])->filter()->implode(' '));

        $replacements = [
            'couple_name' => $project->coupleNames() ?: $project->name,
            'couple_names' => $project->coupleNames() ?: $project->name,
            'event_date' => $project->event_start_date
                ? $project->event_start_date->format('F j, Y').($project->event_end_date && ! $project->event_start_date->isSameDay($project->event_end_date) ? ' - '.$project->event_end_date->format('F j, Y') : '')
                : 'Date to be confirmed',
            'rsvp_deadline_date' => $this->rsvpDeadlineDate(),
            'event_location' => $project->displayLocationLabel(),
            'contact_name' => $contactName !== '' ? $contactName : $project->name,
            'contact_email' => $project->email ?: $project->secondary_email ?: '',
            'contact_phone' => $project->phone ?: $project->secondary_phone ?: '',
        ];

        foreach ($replacements as $key => $value) {
            $value = $escapeValues ? e($value) : $value;

            $content = str_replace([
                '{{ '.$key.' }}',
                '{{'.$key.'}}',
            ], $value, $content);
        }

        return $content;
    }

    protected function rsvpDeadlineDate(): string
    {
        $eventDate = $this->getRecord()->event_start_date ?: $this->getRecord()->event_date;

        return $eventDate
            ? $eventDate->copy()->subMonthsNoOverflow(3)->format('F j, Y')
            : 'Date to be confirmed';
    }

    protected function normalizeMailHtml(mixed $html): string
    {
        if (is_array($html)) {
            $html = RichContentRenderer::make($html)->toHtml();
        }

        return RichEditorHtmlNormalizer::normalizeListItems(trim((string) $html));
    }

    protected function guestHasValidEmail(Guest $guest): bool
    {
        return is_string($guest->email) && filter_var($guest->email, FILTER_VALIDATE_EMAIL);
    }

    protected function resetGuestForm(): void
    {
        $this->guestForm = [
            'rsvp_number' => null,
            'guest_list' => '',
            'group_name' => '',
            'primary_title' => '',
            'primary_first_name' => '',
            'primary_last_name' => '',
            'primary_suffix' => '',
            'primary_role' => '',
            'primary_gender' => '',
            'partner_title' => '',
            'partner_first_name' => '',
            'partner_last_name' => '',
            'partner_suffix' => '',
            'partner_role' => '',
            'partner_gender' => '',
            'unspecified_plus_one' => false,
            'additional_guests' => [],
            'formal_addressing' => '',
            'address_line_1' => '',
            'address_line_2' => '',
            'city' => '',
            'state' => '',
            'postal_code' => '',
            'country' => '',
            'phone' => '',
            'email' => '',
            'invite_sent' => false,
            'ceremony' => false,
            'reception' => false,
            'out_of_town' => false,
            'gift_received' => false,
            'thank_you_sent' => false,
            'notes' => '',
        ];
    }

    protected function normalizeGuestPayload(array $data): array
    {
        $existingAdditionalGuests = $this->editingGuestId
            ? ($this->findGuest($this->editingGuestId)->additional_guests ?? [])
            : [];

        $additionalGuests = collect($data['additional_guests'] ?? [])
            ->map(function (array $guest, int $index) use ($existingAdditionalGuests): array {
                $age = ($guest['age'] ?? '') !== '' ? (string) $guest['age'] : '';

                return [
                    'first_name' => trim((string) ($guest['first_name'] ?? '')),
                    'last_name' => trim((string) ($guest['last_name'] ?? '')),
                    'role' => trim((string) ($guest['role'] ?? '')),
                    'type' => trim((string) ($guest['type'] ?? '')),
                    'age' => $age,
                    'high_chair' => ($guest['type'] ?? null) === 'Child'
                        && $age !== ''
                        && (int) $age <= 3
                        && (bool) ($guest['high_chair'] ?? ($existingAdditionalGuests[$index]['high_chair'] ?? false)),
                    'gender' => trim((string) ($guest['gender'] ?? '')),
                ];
            })
            ->filter(fn (array $guest): bool => collect($guest)->filter()->isNotEmpty())
            ->values()
            ->all();

        $formalAddressing = trim((string) ($data['formal_addressing'] ?? ''));
        $unspecifiedPlusOne = (bool) ($data['unspecified_plus_one'] ?? false);

        return [
            'rsvp_number' => $data['rsvp_number'] ?: null,
            'guest_list' => $this->nullableString($data['guest_list'] ?? null),
            'group_name' => $this->nullableString($data['group_name'] ?? null),
            'primary_title' => $this->nullableString($data['primary_title'] ?? null),
            'primary_first_name' => trim((string) $data['primary_first_name']),
            'primary_last_name' => $this->nullableString($data['primary_last_name'] ?? null),
            'primary_suffix' => $this->nullableString($data['primary_suffix'] ?? null),
            'primary_role' => $this->nullableString($data['primary_role'] ?? null),
            'primary_gender' => $this->nullableString($data['primary_gender'] ?? null),
            'partner_title' => $unspecifiedPlusOne ? null : $this->nullableString($data['partner_title'] ?? null),
            'partner_first_name' => $unspecifiedPlusOne ? null : $this->nullableString($data['partner_first_name'] ?? null),
            'partner_last_name' => $unspecifiedPlusOne ? null : $this->nullableString($data['partner_last_name'] ?? null),
            'partner_suffix' => $unspecifiedPlusOne ? null : $this->nullableString($data['partner_suffix'] ?? null),
            'partner_role' => $unspecifiedPlusOne ? null : $this->nullableString($data['partner_role'] ?? null),
            'partner_gender' => $unspecifiedPlusOne ? null : $this->nullableString($data['partner_gender'] ?? null),
            'unspecified_plus_one' => $unspecifiedPlusOne,
            'additional_guests' => $additionalGuests,
            'formal_addressing' => $formalAddressing !== ''
                ? $formalAddressing
                : $this->buildFormalAddressing($unspecifiedPlusOne ? [
                    ...$data,
                    'partner_title' => null,
                    'partner_first_name' => null,
                    'partner_last_name' => null,
                ] : $data),
            'address_line_1' => $this->nullableString($data['address_line_1'] ?? null),
            'address_line_2' => $this->nullableString($data['address_line_2'] ?? null),
            'city' => $this->nullableString($data['city'] ?? null),
            'state' => $this->nullableString($data['state'] ?? null),
            'postal_code' => $this->nullableString($data['postal_code'] ?? null),
            'country' => $this->nullableString($data['country'] ?? null),
            'phone' => $this->nullableString($data['phone'] ?? null),
            'email' => $this->nullableString($data['email'] ?? null),
            'invite_sent' => (bool) ($data['invite_sent'] ?? false) ? 1 : 0,
            'ceremony' => (bool) ($data['ceremony'] ?? false) ? 1 : 0,
            'reception' => (bool) ($data['reception'] ?? false) ? 1 : 0,
            'out_of_town' => (bool) ($data['out_of_town'] ?? false) ? 1 : 0,
            'gift_received' => (bool) ($data['gift_received'] ?? false) ? 1 : 0,
            'thank_you_sent' => (bool) ($data['thank_you_sent'] ?? false) ? 1 : 0,
            'notes' => $this->nullableString($data['notes'] ?? null),
        ];
    }

    protected function readGuestPartiesFromSpreadsheet(string $path): array
    {
        $options = new XlsxReaderOptions;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;

        $reader = new Reader($options);
        $reader->open($path);
        $parties = [];
        $currentParty = [];
        $headerChecked = false;
        $childColumnIndex = null;

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $values = array_map(fn ($value): string => trim((string) $value), $row->toArray());

                if (! $headerChecked) {
                    $headerChecked = true;

                    if ($this->looksLikeImportHeader($values)) {
                        $childColumnIndex = $this->findSpreadsheetChildColumnIndex($values);

                        continue;
                    }
                }

                if ($this->looksLikeImportHeader($values)) {
                    $childColumnIndex = $this->findSpreadsheetChildColumnIndex($values);

                    continue;
                }

                if ($this->isBlankSpreadsheetRow($values)) {
                    if ($currentParty !== []) {
                        $parties[] = $currentParty;
                        $currentParty = [];
                    }

                    continue;
                }

                $currentParty[] = $this->canonicalizeSpreadsheetRow($values, $childColumnIndex);
            }

            break;
        }

        if ($currentParty !== []) {
            $parties[] = $currentParty;
        }

        $reader->close();

        return array_values(array_filter($parties));
    }

    protected function normalizeImportedParty(array $rows): array
    {
        $primary = $this->spreadsheetRowToGuestPerson($rows[0] ?? []);
        $second = $this->spreadsheetRowToGuestPerson($rows[1] ?? []);
        $hasPartner = filled($second['first_name'] ?? null);

        $people = collect($rows)
            ->map(fn (array $row, int $index): array => [
                ...$this->spreadsheetRowToGuestPerson($row),
                'row_index' => $index,
            ]);

        if ($people->contains(fn (array $person): bool => $person['is_child'])) {
            $adults = $people
                ->reject(fn (array $person): bool => $person['is_child'])
                ->values();
            $primary = $adults->get(0, $this->spreadsheetRowToGuestPerson([]));
            $second = $adults->get(1, $this->spreadsheetRowToGuestPerson([]));
            $hasPartner = filled($second['first_name'] ?? null);
            $excludedRows = collect([$primary['row_index'] ?? null, $second['row_index'] ?? null])
                ->filter(fn (?int $index): bool => $index !== null);
            $additionalPeople = $people->reject(
                fn (array $person): bool => $excludedRows->contains($person['row_index'])
            );
        } else {
            $additionalPeople = $people->slice($hasPartner ? 2 : 1);
        }

        $additionalGuests = $additionalPeople
            ->filter(fn (array $person): bool => filled($person['first_name'] ?? null))
            ->map(fn (array $person): array => [
                'first_name' => $person['first_name'],
                'last_name' => $person['last_name'],
                'role' => $person['role'] ?: $person['title'],
                'type' => $person['is_child'] ? 'Child' : 'Guest',
                'gender' => '',
            ])
            ->values()
            ->all();

        $payload = [
            'rsvp_number' => $this->nextRsvpNumber(),
            'guest_list' => $this->nullableString($primary['guest_list']),
            'group_name' => $this->nullableString($primary['group_name']),
            'primary_title' => $this->nullableString($primary['title']),
            'primary_first_name' => $primary['first_name'] ?: 'Guest',
            'primary_last_name' => $this->nullableString($primary['last_name']),
            'primary_suffix' => $this->nullableString($primary['suffix']),
            'primary_role' => null,
            'primary_gender' => null,
            'partner_title' => $hasPartner ? $this->nullableString($second['title']) : null,
            'partner_first_name' => $hasPartner ? $this->nullableString($second['first_name']) : null,
            'partner_last_name' => $hasPartner ? $this->nullableString($second['last_name']) : null,
            'partner_suffix' => $hasPartner ? $this->nullableString($second['suffix']) : null,
            'partner_role' => null,
            'partner_gender' => null,
            'unspecified_plus_one' => false,
            'additional_guests' => $additionalGuests,
            'formal_addressing' => null,
            'address_line_1' => $this->nullableString($primary['address_line_1']),
            'address_line_2' => $this->nullableString($primary['address_line_2']),
            'city' => $this->nullableString($primary['city']),
            'state' => $this->nullableString($primary['state']),
            'postal_code' => $this->nullableString($primary['postal_code']),
            'country' => $this->nullableString($primary['country']),
            'phone' => $this->nullableString($primary['phone']),
            'email' => $this->nullableString($primary['email']),
            'invite_sent' => 0,
            'ceremony' => 0,
            'reception' => 0,
            'out_of_town' => 0,
            'gift_received' => 0,
            'thank_you_sent' => 0,
            'notes' => null,
        ];

        $payload['formal_addressing'] = $this->buildFormalAddressing($payload);

        return $payload;
    }

    protected function spreadsheetRowToGuestPerson(array $row): array
    {
        return [
            'last_name' => $row[0] ?? '',
            'first_name' => $row[1] ?? '',
            'title' => $row[2] ?? '',
            'suffix' => $row[3] ?? '',
            'address_line_1' => $row[4] ?? '',
            'address_line_2' => $row[5] ?? '',
            'city' => $row[6] ?? '',
            'state' => $row[7] ?? '',
            'postal_code' => $row[8] ?? '',
            'country' => $row[9] ?? '',
            'phone' => $row[10] ?? '',
            'email' => $row[11] ?? '',
            'group_name' => $row[12] ?? '',
            'guest_list' => $row[13] ?? '',
            'role' => '',
            'is_child' => $this->isChildSpreadsheetValue($row[14] ?? ''),
        ];
    }

    protected function findSpreadsheetChildColumnIndex(array $header): ?int
    {
        foreach ($header as $index => $value) {
            if (strcasecmp(trim((string) $value), 'Child') === 0) {
                return $index;
            }
        }

        return null;
    }

    protected function canonicalizeSpreadsheetRow(array $row, ?int $childColumnIndex): array
    {
        $canonicalRow = array_pad(array_slice(array_values($row), 0, 14), 14, '');
        $canonicalRow[] = $childColumnIndex !== null ? ($row[$childColumnIndex] ?? '') : '';

        return $canonicalRow;
    }

    protected function isChildSpreadsheetValue(mixed $value): bool
    {
        return in_array(strtolower(trim((string) $value)), ['yes', 'y', 'child'], true);
    }

    protected function looksLikeImportHeader(array $values): bool
    {
        return strcasecmp($values[0] ?? '', 'Last Name') === 0
            && strcasecmp($values[1] ?? '', 'First Name') === 0;
    }

    protected function isBlankSpreadsheetRow(array $values): bool
    {
        return collect($values)->filter(fn (string $value): bool => $value !== '')->isEmpty();
    }

    protected function buildFormalAddressing(array $data): ?string
    {
        $primary = trim(collect([
            $data['primary_title'] ?? null,
            $data['primary_first_name'] ?? null,
            $data['primary_last_name'] ?? null,
        ])->filter()->implode(' '));

        $partner = trim(collect([
            $data['partner_title'] ?? null,
            $data['partner_first_name'] ?? null,
            $data['partner_last_name'] ?? null,
        ])->filter()->implode(' '));

        return collect([$primary, $partner])->filter()->implode(' & ') ?: null;
    }

    protected function nextRsvpNumber(): int
    {
        return ((int) $this->getRecord()->guests()->max('rsvp_number')) + 1;
    }

    protected function formatStatus(int $status): string
    {
        return match ($status) {
            1 => 'Yes',
            -1 => 'No',
            default => '',
        };
    }

    protected function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}

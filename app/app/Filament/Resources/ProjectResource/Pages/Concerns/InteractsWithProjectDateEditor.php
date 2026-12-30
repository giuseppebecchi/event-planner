<?php

namespace App\Filament\Resources\ProjectResource\Pages\Concerns;

use Filament\Notifications\Notification;
use Illuminate\Support\Carbon;

trait InteractsWithProjectDateEditor
{
    public bool $showProjectDateEditor = false;

    public array $projectDateForm = [
        'is_multi_day' => false,
        'event_date' => '',
        'start_date' => '',
        'end_date' => '',
    ];

    public function openProjectDateEditor(): void
    {
        abort_if(auth()->user()?->isCustomer(), 403);

        $record = $this->getRecord();
        $eventDate = $record->event_date;
        $startDate = $record->event_start_date;
        $endDate = $record->event_end_date;
        $isMultiDay = $startDate && $endDate && ! $startDate->isSameDay($endDate);

        $this->projectDateForm = [
            'is_multi_day' => $isMultiDay,
            'event_date' => $eventDate?->format('Y-m-d') ?? ($startDate?->format('Y-m-d') ?? ''),
            'start_date' => $startDate?->format('Y-m-d') ?? '',
            'end_date' => $isMultiDay ? ($endDate?->format('Y-m-d') ?? '') : '',
        ];

        $this->showProjectDateEditor = true;
    }

    public function updatedProjectDateFormIsMultiDay(bool $isMultiDay): void
    {
        abort_if(auth()->user()?->isCustomer(), 403);

        if (! $isMultiDay) {
            $this->projectDateForm['start_date'] = '';
            $this->projectDateForm['end_date'] = '';

            return;
        }

        if (blank($this->projectDateForm['start_date'] ?? null)) {
            $this->projectDateForm['start_date'] = $this->projectDateForm['event_date'] ?? '';
        }

        $this->fillProjectDateEditorEndDateFromStart();
    }

    public function updatedProjectDateFormStartDate(): void
    {
        abort_if(auth()->user()?->isCustomer(), 403);

        $this->fillProjectDateEditorEndDateFromStart();
    }

    public function cancelProjectDateEditor(): void
    {
        $this->showProjectDateEditor = false;
    }

    public function saveProjectDateEditor(): void
    {
        abort_if(auth()->user()?->isCustomer(), 403);

        $data = validator($this->projectDateForm, [
            'is_multi_day' => ['required', 'boolean'],
            'event_date' => ['required', 'date'],
            'start_date' => ['nullable', 'date', 'required_if:is_multi_day,true'],
            'end_date' => ['nullable', 'date', 'required_if:is_multi_day,true', 'after_or_equal:start_date'],
        ])->validate();

        $record = $this->getRecord();
        $eventDate = Carbon::parse($data['event_date'])->startOfDay();

        if ($data['is_multi_day']) {
            $startDate = Carbon::parse($data['start_date'])->startOfDay();
            $endDate = Carbon::parse($data['end_date'])->startOfDay();
        } else {
            $startDate = $eventDate;
            $endDate = $eventDate;
        }

        $record->forceFill([
            'event_date' => $eventDate,
            'event_start_date' => $startDate,
            'event_end_date' => $endDate,
        ])->save();

        $record->refresh();
        $this->showProjectDateEditor = false;

        Notification::make()
            ->title(__('Event date updated'))
            ->success()
            ->send();
    }

    protected function fillProjectDateEditorEndDateFromStart(): void
    {
        if (blank($this->projectDateForm['start_date'] ?? null) || filled($this->projectDateForm['end_date'] ?? null)) {
            return;
        }

        $this->projectDateForm['end_date'] = Carbon::parse($this->projectDateForm['start_date'])
            ->addDay()
            ->toDateString();
    }
}

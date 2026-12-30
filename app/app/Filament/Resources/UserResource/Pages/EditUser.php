<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['project_module_access'] = ($data['allowed_project_modules'] ?? null) === null ? 'all' : 'selected';
        $data['navigation_module_access'] = ($data['allowed_navigation_modules'] ?? null) === null ? 'all' : 'selected';

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return parent::handleRecordUpdate($record, UserResource::prepareUserData($data));
        } catch (ValidationException $exception) {
            if (! isset($exception->errors()['role_id'])) {
                throw $exception;
            }
            throw ValidationException::withMessages(['data.role_id' => $exception->errors()['role_id']]);
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}

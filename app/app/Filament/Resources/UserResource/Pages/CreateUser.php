<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return parent::handleRecordCreation(UserResource::prepareUserData($data));
        } catch (ValidationException $exception) {
            if (! isset($exception->errors()['role_id'])) {
                throw $exception;
            }
            throw ValidationException::withMessages(['data.role_id' => $exception->errors()['role_id']]);
        }
    }
}

<?php

namespace App\Filament\Mitra\Resources\PengajuanHargaModalResource\Pages;

use App\Filament\Mitra\Resources\PengajuanHargaModalResource;
use App\Models\User;
use App\Services\PengajuanHargaModalService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePengajuanHargaModal extends CreateRecord
{
    protected static string $resource = PengajuanHargaModalResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        return app(PengajuanHargaModalService::class)->submit($user, $data);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}

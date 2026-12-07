<?php

namespace App\Filament\Mitra\Resources\PengajuanHargaModalResource\Pages;

use App\Filament\Mitra\Resources\PengajuanHargaModalResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListPengajuanHargaModals extends ListRecords
{
    protected static string $resource = PengajuanHargaModalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Ajukan Perubahan Harga'),
        ];
    }
}

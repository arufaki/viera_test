<?php

namespace App\Filament\Purchasing\Resources\PengajuanHargaModalResource\Pages;

use App\Enums\PengajuanHargaModalStatus;
use App\Filament\Purchasing\Resources\PengajuanHargaModalResource;
use App\Models\PengajuanHargaModal;
use App\Models\User;
use App\Services\PengajuanHargaModalService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;

class ViewPengajuanHargaModal extends ViewRecord
{
    protected static string $resource = PengajuanHargaModalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('approve')
                ->label('Approve')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => $this->record instanceof PengajuanHargaModal && $this->record->status === PengajuanHargaModalStatus::Pending)
                ->requiresConfirmation()
                ->modalHeading('Setujui Pengajuan Harga Modal')
                ->form([
                    Forms\Components\Textarea::make('catatan_reviewer')
                        ->label('Catatan Reviewer (Opsional)')
                        ->rows(3)
                        ->maxLength(1000),
                ])
                ->action(function (array $data): void {
                    try {
                        /** @var User $reviewer */
                        $reviewer = auth()->user();

                        /** @var PengajuanHargaModal $record */
                        $record = $this->record;

                        app(PengajuanHargaModalService::class)->approve(
                            $record,
                            $reviewer,
                            $data['catatan_reviewer'] ?? null,
                        );

                        $this->refreshFormData(['status', 'reviewed_by', 'reviewed_at', 'catatan_reviewer']);

                        Notification::make()
                            ->title('Pengajuan harga modal berhasil disetujui')
                            ->success()
                            ->send();
                    } catch (ValidationException $e) {
                        Notification::make()
                            ->title('Gagal menyetujui pengajuan')
                            ->body(collect($e->errors())->flatten()->first() ?? $e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            Actions\Action::make('reject')
                ->label('Reject')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (): bool => $this->record instanceof PengajuanHargaModal && $this->record->status === PengajuanHargaModalStatus::Pending)
                ->modalHeading('Tolak Pengajuan Harga Modal')
                ->form([
                    Forms\Components\Textarea::make('catatan_reviewer')
                        ->label('Catatan Penolakan')
                        ->required()
                        ->rows(3)
                        ->maxLength(1000),
                ])
                ->action(function (array $data): void {
                    try {
                        /** @var User $reviewer */
                        $reviewer = auth()->user();

                        /** @var PengajuanHargaModal $record */
                        $record = $this->record;

                        app(PengajuanHargaModalService::class)->reject(
                            $record,
                            $reviewer,
                            (string) ($data['catatan_reviewer'] ?? ''),
                        );

                        $this->refreshFormData(['status', 'reviewed_by', 'reviewed_at', 'catatan_reviewer']);

                        Notification::make()
                            ->title('Pengajuan harga modal ditolak')
                            ->warning()
                            ->send();
                    } catch (ValidationException $e) {
                        Notification::make()
                            ->title('Gagal menolak pengajuan')
                            ->body(collect($e->errors())->flatten()->first() ?? $e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }
}

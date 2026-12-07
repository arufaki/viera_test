<?php

namespace App\Filament\Purchasing\Resources;

use App\Enums\PengajuanHargaModalStatus;
use App\Filament\Purchasing\Resources\PengajuanHargaModalResource\Pages;
use App\Models\PengajuanHargaModal;
use App\Models\User;
use App\Services\PengajuanHargaModalService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class PengajuanHargaModalResource extends Resource
{
    protected static ?string $model = PengajuanHargaModal::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-check';

    protected static ?string $navigationGroup = 'Master Mitra';

    protected static ?string $navigationLabel = 'Pengajuan Harga Modal';

    protected static ?string $modelLabel = 'Pengajuan Harga Modal';

    protected static ?string $pluralModelLabel = 'Pengajuan Harga Modal';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return auth()->user()?->isManagerial() ?? false;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public static function getNavigationBadge(): ?string
    {
        $count = PengajuanHargaModal::withoutGlobalScopes()
            ->where('status', PengajuanHargaModalStatus::Pending->value)
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['mitra', 'mitraProduct', 'requester', 'reviewer']);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Tanggal')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('mitra.name')
                    ->label('Mitra')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('mitraProduct.sku')
                    ->label('SKU')
                    ->searchable()
                    ->weight('semibold'),
                Tables\Columns\TextColumn::make('mitraProduct.name')
                    ->label('Produk')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('harga_modal_lama')
                    ->label('Harga Lama')
                    ->money('IDR')
                    ->sortable(),
                Tables\Columns\TextColumn::make('harga_modal_baru')
                    ->label('Usulan Baru')
                    ->money('IDR')
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
                Tables\Columns\TextColumn::make('reviewer.name')
                    ->label('Reviewer')
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('reviewed_at')
                    ->label('Tgl Review')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options(PengajuanHargaModalStatus::class),
                Tables\Filters\SelectFilter::make('mitra_id')
                    ->label('Mitra')
                    ->relationship('mitra', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (PengajuanHargaModal $record): bool => $record->status === PengajuanHargaModalStatus::Pending)
                    ->requiresConfirmation()
                    ->modalHeading('Setujui Pengajuan Harga Modal')
                    ->modalDescription(fn (PengajuanHargaModal $record): string => sprintf(
                        'Harga modal produk %s akan diperbarui dari Rp %s menjadi Rp %s dan dicatat ke riwayat harga.',
                        $record->mitraProduct?->name ?? '-',
                        number_format((float) $record->harga_modal_lama, 0, ',', '.'),
                        number_format((float) $record->harga_modal_baru, 0, ',', '.'),
                    ))
                    ->form([
                        Forms\Components\Textarea::make('catatan_reviewer')
                            ->label('Catatan Reviewer (Opsional)')
                            ->rows(3)
                            ->maxLength(1000),
                    ])
                    ->action(function (PengajuanHargaModal $record, array $data): void {
                        try {
                            /** @var User $reviewer */
                            $reviewer = auth()->user();

                            app(PengajuanHargaModalService::class)->approve(
                                $record,
                                $reviewer,
                                $data['catatan_reviewer'] ?? null,
                            );

                            Notification::make()
                                ->title('Pengajuan harga modal berhasil disetujui')
                                ->body('Harga modal produk telah diperbarui dan riwayat perubahan telah dicatat.')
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
                Tables\Actions\Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (PengajuanHargaModal $record): bool => $record->status === PengajuanHargaModalStatus::Pending)
                    ->modalHeading('Tolak Pengajuan Harga Modal')
                    ->form([
                        Forms\Components\Textarea::make('catatan_reviewer')
                            ->label('Catatan Penolakan')
                            ->required()
                            ->rows(3)
                            ->maxLength(1000)
                            ->placeholder('Jelaskan alasan penolakan untuk mitra...'),
                    ])
                    ->action(function (PengajuanHargaModal $record, array $data): void {
                        try {
                            /** @var User $reviewer */
                            $reviewer = auth()->user();

                            app(PengajuanHargaModalService::class)->reject(
                                $record,
                                $reviewer,
                                (string) ($data['catatan_reviewer'] ?? ''),
                            );

                            Notification::make()
                                ->title('Pengajuan harga modal ditolak')
                                ->body('Status pengajuan diubah menjadi Ditolak tanpa mengubah harga produk.')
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
            ])
            ->bulkActions([]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Section::make('Informasi Pengajuan')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('mitra.name')->label('Mitra'),
                        TextEntry::make('mitraProduct.sku')->label('SKU'),
                        TextEntry::make('mitraProduct.name')->label('Produk'),
                        TextEntry::make('harga_modal_lama')->label('Harga Modal Lama')->money('IDR'),
                        TextEntry::make('harga_modal_baru')->label('Usulan Harga Modal Baru')->money('IDR'),
                        TextEntry::make('status')->label('Status')->badge(),
                        TextEntry::make('requester.name')->label('Diajukan Oleh'),
                        TextEntry::make('created_at')->label('Tanggal Pengajuan')->dateTime('d M Y H:i'),
                        TextEntry::make('alasan_pengajuan')->label('Alasan Pengajuan')->columnSpanFull(),
                    ]),
                Section::make('Informasi Review')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('reviewer.name')->label('Direview Oleh')->placeholder('-'),
                        TextEntry::make('reviewed_at')->label('Tanggal Review')->dateTime('d M Y H:i')->placeholder('-'),
                        TextEntry::make('catatan_reviewer')->label('Catatan Reviewer')->columnSpanFull()->placeholder('-'),
                    ]),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPengajuanHargaModals::route('/'),
            'view' => Pages\ViewPengajuanHargaModal::route('/{record}'),
        ];
    }
}

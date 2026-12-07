<?php

namespace App\Filament\Mitra\Resources;

use App\Enums\PengajuanHargaModalStatus;
use App\Filament\Mitra\Resources\PengajuanHargaModalResource\Pages;
use App\Models\MitraProduct;
use App\Models\PengajuanHargaModal;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PengajuanHargaModalResource extends Resource
{
    protected static ?string $model = PengajuanHargaModal::class;

    protected static ?string $navigationIcon = 'heroicon-o-currency-dollar';

    protected static ?string $navigationGroup = 'Katalog Saya';

    protected static ?string $navigationLabel = 'Pengajuan Harga Modal';

    protected static ?string $modelLabel = 'Pengajuan Harga Modal';

    protected static ?string $pluralModelLabel = 'Pengajuan Harga Modal';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['mitraProduct', 'reviewer']);

        $user = auth()->user();
        if ($user && ! $user->isManagerial() && $user->mitra_id) {
            $query->where('pengajuan_harga_modals.mitra_id', $user->mitra_id);
        }

        return $query;
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Form Pengajuan Perubahan Harga Modal')
                    ->description('Pilih produk aktif milik Anda dan masukkan usulan harga modal baru beserta alasannya.')
                    ->columns(2)
                    ->schema([
                        Forms\Components\Select::make('mitra_product_id')
                            ->label('Produk')
                            ->required()
                            ->searchable()
                            ->preload()
                            ->live()
                            ->options(function (): array {
                                $mitraId = auth()->user()?->mitra_id;
                                if (! $mitraId) {
                                    return [];
                                }

                                return MitraProduct::query()
                                    ->where('mitra_id', $mitraId)
                                    ->where('is_active', true)
                                    ->orderBy('name')
                                    ->get()
                                    ->mapWithKeys(fn (MitraProduct $product): array => [
                                        $product->id => sprintf(
                                            '%s — %s (Rp %s)',
                                            $product->sku,
                                            $product->name,
                                            number_format((float) $product->harga_modal, 0, ',', '.')
                                        ),
                                    ])
                                    ->all();
                            })
                            ->columnSpanFull(),

                        Forms\Components\Placeholder::make('harga_modal_saat_ini')
                            ->label('Harga Modal Saat Ini')
                            ->content(function (Get $get): string {
                                $productId = $get('mitra_product_id');
                                $mitraId = auth()->user()?->mitra_id;

                                if (! $productId || ! $mitraId) {
                                    return '-';
                                }

                                $harga = MitraProduct::query()
                                    ->where('id', $productId)
                                    ->where('mitra_id', $mitraId)
                                    ->value('harga_modal');

                                return $harga !== null
                                    ? 'Rp ' . number_format((float) $harga, 0, ',', '.')
                                    : '-';
                            }),

                        Forms\Components\TextInput::make('harga_modal_baru')
                            ->label('Usulan Harga Modal Baru')
                            ->numeric()
                            ->required()
                            ->minValue(1)
                            ->prefix('Rp')
                            ->helperText('Harus lebih dari 0 dan berbeda dari harga modal saat ini.'),

                        Forms\Components\Textarea::make('alasan_pengajuan')
                            ->label('Alasan Pengajuan')
                            ->required()
                            ->rows(4)
                            ->maxLength(1000)
                            ->placeholder('Jelaskan alasan perubahan harga modal (misal: kenaikan bahan baku, kemasan, dll).')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Tanggal Pengajuan')
                    ->dateTime('d M Y H:i')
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
                    ->label('Harga Baru')
                    ->money('IDR')
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
                Tables\Columns\TextColumn::make('reviewed_at')
                    ->label('Tgl Review')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('catatan_reviewer')
                    ->label('Catatan Purchasing')
                    ->limit(40)
                    ->placeholder('-'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options(PengajuanHargaModalStatus::class),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
            ])
            ->bulkActions([]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Section::make('Detail Pengajuan Harga Modal')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('mitraProduct.sku')->label('SKU'),
                        TextEntry::make('mitraProduct.name')->label('Produk'),
                        TextEntry::make('status')->label('Status')->badge(),
                        TextEntry::make('harga_modal_lama')->label('Harga Modal Lama')->money('IDR'),
                        TextEntry::make('harga_modal_baru')->label('Usulan Harga Modal Baru')->money('IDR'),
                        TextEntry::make('created_at')->label('Tanggal Pengajuan')->dateTime('d M Y H:i'),
                        TextEntry::make('alasan_pengajuan')->label('Alasan Pengajuan')->columnSpanFull(),
                    ]),
                Section::make('Hasil Review Purchasing')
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
        $user = auth()->user();

        return $user !== null && $user->mitra_id !== null;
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
            'create' => Pages\CreatePengajuanHargaModal::route('/create'),
            'view' => Pages\ViewPengajuanHargaModal::route('/{record}'),
        ];
    }
}

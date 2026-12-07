<?php

namespace App\Filament\Purchasing\Pages;

use App\Exports\LaporanPbnExport;
use App\Models\Outlet;
use App\Models\User;
use App\Services\LaporanPbnService;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LaporanPbnPage extends Page
{
    use HasPageShield;

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationGroup = 'Operasional PBN';

    protected static ?string $navigationLabel = 'Laporan PBN';

    protected static ?string $title = 'Laporan PBN Disetujui (Mingguan & Bulanan)';

    protected static ?int $navigationSort = 2;

    protected static string $view = 'filament.purchasing.pages.laporan-pbn-page';

    public string $mode = LaporanPbnService::MODE_MINGGUAN;

    public string $startDate = '2026-10-01';

    public string $endDate = '2026-12-06';

    public ?string $outletId = null;

    public static function canAccess(array $parameters = []): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        return $user->can('page_LaporanPbnPage');
    }

    public static function shouldRegisterNavigation(array $parameters = []): bool
    {
        return static::canAccess($parameters);
    }

    public function mount(): void
    {
        $user = $this->getAuthenticatedUser();

        if (! $user->isManagerial()) {
            $lockedOutletId = app(LaporanPbnService::class)->resolveOutletId($user);
            $this->outletId = $lockedOutletId > 0 ? (string) $lockedOutletId : null;
        }
    }

    public function getIsManagerialProperty(): bool
    {
        return $this->getAuthenticatedUser()->isManagerial();
    }

    /**
     * @return Collection<int, Outlet>
     */
    public function getOutletsProperty(): Collection
    {
        return Outlet::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }

    public function getLockedOutletNameProperty(): ?string
    {
        if ($this->isManagerial) {
            return null;
        }

        $effectiveId = app(LaporanPbnService::class)->resolveOutletId($this->getAuthenticatedUser());

        return Outlet::query()->whereKey($effectiveId)->value('name');
    }

    /**
     * @return array{total_pbn: int, total_qty_approved: int, total_nilai: float, effective_outlet_id: ?int}
     */
    public function getSummaryProperty(): array
    {
        return app(LaporanPbnService::class)->getSummary(
            user: $this->getAuthenticatedUser(),
            startDate: $this->startDate,
            endDate: $this->endDate,
            outletId: $this->parsedOutletId(),
        );
    }

    public function getRecapRowsProperty(): Collection
    {
        return app(LaporanPbnService::class)->getRecapRows(
            user: $this->getAuthenticatedUser(),
            mode: $this->mode,
            startDate: $this->startDate,
            endDate: $this->endDate,
            outletId: $this->parsedOutletId(),
        );
    }

    public function exportExcel(): BinaryFileResponse
    {
        $user = $this->getAuthenticatedUser();
        $modeLabel = $this->mode === LaporanPbnService::MODE_BULANAN ? 'bulanan' : 'mingguan';
        $filename = sprintf(
            'laporan-pbn-%s-%s-sd-%s.xlsx',
            $modeLabel,
            $this->startDate,
            $this->endDate,
        );

        return Excel::download(
            new LaporanPbnExport(
                user: $user,
                mode: $this->mode,
                startDate: $this->startDate,
                endDate: $this->endDate,
                outletId: $this->parsedOutletId(),
            ),
            $filename,
        );
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportExcel')
                ->label('Export Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->action(fn () => $this->exportExcel()),
        ];
    }

    protected function parsedOutletId(): ?int
    {
        if ($this->outletId === null || $this->outletId === '') {
            return null;
        }

        return (int) $this->outletId;
    }

    protected function getAuthenticatedUser(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}

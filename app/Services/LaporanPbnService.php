<?php

namespace App\Services;

use App\Enums\PbnStatus;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LaporanPbnService
{
    public const MODE_MINGGUAN = 'mingguan';

    public const MODE_BULANAN = 'bulanan';

    private const BULAN_INDONESIA = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    /**
     * Tentukan outlet_id yang efektif berdasarkan role user.
     * User non-manajerial selalu dikunci ke outlet miliknya di level backend.
     */
    public function resolveOutletId(User $user, ?int $requestedOutletId = null): ?int
    {
        if (! $user->isManagerial()) {
            $lockedOutletId = session('current_outlet_id') ?? $user->outlet_id;

            return $lockedOutletId !== null ? (int) $lockedOutletId : -1;
        }

        return $requestedOutletId ? (int) $requestedOutletId : null;
    }

    /**
     * Ringkasan total PBN disetujui (jumlah PBN, total qty disetujui, total nilai).
     *
     * @return array{total_pbn: int, total_qty_approved: int, total_nilai: float, effective_outlet_id: ?int}
     */
    public function getSummary(
        User $user,
        string $startDate,
        string $endDate,
        ?int $outletId = null,
    ): array {
        $effectiveOutletId = $this->resolveOutletId($user, $outletId);

        $row = $this->baseApprovedQuery($startDate, $endDate, $effectiveOutletId)
            ->selectRaw('COUNT(DISTINCT pbn.id) as total_pbn')
            ->selectRaw('COALESCE(SUM(items.qty_approved), 0) as total_qty_approved')
            ->selectRaw('COALESCE(SUM(items.subtotal), 0) as total_nilai')
            ->first();

        return [
            'total_pbn' => (int) ($row->total_pbn ?? 0),
            'total_qty_approved' => (int) ($row->total_qty_approved ?? 0),
            'total_nilai' => (float) ($row->total_nilai ?? 0),
            'effective_outlet_id' => $effectiveOutletId,
        ];
    }

    /**
     * Baris rekap per periode (mingguan/bulanan) dan per outlet dalam 1 query agregasi tanpa N+1.
     *
     * @return Collection<int, array{
     *     period_key: string,
     *     period_label: string,
     *     outlet_id: int,
     *     outlet_code: string,
     *     outlet_name: string,
     *     total_pbn: int,
     *     total_qty_approved: int,
     *     total_nilai: float,
     *     tanggal_awal: ?string,
     *     tanggal_akhir: ?string
     * }>
     */
    public function getRecapRows(
        User $user,
        string $mode,
        string $startDate,
        string $endDate,
        ?int $outletId = null,
    ): Collection {
        $normalizedMode = $mode === self::MODE_BULANAN ? self::MODE_BULANAN : self::MODE_MINGGUAN;
        $effectiveOutletId = $this->resolveOutletId($user, $outletId);
        $periodExpr = $this->periodExpression($normalizedMode);

        $rows = $this->baseApprovedQuery($startDate, $endDate, $effectiveOutletId)
            ->selectRaw("{$periodExpr} as period_key")
            ->selectRaw('pbn.outlet_id as outlet_id')
            ->selectRaw('o.code as outlet_code')
            ->selectRaw('o.name as outlet_name')
            ->selectRaw('COUNT(DISTINCT pbn.id) as total_pbn')
            ->selectRaw('COALESCE(SUM(items.qty_approved), 0) as total_qty_approved')
            ->selectRaw('COALESCE(SUM(items.subtotal), 0) as total_nilai')
            ->selectRaw('MIN(pbn.tanggal_permintaan) as tanggal_awal')
            ->selectRaw('MAX(pbn.tanggal_permintaan) as tanggal_akhir')
            ->groupByRaw("{$periodExpr}, pbn.outlet_id, o.code, o.name")
            ->orderBy('period_key', 'asc')
            ->orderBy('o.name', 'asc')
            ->get();

        return $rows->map(fn (object $row): array => [
            'period_key' => (string) $row->period_key,
            'period_label' => $this->formatPeriodLabel(
                $normalizedMode,
                (string) $row->period_key,
                $row->tanggal_awal ? (string) $row->tanggal_awal : null,
                $row->tanggal_akhir ? (string) $row->tanggal_akhir : null,
            ),
            'outlet_id' => (int) $row->outlet_id,
            'outlet_code' => (string) $row->outlet_code,
            'outlet_name' => (string) $row->outlet_name,
            'total_pbn' => (int) $row->total_pbn,
            'total_qty_approved' => (int) $row->total_qty_approved,
            'total_nilai' => (float) $row->total_nilai,
            'tanggal_awal' => $row->tanggal_awal ? (string) $row->tanggal_awal : null,
            'tanggal_akhir' => $row->tanggal_akhir ? (string) $row->tanggal_akhir : null,
        ]);
    }

    /**
     * Paket lengkap laporan (summary + rows) untuk halaman atau export.
     *
     * @return array{
     *     summary: array{total_pbn: int, total_qty_approved: int, total_nilai: float, effective_outlet_id: ?int},
     *     rows: Collection
     * }
     */
    public function getReport(
        User $user,
        string $mode,
        string $startDate,
        string $endDate,
        ?int $outletId = null,
    ): array {
        return [
            'summary' => $this->getSummary($user, $startDate, $endDate, $outletId),
            'rows' => $this->getRecapRows($user, $mode, $startDate, $endDate, $outletId),
        ];
    }

    protected function baseApprovedQuery(string $startDate, string $endDate, ?int $effectiveOutletId): Builder
    {
        $start = Carbon::parse($startDate)->toDateString();
        $end = Carbon::parse($endDate)->toDateString();

        $query = DB::table('permintaan_barang_nasionals as pbn')
            ->join('permintaan_barang_nasional_items as items', 'items.permintaan_barang_nasional_id', '=', 'pbn.id')
            ->join('outlets as o', 'o.id', '=', 'pbn.outlet_id')
            ->where('pbn.status', PbnStatus::Approved->value)
            ->whereDate('pbn.tanggal_permintaan', '>=', $start)
            ->whereDate('pbn.tanggal_permintaan', '<=', $end);

        if ($effectiveOutletId !== null) {
            $query->where('pbn.outlet_id', $effectiveOutletId);
        }

        return $query;
    }

    protected function periodExpression(string $mode): string
    {
        $driver = DB::connection()->getDriverName();

        if ($mode === self::MODE_BULANAN) {
            return match ($driver) {
                'sqlite' => "strftime('%Y-%m', pbn.tanggal_permintaan)",
                'pgsql' => "TO_CHAR(pbn.tanggal_permintaan, 'YYYY-MM')",
                default => "DATE_FORMAT(pbn.tanggal_permintaan, '%Y-%m')",
            };
        }

        return match ($driver) {
            'sqlite' => "strftime('%Y-W%W', pbn.tanggal_permintaan)",
            'pgsql' => "TO_CHAR(pbn.tanggal_permintaan, 'IYYY-\"W\"IW')",
            default => "CONCAT(YEAR(pbn.tanggal_permintaan), '-W', LPAD(WEEK(pbn.tanggal_permintaan, 1), 2, '0'))",
        };
    }

    protected function formatPeriodLabel(
        string $mode,
        string $periodKey,
        ?string $minDate,
        ?string $maxDate,
    ): string {
        if ($mode === self::MODE_BULANAN && preg_match('/^(\d{4})-(\d{2})$/', $periodKey, $m)) {
            $year = $m[1];
            $monthName = self::BULAN_INDONESIA[(int) $m[2]] ?? $m[2];

            return "{$monthName} {$year}";
        }

        if ($mode === self::MODE_MINGGUAN && preg_match('/^(\d{4})-W(\d{2})$/', $periodKey, $m)) {
            $year = $m[1];
            $week = (int) $m[2];
            $rangeSuffix = '';

            if ($minDate && $maxDate) {
                $start = Carbon::parse($minDate);
                $end = Carbon::parse($maxDate);
                $startLabel = $start->format('d') . ' ' . substr(self::BULAN_INDONESIA[$start->month] ?? $start->format('M'), 0, 3);
                $endLabel = $end->format('d') . ' ' . substr(self::BULAN_INDONESIA[$end->month] ?? $end->format('M'), 0, 3) . ' ' . $end->format('Y');
                $rangeSuffix = " ({$startLabel} – {$endLabel})";
            }

            return "Minggu {$week}, {$year}{$rangeSuffix}";
        }

        return $periodKey;
    }
}

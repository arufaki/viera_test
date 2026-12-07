<?php

namespace App\Exports;

use App\Models\User;
use App\Services\LaporanPbnService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class LaporanPbnExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    public function __construct(
        protected User $user,
        protected string $mode,
        protected string $startDate,
        protected string $endDate,
        protected ?int $outletId = null,
    ) {}

    public function collection(): Collection
    {
        return app(LaporanPbnService::class)->getRecapRows(
            user: $this->user,
            mode: $this->mode,
            startDate: $this->startDate,
            endDate: $this->endDate,
            outletId: $this->outletId,
        );
    }

    public function headings(): array
    {
        return [
            'Periode',
            'Kode Outlet',
            'Nama Outlet',
            'Total PBN Disetujui',
            'Total Qty Disetujui',
            'Total Nilai (Rp)',
        ];
    }

    /**
     * @param  array{
     *     period_key: string,
     *     period_label: string,
     *     outlet_id: int,
     *     outlet_code: string,
     *     outlet_name: string,
     *     total_pbn: int,
     *     total_qty_approved: int,
     *     total_nilai: float
     * }  $row
     */
    public function map($row): array
    {
        return [
            $row['period_label'],
            $row['outlet_code'],
            $row['outlet_name'],
            $row['total_pbn'],
            $row['total_qty_approved'],
            $row['total_nilai'],
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}

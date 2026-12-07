<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Filter Bar --}}
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                <div>
                    <label for="mode" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-200">
                        Mode Periode
                    </label>
                    <select
                        id="mode"
                        wire:model.live="mode"
                        class="block w-full rounded-lg border-gray-300 bg-white text-sm text-gray-900 shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/10 dark:bg-white/5 dark:text-white"
                    >
                        <option value="mingguan" class="dark:bg-gray-900">Mingguan</option>
                        <option value="bulanan" class="dark:bg-gray-900">Bulanan</option>
                    </select>
                </div>

                <div>
                    <label for="startDate" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-200">
                        Tanggal Mulai
                    </label>
                    <input
                        id="startDate"
                        type="date"
                        wire:model.live="startDate"
                        class="block w-full rounded-lg border-gray-300 bg-white text-sm text-gray-900 shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/10 dark:bg-white/5 dark:text-white"
                    />
                </div>

                <div>
                    <label for="endDate" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-200">
                        Tanggal Akhir
                    </label>
                    <input
                        id="endDate"
                        type="date"
                        wire:model.live="endDate"
                        class="block w-full rounded-lg border-gray-300 bg-white text-sm text-gray-900 shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/10 dark:bg-white/5 dark:text-white"
                    />
                </div>

                <div>
                    <label for="outletId" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-200">
                        Outlet
                    </label>
                    @if ($this->isManagerial)
                        <select
                            id="outletId"
                            wire:model.live="outletId"
                            class="block w-full rounded-lg border-gray-300 bg-white text-sm text-gray-900 shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-white/10 dark:bg-white/5 dark:text-white"
                        >
                            <option value="" class="dark:bg-gray-900">Semua Outlet</option>
                            @foreach ($this->outlets as $outlet)
                                <option value="{{ $outlet->id }}" class="dark:bg-gray-900">
                                    {{ $outlet->name }}
                                </option>
                            @endforeach
                        </select>
                    @else
                        <div class="flex h-[38px] items-center rounded-lg border border-gray-200 bg-gray-50 px-3 text-sm font-medium text-gray-700 dark:border-white/10 dark:bg-white/5 dark:text-gray-200">
                            {{ $this->lockedOutletName ?? 'Outlet Terkunci' }}
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Summary Cards --}}
        @php
            $summary = $this->summary;
            $rows = $this->recapRows;
        @endphp

        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Total PBN Disetujui</p>
                <p class="mt-2 text-3xl font-bold tracking-tight text-gray-950 dark:text-white">
                    {{ number_format($summary['total_pbn'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Hanya status Disetujui (Approved)</p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Total Qty Disetujui</p>
                <p class="mt-2 text-3xl font-bold tracking-tight text-primary-600 dark:text-primary-400">
                    {{ number_format($summary['total_qty_approved'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Berdasarkan qty_approved aktual</p>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900">
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">Total Nilai Disetujui</p>
                <p class="mt-2 text-3xl font-bold tracking-tight text-success-600 dark:text-success-400">
                    Rp {{ number_format($summary['total_nilai'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Akumulasi subtotal item disetujui</p>
            </div>
        </div>

        {{-- Recap Table --}}
        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
            <div class="border-b border-gray-200 px-5 py-4 dark:border-white/10">
                <h2 class="text-base font-semibold text-gray-950 dark:text-white">
                    Rekap PBN Disetujui — Mode {{ $mode === 'bulanan' ? 'Bulanan' : 'Mingguan' }}
                </h2>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full divide-y divide-gray-200 text-left text-sm dark:divide-white/10">
                    <thead class="bg-gray-50 dark:bg-white/5">
                        <tr>
                            <th class="px-5 py-3 font-semibold text-gray-700 dark:text-gray-200">Periode</th>
                            <th class="px-5 py-3 font-semibold text-gray-700 dark:text-gray-200">Outlet</th>
                            <th class="px-5 py-3 text-right font-semibold text-gray-700 dark:text-gray-200">Jml PBN</th>
                            <th class="px-5 py-3 text-right font-semibold text-gray-700 dark:text-gray-200">Total Qty Disetujui</th>
                            <th class="px-5 py-3 text-right font-semibold text-gray-700 dark:text-gray-200">Total Nilai</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                        @forelse ($rows as $row)
                            <tr class="transition hover:bg-gray-50 dark:hover:bg-white/5">
                                <td class="whitespace-nowrap px-5 py-3 font-medium text-gray-900 dark:text-white">
                                    {{ $row['period_label'] }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-3 text-gray-700 dark:text-gray-300">
                                    <span class="font-medium text-gray-900 dark:text-white">{{ $row['outlet_name'] }}</span>
                                    <span class="ml-1 text-xs text-gray-500 dark:text-gray-400">({{ $row['outlet_code'] }})</span>
                                </td>
                                <td class="whitespace-nowrap px-5 py-3 text-right text-gray-900 dark:text-gray-100">
                                    {{ number_format($row['total_pbn'], 0, ',', '.') }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-3 text-right font-medium text-primary-600 dark:text-primary-400">
                                    {{ number_format($row['total_qty_approved'], 0, ',', '.') }}
                                </td>
                                <td class="whitespace-nowrap px-5 py-3 text-right font-semibold text-gray-900 dark:text-white">
                                    Rp {{ number_format($row['total_nilai'], 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                                    Tidak ada data PBN berstatus Disetujui pada rentang tanggal dan filter yang dipilih.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if ($rows->isNotEmpty())
                        <tfoot class="border-t-2 border-gray-200 bg-gray-50 font-semibold dark:border-white/10 dark:bg-white/5">
                            <tr>
                                <td colspan="2" class="px-5 py-3 text-gray-900 dark:text-white">Total Keseluruhan</td>
                                <td class="px-5 py-3 text-right text-gray-900 dark:text-white">
                                    {{ number_format($summary['total_pbn'], 0, ',', '.') }}
                                </td>
                                <td class="px-5 py-3 text-right text-primary-600 dark:text-primary-400">
                                    {{ number_format($summary['total_qty_approved'], 0, ',', '.') }}
                                </td>
                                <td class="px-5 py-3 text-right text-gray-900 dark:text-white">
                                    Rp {{ number_format($summary['total_nilai'], 0, ',', '.') }}
                                </td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>

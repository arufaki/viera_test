<?php

namespace App\Services;

use App\Enums\PengajuanHargaModalStatus;
use App\Models\HargaModalHistory;
use App\Models\MitraProduct;
use App\Models\PengajuanHargaModal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PengajuanHargaModalService
{
    /**
     * Ajukan perubahan harga modal oleh user Mitra.
     * Menegakkan validasi anti-IDOR, harga positif & berbeda, dan anti duplikat pending.
     *
     * @param  array{mitra_product_id?: int|string|null, harga_modal_baru?: float|int|string|null, alasan_pengajuan?: string|null}  $data
     *
     * @throws ValidationException
     */
    public function submit(User $user, array $data): PengajuanHargaModal
    {
        if (! $user->mitra_id) {
            throw ValidationException::withMessages([
                'mitra_id' => 'Akun Anda tidak terhubung dengan mitra manapun.',
            ]);
        }

        $productId = isset($data['mitra_product_id']) ? (int) $data['mitra_product_id'] : 0;

        $product = MitraProduct::withoutGlobalScopes()
            ->whereKey($productId)
            ->first();

        if (! $product || (int) $product->mitra_id !== (int) $user->mitra_id || ! $product->is_active) {
            throw ValidationException::withMessages([
                'mitra_product_id' => 'Produk tidak ditemukan, tidak aktif, atau bukan milik mitra Anda.',
            ]);
        }

        $hargaBaru = isset($data['harga_modal_baru']) ? (float) $data['harga_modal_baru'] : 0.0;

        if ($hargaBaru <= 0) {
            throw ValidationException::withMessages([
                'harga_modal_baru' => 'Harga modal baru harus lebih dari 0.',
            ]);
        }

        $hargaLama = (float) $product->harga_modal;

        if (round($hargaBaru, 2) === round($hargaLama, 2)) {
            throw ValidationException::withMessages([
                'harga_modal_baru' => 'Harga modal baru harus berbeda dari harga modal saat ini.',
            ]);
        }

        $alasan = trim((string) ($data['alasan_pengajuan'] ?? ''));

        if ($alasan === '') {
            throw ValidationException::withMessages([
                'alasan_pengajuan' => 'Alasan pengajuan wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($user, $product, $hargaLama, $hargaBaru, $alasan): PengajuanHargaModal {
            $hasPending = PengajuanHargaModal::withoutGlobalScopes()
                ->where('mitra_product_id', $product->id)
                ->where('status', PengajuanHargaModalStatus::Pending->value)
                ->lockForUpdate()
                ->exists();

            if ($hasPending) {
                throw ValidationException::withMessages([
                    'mitra_product_id' => 'Masih ada pengajuan berstatus Menunggu Review untuk produk ini.',
                ]);
            }

            return PengajuanHargaModal::withoutGlobalScopes()->create([
                'mitra_id' => $user->mitra_id,
                'mitra_product_id' => $product->id,
                'requested_by' => $user->id,
                'harga_modal_lama' => $hargaLama,
                'harga_modal_baru' => $hargaBaru,
                'alasan_pengajuan' => $alasan,
                'status' => PengajuanHargaModalStatus::Pending,
            ]);
        });
    }

    /**
     * Setujui pengajuan harga modal secara atomik (update harga produk + catat histori).
     *
     * @throws ValidationException
     */
    public function approve(
        PengajuanHargaModal $pengajuan,
        User $reviewer,
        ?string $catatan = null,
    ): PengajuanHargaModal {
        if (! $reviewer->isManagerial()) {
            throw ValidationException::withMessages([
                'reviewer' => 'Anda tidak memiliki wewenang untuk menyetujui pengajuan harga modal.',
            ]);
        }

        $cleanCatatan = $catatan !== null && trim($catatan) !== '' ? trim($catatan) : null;

        return DB::transaction(function () use ($pengajuan, $reviewer, $cleanCatatan): PengajuanHargaModal {
            $locked = PengajuanHargaModal::withoutGlobalScopes()
                ->whereKey($pengajuan->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== PengajuanHargaModalStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => 'Pengajuan ini sudah diproses dan tidak dapat disetujui lagi.',
                ]);
            }

            $product = MitraProduct::withoutGlobalScopes()
                ->whereKey($locked->mitra_product_id)
                ->lockForUpdate()
                ->firstOrFail();

            $hargaLamaAktual = (float) $product->harga_modal;
            $now = now();

            $locked->update([
                'status' => PengajuanHargaModalStatus::Approved,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $now,
                'catatan_reviewer' => $cleanCatatan,
            ]);

            $product->update([
                'harga_modal' => $locked->harga_modal_baru,
            ]);

            HargaModalHistory::create([
                'mitra_product_id' => $product->id,
                'harga_modal_lama' => $hargaLamaAktual,
                'harga_modal_baru' => $locked->harga_modal_baru,
                'changed_by' => $reviewer->id,
                'catatan' => $cleanCatatan ?? $locked->alasan_pengajuan,
                'changed_at' => $now,
            ]);

            return $locked->fresh(['mitra', 'mitraProduct', 'requester', 'reviewer']);
        });
    }

    /**
     * Tolak pengajuan harga modal tanpa mengubah harga produk.
     *
     * @throws ValidationException
     */
    public function reject(
        PengajuanHargaModal $pengajuan,
        User $reviewer,
        string $catatan,
    ): PengajuanHargaModal {
        if (! $reviewer->isManagerial()) {
            throw ValidationException::withMessages([
                'reviewer' => 'Anda tidak memiliki wewenang untuk menolak pengajuan harga modal.',
            ]);
        }

        $cleanCatatan = trim($catatan);

        if ($cleanCatatan === '') {
            throw ValidationException::withMessages([
                'catatan_reviewer' => 'Catatan penolakan wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($pengajuan, $reviewer, $cleanCatatan): PengajuanHargaModal {
            $locked = PengajuanHargaModal::withoutGlobalScopes()
                ->whereKey($pengajuan->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== PengajuanHargaModalStatus::Pending) {
                throw ValidationException::withMessages([
                    'status' => 'Pengajuan ini sudah diproses dan tidak dapat ditolak lagi.',
                ]);
            }

            $locked->update([
                'status' => PengajuanHargaModalStatus::Rejected,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'catatan_reviewer' => $cleanCatatan,
            ]);

            return $locked->fresh(['mitra', 'mitraProduct', 'requester', 'reviewer']);
        });
    }
}

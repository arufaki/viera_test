<?php

namespace Tests\Feature;

use App\Enums\PengajuanHargaModalStatus;
use App\Exports\LaporanPbnExport;
use App\Filament\Purchasing\Pages\LaporanPbnPage;
use App\Models\HargaModalHistory;
use App\Models\MitraProduct;
use App\Models\Outlet;
use App\Models\PengajuanHargaModal;
use App\Models\User;
use App\Services\LaporanPbnService;
use App\Services\PengajuanHargaModalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LiveCodingVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_case_a_purchasing_summary_and_weekly_monthly_recaps_are_accurate(): void
    {
        $service = app(LaporanPbnService::class);
        $purchasing = User::where('email', 'purchasing@viera.test')->firstOrFail();

        $summary = $service->getSummary($purchasing, '2026-10-01', '2026-12-06');

        $this->assertSame(42, $summary['total_pbn']);
        $this->assertSame(3019, $summary['total_qty_approved']);
        $this->assertEquals(449432000.0, $summary['total_nilai']);

        $weeklyRows = $service->getRecapRows($purchasing, LaporanPbnService::MODE_MINGGUAN, '2026-10-01', '2026-12-06');
        $this->assertNotEmpty($weeklyRows);
        $this->assertSame(42, (int) $weeklyRows->sum('total_pbn'));
        $this->assertSame(3019, (int) $weeklyRows->sum('total_qty_approved'));
        $this->assertEquals(449432000.0, (float) $weeklyRows->sum('total_nilai'));

        $monthlyRows = $service->getRecapRows($purchasing, LaporanPbnService::MODE_BULANAN, '2026-10-01', '2026-12-06');
        $this->assertNotEmpty($monthlyRows);
        $this->assertSame(42, (int) $monthlyRows->sum('total_pbn'));
        $this->assertSame(3019, (int) $monthlyRows->sum('total_qty_approved'));
        $this->assertEquals(449432000.0, (float) $monthlyRows->sum('total_nilai'));

        $export = new LaporanPbnExport($purchasing, LaporanPbnService::MODE_BULANAN, '2026-10-01', '2026-12-06');
        $this->assertSame($monthlyRows->count(), $export->collection()->count());
    }

    public function test_case_a_kepala_toko_is_locked_to_own_outlet_even_when_outlet_id_is_spoofed(): void
    {
        $service = app(LaporanPbnService::class);
        $panamUser = User::where('email', 'toko.panam@viera.test')->firstOrFail();
        $sudirmanOutlet = Outlet::where('code', 'OUT-PKU-02')->firstOrFail();

        $this->assertNotSame($panamUser->outlet_id, $sudirmanOutlet->id);

        // Spoof outletId dengan outlet Sudirman — backend wajib tetap mengunci ke Panam
        $summary = $service->getSummary($panamUser, '2026-10-01', '2026-12-06', $sudirmanOutlet->id);

        $this->assertSame($panamUser->outlet_id, $summary['effective_outlet_id']);
        $this->assertSame(14, $summary['total_pbn']);
        $this->assertSame(1125, $summary['total_qty_approved']);

        $rows = $service->getRecapRows($panamUser, LaporanPbnService::MODE_MINGGUAN, '2026-10-01', '2026-12-06', $sudirmanOutlet->id);
        $this->assertNotEmpty($rows);
        $this->assertTrue($rows->every(fn (array $row): bool => $row['outlet_id'] === $panamUser->outlet_id));
        $this->assertSame(14, (int) $rows->sum('total_pbn'));
        $this->assertSame(1125, (int) $rows->sum('total_qty_approved'));
    }

    public function test_case_a_page_shield_access_control(): void
    {
        $superAdmin = User::where('email', 'superadmin@viera.test')->firstOrFail();
        $purchasing = User::where('email', 'purchasing@viera.test')->firstOrFail();
        $panam = User::where('email', 'toko.panam@viera.test')->firstOrFail();
        $mitra = User::where('email', 'mitra.bolu@viera.test')->firstOrFail();

        $this->actingAs($superAdmin);
        $this->assertTrue(LaporanPbnPage::canAccess());

        $this->actingAs($purchasing);
        $this->assertTrue(LaporanPbnPage::canAccess());

        $this->actingAs($panam);
        $this->assertTrue(LaporanPbnPage::canAccess());

        $this->actingAs($mitra);
        $this->assertFalse(LaporanPbnPage::canAccess());
    }

    public function test_case_c_mitra_can_submit_and_duplicate_pending_is_rejected(): void
    {
        $service = app(PengajuanHargaModalService::class);
        $mitraBolu = User::where('email', 'mitra.bolu@viera.test')->firstOrFail();
        $product = MitraProduct::withoutGlobalScopes()->where('sku', 'BLKM-001')->firstOrFail();

        $pengajuan = $service->submit($mitraBolu, [
            'mitra_product_id' => $product->id,
            'harga_modal_baru' => 20500,
            'alasan_pengajuan' => 'Kenaikan harga bahan baku tepung dan telur',
        ]);

        $this->assertSame($mitraBolu->mitra_id, $pengajuan->mitra_id);
        $this->assertSame($mitraBolu->id, $pengajuan->requested_by);
        $this->assertEquals((float) $product->harga_modal, (float) $pengajuan->harga_modal_lama);
        $this->assertEquals(20500.0, (float) $pengajuan->harga_modal_baru);
        $this->assertSame(PengajuanHargaModalStatus::Pending, $pengajuan->status);

        // Duplicate pending untuk produk yang sama harus ditolak
        $this->expectException(ValidationException::class);

        $service->submit($mitraBolu, [
            'mitra_product_id' => $product->id,
            'harga_modal_baru' => 21000,
            'alasan_pengajuan' => 'Pengajuan ganda saat masih pending',
        ]);
    }

    public function test_case_c_mitra_cannot_submit_other_mitra_product_anti_idor(): void
    {
        $service = app(PengajuanHargaModalService::class);
        $mitraBolu = User::where('email', 'mitra.bolu@viera.test')->firstOrFail();
        $mitraKeripik = User::where('email', 'mitra.keripik@viera.test')->firstOrFail();
        $keripikProduct = MitraProduct::withoutGlobalScopes()
            ->where('mitra_id', $mitraKeripik->mitra_id)
            ->firstOrFail();

        $this->expectException(ValidationException::class);

        $service->submit($mitraBolu, [
            'mitra_product_id' => $keripikProduct->id,
            'harga_modal_baru' => 19500,
            'alasan_pengajuan' => 'Percobaan IDOR produk mitra lain',
        ]);
    }

    public function test_case_c_purchasing_approve_updates_price_adds_single_history_and_blocks_double_approve(): void
    {
        $service = app(PengajuanHargaModalService::class);
        $mitraBolu = User::where('email', 'mitra.bolu@viera.test')->firstOrFail();
        $purchasing = User::where('email', 'purchasing@viera.test')->firstOrFail();
        $product = MitraProduct::withoutGlobalScopes()->where('sku', 'BLKM-002')->firstOrFail();

        $hargaAwal = (float) $product->harga_modal;
        $historyCountBefore = HargaModalHistory::where('mitra_product_id', $product->id)->count();

        $pengajuan = $service->submit($mitraBolu, [
            'mitra_product_id' => $product->id,
            'harga_modal_baru' => 25500,
            'alasan_pengajuan' => 'Kenaikan harga durian lokal',
        ]);

        // Mitra tidak boleh approve pengajuannya sendiri
        try {
            $service->approve($pengajuan, $mitraBolu, 'Self approve');
            $this->fail('Mitra seharusnya tidak bisa menyetujui pengajuannya sendiri.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reviewer', $e->errors());
        }

        // Purchasing approve
        $approved = $service->approve($pengajuan, $purchasing, 'Disetujui sesuai survei pasar');

        $this->assertSame(PengajuanHargaModalStatus::Approved, $approved->status);
        $this->assertSame($purchasing->id, $approved->reviewed_by);
        $this->assertNotNull($approved->reviewed_at);
        $this->assertSame('Disetujui sesuai survei pasar', $approved->catatan_reviewer);

        $product->refresh();
        $this->assertEquals(25500.0, (float) $product->harga_modal);

        $historyCountAfter = HargaModalHistory::where('mitra_product_id', $product->id)->count();
        $this->assertSame($historyCountBefore + 1, $historyCountAfter);

        $latestHistory = HargaModalHistory::where('mitra_product_id', $product->id)->latest('id')->firstOrFail();
        $this->assertEquals($hargaAwal, (float) $latestHistory->harga_modal_lama);
        $this->assertEquals(25500.0, (float) $latestHistory->harga_modal_baru);
        $this->assertSame($purchasing->id, $latestHistory->changed_by);

        // Double-approve harus ditolak tanpa menambah history
        try {
            $service->approve($pengajuan, $purchasing, 'Double approve attempt');
            $this->fail('Double-approve seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        $this->assertSame(
            $historyCountBefore + 1,
            HargaModalHistory::where('mitra_product_id', $product->id)->count()
        );
    }

    public function test_case_c_reject_requires_catatan_and_does_not_change_product_price(): void
    {
        $service = app(PengajuanHargaModalService::class);
        $mitraBolu = User::where('email', 'mitra.bolu@viera.test')->firstOrFail();
        $purchasing = User::where('email', 'purchasing@viera.test')->firstOrFail();
        $product = MitraProduct::withoutGlobalScopes()->where('sku', 'BLKM-003')->firstOrFail();

        $hargaAwal = (float) $product->harga_modal;
        $historyCountBefore = HargaModalHistory::where('mitra_product_id', $product->id)->count();

        $pengajuan = $service->submit($mitraBolu, [
            'mitra_product_id' => $product->id,
            'harga_modal_baru' => 27000,
            'alasan_pengajuan' => 'Kenaikan harga keju',
        ]);

        // Reject dengan catatan kosong harus ditolak
        try {
            $service->reject($pengajuan, $purchasing, '   ');
            $this->fail('Reject tanpa catatan seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('catatan_reviewer', $e->errors());
        }

        // Reject dengan catatan valid
        $rejected = $service->reject($pengajuan, $purchasing, 'Kenaikan terlalu tinggi dibanding harga pasar');

        $this->assertSame(PengajuanHargaModalStatus::Rejected, $rejected->status);
        $this->assertSame($purchasing->id, $rejected->reviewed_by);
        $this->assertNotNull($rejected->reviewed_at);
        $this->assertSame('Kenaikan terlalu tinggi dibanding harga pasar', $rejected->catatan_reviewer);

        $product->refresh();
        $this->assertEquals($hargaAwal, (float) $product->harga_modal);
        $this->assertSame($historyCountBefore, HargaModalHistory::where('mitra_product_id', $product->id)->count());
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengajuan_harga_modals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mitra_id')->constrained('mitras')->cascadeOnDelete();
            $table->foreignId('mitra_product_id')->constrained('mitra_products')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->decimal('harga_modal_lama', 15, 2);
            $table->decimal('harga_modal_baru', 15, 2);
            $table->text('alasan_pengajuan');
            $table->string('status', 30)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('catatan_reviewer')->nullable();
            $table->timestamps();

            $table->index(['mitra_id', 'status'], 'phm_mitra_status_idx');
            $table->index(['mitra_product_id', 'status'], 'phm_product_status_idx');
            $table->index(['status', 'created_at'], 'phm_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengajuan_harga_modals');
    }
};

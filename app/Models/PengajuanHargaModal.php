<?php

namespace App\Models;

use App\Enums\PengajuanHargaModalStatus;
use App\Traits\BelongsToMitra;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PengajuanHargaModal extends Model
{
    use BelongsToMitra, HasFactory;

    protected $fillable = [
        'mitra_id',
        'mitra_product_id',
        'requested_by',
        'harga_modal_lama',
        'harga_modal_baru',
        'alasan_pengajuan',
        'status',
        'reviewed_by',
        'reviewed_at',
        'catatan_reviewer',
    ];

    protected $casts = [
        'harga_modal_lama' => 'decimal:2',
        'harga_modal_baru' => 'decimal:2',
        'status' => PengajuanHargaModalStatus::class,
        'reviewed_at' => 'datetime',
    ];

    public function mitraProduct(): BelongsTo
    {
        return $this->belongsTo(MitraProduct::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}

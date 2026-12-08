<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobCostingItem extends Model
{
    protected $guarded = [];

    protected $casts = [
        'kode_barang_snapshot' => 'string',
        'jumlah_per_resep' => 'decimal:2',
        'jumlah_dibutuhkan' => 'decimal:2',
    ];

    public function jobCosting(): BelongsTo
    {
        return $this->belongsTo(JobCosting::class);
    }

    public function bahan(): BelongsTo
    {
        return $this->belongsTo(MasterBarang::class, 'bahan_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class JobCosting extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'tanggal' => 'date',
        'jumlah_resep' => 'integer',
        'warehouse_name_snapshot' => 'string',
        'barang_hasil_kode_snapshot' => 'string',
        'accurate_job_order_number' => 'string',
        'accurate_job_order_id' => 'integer',
        'accurate_rollover_number' => 'string',
        'accurate_rollover_id' => 'integer',
        'jadi_per_resep' => 'decimal:2',
        'jadi_sumber_snapshot' => 'string',
        'deskripsi_resep_snapshot' => 'string',
        'jadi_diharapkan' => 'decimal:2',
        'hasil_aktual' => 'decimal:2',
        'selisih' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resep(): BelongsTo
    {
        return $this->belongsTo(Resep::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(JobCostingItem::class);
    }

    public function hasCompleteIngredientCodeSnapshots(): bool
    {
        return $this->items()->exists()
            && ! $this->items()->where(function ($query): void {
                $query->whereNull('kode_barang_snapshot')->orWhere('kode_barang_snapshot', '');
            })->exists();
    }

    public function hasOutputCodeSnapshot(): bool
    {
        return filled($this->barang_hasil_kode_snapshot);
    }
}

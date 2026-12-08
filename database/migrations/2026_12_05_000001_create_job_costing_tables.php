<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_costings', function (Blueprint $table) {
            $table->id();
            $table->string('nomor')->unique();
            $table->date('tanggal');
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('resep_id')->nullable()->constrained('resep')->nullOnDelete();
            $table->string('resep_nama_snapshot');
            $table->string('barang_hasil_snapshot');
            $table->string('satuan_hasil_snapshot');
            $table->unsignedInteger('jumlah_resep');
            $table->decimal('jadi_per_resep', 18, 2);
            $table->decimal('jadi_diharapkan', 18, 2);
            $table->decimal('hasil_aktual', 18, 2);
            $table->decimal('selisih', 18, 2);
            $table->text('keterangan_selisih')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tanggal', 'user_id']);
        });

        Schema::create('job_costing_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_costing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bahan_id')->nullable()->constrained('master_barang')->nullOnDelete();
            $table->string('nama_bahan_snapshot');
            $table->string('satuan_snapshot');
            $table->decimal('jumlah_per_resep', 18, 2);
            $table->decimal('jumlah_dibutuhkan', 18, 2);
            $table->timestamps();
            $table->index('bahan_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_costing_items');
        Schema::dropIfExists('job_costings');
    }
};
